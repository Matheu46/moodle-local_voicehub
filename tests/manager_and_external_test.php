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

use context_course;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\userlist;
use local_voicehub\contracts\stt_provider;
use local_voicehub\dto\transcription_request;
use local_voicehub\dto\transcription_result;
use local_voicehub\external\get_status;
use local_voicehub\external\transcribe;
use local_voicehub\privacy\provider as privacy_provider;
use moodle_exception;
use require_login_exception;
use required_capability_exception;

/**
 * Unit tests for VoiceHub manager, external status service, rate limiter, and privacy provider.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_voicehub\manager
 * @covers      \local_voicehub\external\get_status
 * @covers      \local_voicehub\external\transcribe
 * @covers      \local_voicehub\local\rate_limiter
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
     * Test capability checks respect the passed course context.
     */
    public function test_capability_respects_course_context(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $coursecontext = context_course::instance($course->id);

        set_config('stt_enabled', 1, 'local_voicehub');
        set_config('stt_endpoint', 'https://stt.example.com/v1/audio/transcriptions', 'local_voicehub');

        $this->setUser($user);
        $this->assertTrue(manager::is_stt_available($coursecontext));

        // Prohibit transcription for students in this specific course.
        $studentrole = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->role_assign($studentrole, $user->id, $coursecontext->id);
        assign_capability('local/voicehub:transcribe', CAP_PROHIBIT, $studentrole, $coursecontext->id, true);

        $this->assertFalse(manager::is_stt_available($coursecontext));
        $this->assertTrue(manager::is_stt_available());

        $status = get_status::execute($coursecontext->id);
        $this->assertFalse($status['sttavailable']);

        $mockprovider = $this->createMock(stt_provider::class);
        $mockprovider->method('is_configured')->willReturn(true);
        $request = new transcription_request('audio-bytes', 'audio/webm', 'webm');

        $this->expectException(required_capability_exception::class);
        manager::transcribe($request, $coursecontext, null, $mockprovider);
    }

    /**
     * Test external transcribe validates access to the requested contextid.
     */
    public function test_external_transcribe_validates_context(): void {
        $this->resetAfterTest(true);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $coursecontext = context_course::instance($course->id);

        set_config('stt_enabled', 1, 'local_voicehub');
        set_config('stt_endpoint', 'https://stt.example.com/v1/audio/transcriptions', 'local_voicehub');

        // User is not enrolled in the course, so validate_context must reject it.
        $this->setUser($user);
        $this->expectException(require_login_exception::class);
        transcribe::execute(base64_encode('audio-bytes'), 'audio/webm', '', $coursecontext->id);
    }

    /**
     * Test unconfigured provider does not consume a user's rate limit slot.
     */
    public function test_unconfigured_provider_does_not_consume_rate_limit(): void {
        $this->resetAfterTest(true);

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        set_config('stt_enabled', 1, 'local_voicehub');
        set_config('rate_limit_per_minute', 1, 'local_voicehub');

        $unconfigured = $this->createMock(stt_provider::class);
        $unconfigured->method('is_configured')->willReturn(false);

        $request = new transcription_request('audio-bytes', 'audio/webm', 'webm');

        try {
            manager::transcribe($request, null, null, $unconfigured);
            $this->fail('Expected moodle_exception for unconfigured provider.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:provider_not_configured', $e->errorcode);
        }

        // The single rate limit slot must still be available for a configured provider.
        $configured = $this->createMock(stt_provider::class);
        $configured->method('is_configured')->willReturn(true);
        $configured->method('get_name')->willReturn('mock_stt');
        $configured->method('transcribe')->willReturn(
            new transcription_result('Recovered', 'mock_stt', 'en')
        );

        $result = manager::transcribe($request, null, null, $configured);
        $this->assertSame('Recovered', $result->text);
    }

    /**
     * Test Privacy API declares external location link and implements request/userlist contracts.
     */
    public function test_privacy_provider_metadata(): void {
        $this->resetAfterTest(true);

        $collection = new collection('local_voicehub');
        $collection = privacy_provider::get_metadata($collection);
        $items = $collection->get_collection();

        $this->assertCount(1, $items);
        $this->assertSame('stt_provider', $items[0]->get_name());

        $user = $this->getDataGenerator()->create_user();
        $contextlist = privacy_provider::get_contexts_for_userid((int) $user->id);
        $this->assertEmpty($contextlist->get_contextids());

        $userlist = new userlist(context_system::instance(), 'local_voicehub');
        privacy_provider::get_users_in_context($userlist);
        $this->assertEmpty($userlist->get_userids());
    }
}
