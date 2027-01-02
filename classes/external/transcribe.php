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

namespace local_voicehub\external;

use context;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_voicehub\dto\transcription_request;
use local_voicehub\local\audio_validator;
use local_voicehub\manager;

/**
 * External service to transcribe an audio clip using VoiceHub.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class transcribe extends external_api {
    /**
     * Define parameters for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'data' => new external_value(PARAM_RAW, 'Base64-encoded audio content.'),
            'mimetype' => new external_value(PARAM_RAW_TRIMMED, 'Audio MIME type (e.g. audio/webm).'),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Optional language hint (e.g. pt, en).', VALUE_DEFAULT, ''),
            'contextid' => new external_value(PARAM_INT, 'Optional context ID for logging.', VALUE_DEFAULT, 0),
            'prompt' => new external_value(PARAM_RAW_TRIMMED, 'Optional prompt or context hint for the model.', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Execute speech-to-text transcription.
     *
     * @param string $data Base64-encoded audio.
     * @param string $mimetype Audio MIME type.
     * @param string $language Optional ISO language hint.
     * @param int $contextid Optional context ID.
     * @param string $prompt Optional prompt or context hint.
     * @return array{text: string, provider: string, language: string}
     */
    public static function execute(
        string $data,
        string $mimetype,
        string $language = '',
        int $contextid = 0,
        string $prompt = '',
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'data' => $data,
            'mimetype' => $mimetype,
            'language' => $language,
            'contextid' => $contextid,
            'prompt' => $prompt,
        ]);

        $targetcontext = $params['contextid'] > 0
            ? context::instance_by_id($params['contextid'], MUST_EXIST)
            : context_system::instance();

        self::validate_context($targetcontext);
        if (isguestuser()) {
            throw new \require_login_exception('Guests cannot use VoiceHub');
        }
        require_capability('local/voicehub:transcribe', $targetcontext);

        $limits = manager::get_stt_limits();
        $normalised = audio_validator::validate_mimetype($params['mimetype']);
        $binary = audio_validator::decode_base64($params['data'], $limits['maxbytes']);

        // Release PHP session lock before performing potentially slow remote HTTP request.
        if (!PHPUNIT_TEST) {
            \core\session\manager::write_close();
        }

        $request = new transcription_request(
            audiodata: $binary,
            mimetype: $normalised['mimetype'],
            extension: $normalised['extension'],
            language: $params['language'],
            prompt: $params['prompt'],
        );

        $result = manager::transcribe($request, $targetcontext);

        return [
            'text' => $result->text,
            'provider' => $result->provider,
            'language' => $result->language,
        ];
    }

    /**
     * Define return structure for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'text' => new external_value(PARAM_RAW, 'Transcribed text.'),
            'provider' => new external_value(PARAM_ALPHANUMEXT, 'Provider identifier.'),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'Language code, if available.'),
        ]);
    }
}
