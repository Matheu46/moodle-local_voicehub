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

use context;
use context_system;
use local_voicehub\contracts\stt_provider;
use local_voicehub\dto\transcription_request;
use local_voicehub\dto\transcription_result;
use local_voicehub\event\audio_transcribed;
use local_voicehub\local\audio_validator;
use local_voicehub\local\rate_limiter;
use local_voicehub\provider\openai_compatible_stt;
use moodle_exception;

/**
 * Public facade for VoiceHub services consumed by other Moodle plugins.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class manager {
    /** @var int Default max recording duration in seconds. */
    public const DEFAULT_MAX_DURATION = 60;

    /** @var int Default max audio payload size in bytes (5 MB). */
    public const DEFAULT_MAX_BYTES = 5242880;

    /**
     * Check whether speech-to-text is enabled, properly configured, and permitted for the user.
     *
     * @param context|null $context Optional context (defaults to system context).
     * @param int|null $userid Optional user ID (defaults to current user).
     * @return bool
     */
    public static function is_stt_available(?context $context = null, ?int $userid = null): bool {
        if (!self::is_stt_enabled()) {
            return false;
        }

        try {
            if (!self::get_stt_provider()->is_configured()) {
                return false;
            }
        } catch (moodle_exception) {
            return false;
        }

        $targetcontext = $context ?? context_system::instance();
        $targetuser = $userid;
        if ($targetuser === null) {
            if (!isloggedin() || isguestuser()) {
                return false;
            }
        } else if (isguestuser($targetuser)) {
            return false;
        }

        return has_capability('local/voicehub:transcribe', $targetcontext, $targetuser);
    }

    /**
     * Check whether speech-to-text is globally enabled in plugin settings.
     *
     * @return bool
     */
    public static function is_stt_enabled(): bool {
        return (bool) get_config('local_voicehub', 'stt_enabled');
    }

    /**
     * Return configured speech-to-text limits for client applications.
     *
     * @return array{maxduration: int, maxbytes: int, allowedmimetypes: string[]}
     */
    public static function get_stt_limits(): array {
        $maxduration = (int) get_config('local_voicehub', 'stt_max_duration');
        $maxbytes = (int) get_config('local_voicehub', 'stt_max_bytes');

        return [
            'maxduration' => $maxduration > 0 ? $maxduration : self::DEFAULT_MAX_DURATION,
            'maxbytes' => $maxbytes > 0 ? $maxbytes : self::DEFAULT_MAX_BYTES,
            'allowedmimetypes' => array_keys(audio_validator::ALLOWED_MIMETYPES),
        ];
    }

    /**
     * Instantiate the configured speech-to-text provider driver.
     *
     * @return stt_provider
     * @throws moodle_exception If the configured provider identifier is unknown.
     */
    public static function get_stt_provider(): stt_provider {
        $providername = trim((string) get_config('local_voicehub', 'stt_provider'));
        return match ($providername) {
            openai_compatible_stt::NAME, '' => new openai_compatible_stt(),
            default => throw new moodle_exception('error:unknown_provider', 'local_voicehub', '', $providername),
        };
    }

    /**
     * Transcribe an audio clip after validating permissions, payload limits, and rate limits.
     *
     * @param transcription_request $request Audio request DTO.
     * @param context|null $context Optional context for audit logging (defaults to system context).
     * @param int|null $userid Optional user ID (defaults to current user).
     * @param stt_provider|null $provider Optional provider override (useful for unit tests).
     * @return transcription_result
     * @throws moodle_exception If disabled, unauthorised, invalid, rate-limited, or provider fails.
     */
    public static function transcribe(
        transcription_request $request,
        ?context $context = null,
        ?int $userid = null,
        ?stt_provider $provider = null,
    ): transcription_result {
        global $USER;

        $targetcontext = $context ?? context_system::instance();
        $targetuserid = $userid ?? (int) $USER->id;

        if (!self::is_stt_enabled()) {
            throw new moodle_exception('error:stt_disabled', 'local_voicehub');
        }

        if ($targetuserid <= 0 || isguestuser($targetuserid)) {
            throw new \require_login_exception('Guests cannot use VoiceHub');
        }

        require_capability('local/voicehub:transcribe', $targetcontext, $targetuserid);

        $driver = $provider ?? self::get_stt_provider();
        if (!$driver->is_configured()) {
            throw new moodle_exception('error:provider_not_configured', 'local_voicehub');
        }

        $limits = self::get_stt_limits();
        $normalised = audio_validator::validate_mimetype($request->mimetype);
        audio_validator::validate_binary($request->audiodata, $limits['maxbytes']);
        audio_validator::validate_signature($request->audiodata, $normalised['mimetype']);

        $ratelimit = (int) get_config('local_voicehub', 'rate_limit_per_minute');
        rate_limiter::consume($targetuserid, 'stt', $ratelimit);

        $cleanrequest = new transcription_request(
            audiodata: $request->audiodata,
            mimetype: $normalised['mimetype'],
            extension: $normalised['extension'],
            language: $request->language,
            prompt: $request->prompt,
        );

        $result = $driver->transcribe($cleanrequest);

        $event = audio_transcribed::create([
            'context' => $targetcontext,
            'userid' => $targetuserid,
            'other' => [
                'provider' => $result->provider,
                'bytes' => strlen($cleanrequest->audiodata),
                'mimetype' => $cleanrequest->mimetype,
            ],
        ]);
        $event->trigger();

        return $result;
    }
}
