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

namespace local_voicehub\local;

use moodle_exception;

/**
 * Validates and normalises incoming audio payloads for transcription.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class audio_validator {
    /** @var array<string, string> Allowed audio MIME types mapped to file extensions. */
    public const ALLOWED_MIMETYPES = [
        'audio/webm' => 'webm',
        'audio/ogg' => 'ogg',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/mpeg' => 'mp3',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/flac' => 'flac',
    ];

    /**
     * Normalise and validate a MIME type string (stripping codec parameters).
     *
     * @param string $mimetype Raw MIME type (e.g. "audio/webm;codecs=opus").
     * @return array{mimetype: string, extension: string}
     * @throws moodle_exception If the MIME type is not allowed.
     */
    public static function validate_mimetype(string $mimetype): array {
        $parts = explode(';', trim($mimetype));
        $base = strtolower(trim($parts[0] ?? ''));

        if (!isset(self::ALLOWED_MIMETYPES[$base])) {
            throw new moodle_exception('error:invalid_mimetype', 'local_voicehub', '', $base);
        }

        return [
            'mimetype' => $base,
            'extension' => self::ALLOWED_MIMETYPES[$base],
        ];
    }

    /**
     * Decode base64 audio data and verify it is non-empty and within the byte limit.
     *
     * @param string $base64 Base64-encoded audio (optionally prefixed with a data URI).
     * @param int $maxbytes Maximum allowed decoded size in bytes.
     * @return string Decoded binary audio content.
     * @throws moodle_exception If decoding fails, audio is empty, or size exceeds limit.
     */
    public static function decode_base64(string $base64, int $maxbytes): string {
        $trimmed = trim($base64);
        if (str_starts_with($trimmed, 'data:')) {
            $comma = strpos($trimmed, ',');
            if ($comma === false) {
                throw new moodle_exception('error:invalid_audio', 'local_voicehub');
            }
            $trimmed = substr($trimmed, $comma + 1);
        }

        if ($trimmed === '') {
            throw new moodle_exception('error:empty_audio', 'local_voicehub');
        }

        // Fast upper-bound check before allocating decoded bytes.
        $maxbase64length = (int) ceil($maxbytes * 4 / 3) + 16;
        if (strlen($trimmed) > $maxbase64length) {
            throw new moodle_exception('error:audio_too_large', 'local_voicehub');
        }

        $binary = base64_decode($trimmed, true);
        if ($binary === false || $binary === '') {
            throw new moodle_exception('error:invalid_audio', 'local_voicehub');
        }

        if (strlen($binary) > $maxbytes) {
            throw new moodle_exception('error:audio_too_large', 'local_voicehub');
        }

        return $binary;
    }

    /**
     * Validate raw binary audio size.
     *
     * @param string $binary Raw binary audio data.
     * @param int $maxbytes Maximum allowed size in bytes.
     * @throws moodle_exception If empty or over limit.
     */
    public static function validate_binary(string $binary, int $maxbytes): void {
        $length = strlen($binary);
        if ($length === 0) {
            throw new moodle_exception('error:empty_audio', 'local_voicehub');
        }
        if ($length > $maxbytes) {
            throw new moodle_exception('error:audio_too_large', 'local_voicehub');
        }
    }

    /**
     * Verify that binary audio content starts with the expected container magic bytes.
     *
     * Helps reject spoofed uploads (e.g. text/HTML/scripts masquerading as audio).
     *
     * @param string $binary Raw binary audio data.
     * @param string $mimetype Normalised MIME type (from validate_mimetype()).
     * @throws moodle_exception If the binary header does not match the declared MIME type.
     */
    public static function validate_signature(string $binary, string $mimetype): void {
        $len = strlen($binary);
        $valid = match ($mimetype) {
            'audio/webm' => $len >= 4 && str_starts_with($binary, "\x1A\x45\xDF\xA3"),
            'audio/ogg' => $len >= 4 && str_starts_with($binary, 'OggS'),
            'audio/wav', 'audio/x-wav' => $len >= 12
                && str_starts_with($binary, 'RIFF')
                && substr($binary, 8, 4) === 'WAVE',
            'audio/flac' => $len >= 4 && str_starts_with($binary, 'fLaC'),
            'audio/mp4', 'audio/x-m4a' => $len >= 8 && substr($binary, 4, 4) === 'ftyp',
            'audio/mpeg' => ($len >= 3 && str_starts_with($binary, 'ID3'))
                || ($len >= 2 && ord($binary[0]) === 0xFF && (ord($binary[1]) & 0xE0) === 0xE0),
            default => false,
        };

        if (!$valid) {
            throw new moodle_exception('error:invalid_audio', 'local_voicehub');
        }
    }

    /**
     * Validate and read an uploaded audio file entry from $_FILES.
     *
     * Checks upload error codes and file size before reading bytes into memory.
     *
     * @param array $fileinfo Entry from $_FILES (keys: tmp_name, error, size).
     * @param int $maxbytes Maximum allowed file size in bytes.
     * @param bool $requireuploaded Whether to enforce is_uploaded_file() (set false in unit tests).
     * @return string Raw binary audio content.
     * @throws moodle_exception If upload failed, file is empty, or exceeds size limit.
     */
    public static function read_uploaded_file(array $fileinfo, int $maxbytes, bool $requireuploaded = true): string {
        $error = (int) ($fileinfo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new moodle_exception('error:audio_too_large', 'local_voicehub');
        }
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new moodle_exception('error:empty_audio', 'local_voicehub');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new moodle_exception('error:invalid_audio', 'local_voicehub');
        }

        $tmpname = (string) ($fileinfo['tmp_name'] ?? '');
        if ($tmpname === '' || !is_file($tmpname) || ($requireuploaded && !is_uploaded_file($tmpname))) {
            throw new moodle_exception('error:invalid_audio', 'local_voicehub');
        }

        $filesize = filesize($tmpname);
        if ($filesize === false || $filesize === 0) {
            throw new moodle_exception('error:empty_audio', 'local_voicehub');
        }
        if ($filesize > $maxbytes) {
            throw new moodle_exception('error:audio_too_large', 'local_voicehub');
        }

        $binary = file_get_contents($tmpname);
        if ($binary === false || $binary === '') {
            throw new moodle_exception('error:invalid_audio', 'local_voicehub');
        }

        return $binary;
    }

    /**
     * Normalise a language code to a short ISO-639-1 code suitable for STT providers.
     *
     * @param string $language Raw language code (e.g. "pt_br", "en-US", "pt").
     * @return string Normalised 2-letter code or empty string if invalid.
     */
    public static function normalise_language(string $language): string {
        $clean = strtolower(trim($language));
        if ($clean === '') {
            return '';
        }

        $parts = preg_split('/[-_]/', $clean);
        $primary = $parts[0] ?? '';

        if (!preg_match('/^[a-z]{2,3}$/', $primary)) {
            return '';
        }

        return $primary;
    }
}
