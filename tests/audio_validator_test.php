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

use local_voicehub\local\audio_validator;
use moodle_exception;

/**
 * Unit tests for audio_validator.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \local_voicehub\local\audio_validator
 */
final class audio_validator_test extends \advanced_testcase {
    /**
     * Test valid MIME types including codec parameters.
     */
    public function test_validate_mimetype_valid(): void {
        $result = audio_validator::validate_mimetype('audio/webm;codecs=opus');
        $this->assertSame('audio/webm', $result['mimetype']);
        $this->assertSame('webm', $result['extension']);

        $ogg = audio_validator::validate_mimetype(' AUDIO/OGG ; codecs=opus ');
        $this->assertSame('audio/ogg', $ogg['mimetype']);
        $this->assertSame('ogg', $ogg['extension']);
    }

    /**
     * Test unsupported MIME type throws moodle_exception.
     */
    public function test_validate_mimetype_invalid(): void {
        $this->expectException(moodle_exception::class);
        audio_validator::validate_mimetype('text/plain');
    }

    /**
     * Test base64 decoding with raw string and data URI prefix.
     */
    public function test_decode_base64_valid(): void {
        $raw = 'fake-audio-bytes-123';
        $encoded = base64_encode($raw);

        $this->assertSame($raw, audio_validator::decode_base64($encoded, 1024));
        $this->assertSame($raw, audio_validator::decode_base64('data:audio/webm;base64,' . $encoded, 1024));
    }

    /**
     * Test base64 decoding enforces maximum byte limit.
     */
    public function test_decode_base64_too_large(): void {
        $encoded = base64_encode(str_repeat('a', 100));
        $this->expectException(moodle_exception::class);
        audio_validator::decode_base64($encoded, 50);
    }

    /**
     * Test invalid base64 payload throws moodle_exception.
     */
    public function test_decode_base64_invalid(): void {
        $this->expectException(moodle_exception::class);
        audio_validator::decode_base64('not!valid@base64###', 1024);
    }

    /**
     * Test language normalisation.
     */
    public function test_normalise_language(): void {
        $this->assertSame('pt', audio_validator::normalise_language('pt_br'));
        $this->assertSame('en', audio_validator::normalise_language('en-US'));
        $this->assertSame('es', audio_validator::normalise_language('ES'));
        $this->assertSame('', audio_validator::normalise_language('invalid_12345'));
        $this->assertSame('', audio_validator::normalise_language(''));
    }

    /**
     * Test reading a valid uploaded audio file.
     */
    public function test_read_uploaded_file_valid(): void {
        $dir = make_request_directory();
        $path = $dir . '/sample.webm';
        file_put_contents($path, 'raw-binary-audio');

        $bytes = audio_validator::read_uploaded_file([
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => 16,
        ], 1024, false);

        $this->assertSame('raw-binary-audio', $bytes);
    }

    /**
     * Test reading an uploaded file that exceeds maxbytes throws error:audio_too_large.
     */
    public function test_read_uploaded_file_too_large(): void {
        $dir = make_request_directory();
        $path = $dir . '/large.webm';
        file_put_contents($path, str_repeat('x', 100));

        try {
            audio_validator::read_uploaded_file([
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => 100,
            ], 50, false);
            $this->fail('Expected moodle_exception for oversized file.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:audio_too_large', $e->errorcode);
        }
    }

    /**
     * Test PHP UPLOAD_ERR_INI_SIZE maps to error:audio_too_large.
     */
    public function test_read_uploaded_file_ini_size_error(): void {
        try {
            audio_validator::read_uploaded_file([
                'tmp_name' => '',
                'error' => UPLOAD_ERR_INI_SIZE,
                'size' => 0,
            ], 1024, false);
            $this->fail('Expected moodle_exception for UPLOAD_ERR_INI_SIZE.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:audio_too_large', $e->errorcode);
        }
    }

    /**
     * Test container magic byte signature validation for all supported audio formats.
     */
    public function test_validate_signature_valid_formats(): void {
        audio_validator::validate_signature("\x1A\x45\xDF\xA3rest", 'audio/webm');
        audio_validator::validate_signature("OggS\x00\x02", 'audio/ogg');
        audio_validator::validate_signature("RIFF\x24\x00\x00\x00WAVEfmt ", 'audio/wav');
        audio_validator::validate_signature("RIFF\x24\x00\x00\x00WAVEfmt ", 'audio/x-wav');
        audio_validator::validate_signature("fLaC\x00\x00\x00\x22", 'audio/flac');
        audio_validator::validate_signature("\x00\x00\x00\x18ftypM4A ", 'audio/mp4');
        audio_validator::validate_signature("\x00\x00\x00\x18ftypmp42", 'audio/x-m4a');
        audio_validator::validate_signature("ID3\x04\x00", 'audio/mpeg');
        audio_validator::validate_signature("\xFF\xFB\x90\x00", 'audio/mpeg');
        $this->addToAssertionCount(1);
    }

    /**
     * Test spoofed payload (e.g. PHP script claiming audio/webm) is rejected.
     */
    public function test_validate_signature_rejects_spoofed_payload(): void {
        try {
            audio_validator::validate_signature('<?php echo "not audio";', 'audio/webm');
            $this->fail('Expected moodle_exception for mismatched magic bytes.');
        } catch (moodle_exception $e) {
            $this->assertSame('error:invalid_audio', $e->errorcode);
        }
    }
}
