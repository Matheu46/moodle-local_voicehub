<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_voicehub;

use core_privacy\local\metadata\collection;
use local_voicehub\contracts\stt_provider;
use local_voicehub\dto\transcription_request;
use local_voicehub\dto\transcription_result;
use local_voicehub\external\get_status;
use local_voicehub\privacy\provider as privacy_provider;
use moodle_exception;

/**
 * Unit tests for VoiceHub manager, external status service, rate limiter, and privacy provider.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_voicehub\manager
 * @covers      \local_voicehub\external\get_status
 * @covers      \local_voicehub\privacy\provider
 */
final class manager_and_external_test extends \advanced_testcase {
    /**
     * Test STT availability depends on enabled flag, endpoint config, and user capability.
     */
    public function test_is_stt_available_and_get_status(): void {
        $this->resetAfterTest(true);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        // Disabled by default.
        set_config('stt_enabled', 0, 'local_voicehub');
        set_config('stt_endpoint', '', 'local_voicehub');
        $this->assertFalse(manager::is_stt_available());

        // Enabled without endpoint is still unavailable.
        set_config('stt_enabled', 1, 'local_voicehub');
        $this->assertFalse(manager::is_stt_available());

        // Enabled with valid endpoint becomes available for authenticated user.
        set_config('stt_endpoint', 'https://stt.example.com/v1/audio/transcriptions', 'local_voicehub');
        set_config('stt_max_duration', 90, 'local_voicehub');
        set_config('stt_max_bytes', 2097152, 'local_voicehub');
        $this->assertTrue(manager::is_stt_available());

        $status = get_status::execute();
        $this->assertTrue($status['sttavailable']);
        $this->assertSame(90, $status['maxduration']);
        $this->assertSame(2097152, $status['maxbytes']);

        // Guest users cannot use VoiceHub.
        $this->setGuestUser();
        $this->assertFalse(manager::is_stt_available());
    }

    /**
     * Test manager::transcribe triggers event and enforces rate limit.
     */
    public function test_transcribe_triggers_event_and_enforces_rate_limit(): void {
        $this->resetAfterTest(true);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        set_config('stt_enabled', 1, 'local_voicehub');
        set_config('stt_endpoint', 'https://stt.example.com/v1/audio/transcriptions', 'local_voicehub');
        set_config('rate_limit_per_minute', 2, 'local_voicehub');

        $mockprovider = $this->createMock(stt_provider::class);
        $mockprovider->method('is_configured')->willReturn(true);
        $mockprovider->method('get_name')->willReturn('mock_stt');
        $mockprovider->method('transcribe')->willReturn(
            new transcription_result('Transcribed note', 'mock_stt', 'en')
        );

        $sink = $this->redirectEvents();
        $request = new transcription_request('audio-bytes', 'audio/webm;codecs=opus', 'webm');

        $result1 = manager::transcribe($request, null, null, $mockprovider);
        $this->assertSame('Transcribed note', $result1->text);

        $result2 = manager::transcribe($request, null, null, $mockprovider);
        $this->assertSame('Transcribed note', $result2->text);

        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(\local_voicehub\event\audio_transcribed::class, $events[0]);

        // Third request within the same minute must hit the rate limit.
        $this->expectException(moodle_exception::class);
        manager::transcribe($request, null, null, $mockprovider);
    }

    /**
     * Test Privacy API declares external location link for STT provider.
     */
    public function test_privacy_provider_metadata(): void {
        $collection = new collection('local_voicehub');
        $collection = privacy_provider::get_metadata($collection);
        $items = $collection->get_collection();

        $this->assertCount(1, $items);
        $this->assertSame('stt_provider', $items[0]->get_name());
    }
}
