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

use local_voicehub\dto\transcription_request;
use local_voicehub\local\http_client;
use local_voicehub\provider\openai_compatible_stt;
use moodle_exception;

/**
 * Unit tests for openai_compatible_stt provider.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_voicehub\provider\openai_compatible_stt
 */
final class openai_compatible_stt_test extends \advanced_testcase {
    /**
     * Test is_configured validates scheme and URL format.
     */
    public function test_is_configured(): void {
        $empty = new openai_compatible_stt(null, ['endpoint' => '']);
        $this->assertFalse($empty->is_configured());

        $badscheme = new openai_compatible_stt(null, ['endpoint' => 'ftp://whisper.local/v1/audio/transcriptions']);
        $this->assertFalse($badscheme->is_configured());

        $valid = new openai_compatible_stt(null, ['endpoint' => 'https://api.openai.com/v1/audio/transcriptions']);
        $this->assertTrue($valid->is_configured());
    }

    /**
     * Test successful transcription with mocked HTTP client.
     */
    public function test_transcribe_success(): void {
        $this->resetAfterTest(true);

        $mockclient = $this->createMock(http_client::class);
        $mockclient->expects($this->once())
            ->method('post_multipart')
            ->with(
                $this->equalTo('https://stt.example.com/v1/audio/transcriptions'),
                $this->callback(function (array $fields): bool {
                    return isset($fields['file'])
                        && $fields['file'] instanceof \CURLFile
                        && ($fields['model'] ?? '') === 'whisper-large-v3'
                        && ($fields['language'] ?? '') === 'pt'
                        && ($fields['response_format'] ?? '') === 'json';
                }),
                $this->equalTo(['Authorization: Bearer secret-key']),
                $this->equalTo(25)
            )
            ->willReturn([
                'body' => json_encode(['text' => ' Olá mundo ', 'language' => 'pt']),
                'status' => 200,
                'error' => '',
                'errno' => 0,
            ]);

        $provider = new openai_compatible_stt($mockclient, [
            'endpoint' => 'https://stt.example.com/v1/audio/transcriptions',
            'apikey' => 'secret-key',
            'model' => 'whisper-large-v3',
            'timeout' => 25,
        ]);

        $request = new transcription_request(
            audiodata: 'fake-webm-bytes',
            mimetype: 'audio/webm',
            extension: 'webm',
            language: 'pt_br',
        );

        $result = $provider->transcribe($request);
        $this->assertSame('Olá mundo', $result->text);
        $this->assertSame(openai_compatible_stt::NAME, $result->provider);
        $this->assertSame('pt', $result->language);
    }

    /**
     * Test HTTP error status raises moodle_exception and attaches provider detail in debuginfo.
     */
    public function test_transcribe_http_error(): void {
        $this->resetAfterTest(true);

        $mockclient = $this->createMock(http_client::class);
        $mockclient->method('post_multipart')->willReturn([
            'body' => '{"error":{"message":"Incorrect API key provided","type":"invalid_request_error"}}',
            'status' => 401,
            'error' => '',
            'errno' => 0,
        ]);

        $provider = new openai_compatible_stt($mockclient, [
            'endpoint' => 'https://stt.example.com/v1/audio/transcriptions',
        ]);

        $request = new transcription_request('bytes', 'audio/webm', 'webm');
        try {
            $provider->transcribe($request);
            $this->fail('Expected moodle_exception for HTTP 401.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:provider_http_error', $e->errorcode);
            $this->assertSame('Incorrect API key provided', $e->debuginfo);
        }
    }

    /**
     * Test extract_error_detail handles OpenAI, FastAPI, plain text, and skips HTML pages.
     */
    public function test_extract_error_detail(): void {
        $this->assertSame(
            'Model not found',
            openai_compatible_stt::extract_error_detail('{"detail":"Model not found"}')
        );
        $this->assertSame(
            'unauthorized',
            openai_compatible_stt::extract_error_detail('{"error":"unauthorized"}')
        );
        $this->assertSame(
            'Bad gateway upstream',
            openai_compatible_stt::extract_error_detail('Bad gateway upstream')
        );
        $this->assertSame(
            '',
            openai_compatible_stt::extract_error_detail('<html><body><h1>502 Bad Gateway</h1></body></html>')
        );
    }

    /**
     * Test network error raises moodle_exception.
     */
    public function test_transcribe_network_error(): void {
        $this->resetAfterTest(true);

        $mockclient = $this->createMock(http_client::class);
        $mockclient->method('post_multipart')->willReturn([
            'body' => '',
            'status' => 0,
            'error' => 'Connection timed out',
            'errno' => 28,
        ]);

        $provider = new openai_compatible_stt($mockclient, [
            'endpoint' => 'https://stt.example.com/v1/audio/transcriptions',
        ]);

        $request = new transcription_request('bytes', 'audio/webm', 'webm');
        $this->expectException(moodle_exception::class);
        $provider->transcribe($request);
    }
}
