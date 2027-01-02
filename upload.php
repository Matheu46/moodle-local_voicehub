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

/**
 * Multipart audio upload endpoint for VoiceHub speech-to-text.
 *
 * Avoids the ~33% payload overhead of base64-encoding binary audio over core/ajax.
 *
 * @package     local_voicehub
 * @copyright   2027 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

use local_voicehub\dto\transcription_request;
use local_voicehub\local\audio_validator;
use local_voicehub\manager;

header('Content-Type: application/json; charset=utf-8');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'error' => true,
            'errorcode' => 'methodnotallowed',
            'message' => 'Only POST requests are allowed.',
        ]);
        exit;
    }

    require_login(null, false);
    require_sesskey();

    $contextid = optional_param('contextid', 0, PARAM_INT);
    $language = optional_param('language', '', PARAM_ALPHANUMEXT);
    $mimetype = optional_param('mimetype', '', PARAM_RAW_TRIMMED);
    $prompt = optional_param('prompt', '', PARAM_RAW_TRIMMED);

    $targetcontext = $contextid > 0
        ? context::instance_by_id($contextid, MUST_EXIST)
        : context_system::instance();

    if ($targetcontext->contextlevel === CONTEXT_MODULE) {
        [$course, $cm] = get_course_and_cm_from_cmid($targetcontext->instanceid);
        require_login($course, false, $cm);
    } else if ($coursecontext = $targetcontext->get_course_context(false)) {
        require_login($coursecontext->instanceid, false);
    }

    if (isguestuser()) {
        throw new require_login_exception('Guests cannot use VoiceHub');
    }
    require_capability('local/voicehub:transcribe', $targetcontext);

    if (empty($_FILES['audio']) || !is_array($_FILES['audio'])) {
        throw new moodle_exception('error:empty_audio', 'local_voicehub');
    }

    $effectivemime = $mimetype !== '' ? $mimetype : (string) ($_FILES['audio']['type'] ?? '');
    $normalised = audio_validator::validate_mimetype($effectivemime);

    $limits = manager::get_stt_limits();
    $binary = audio_validator::read_uploaded_file($_FILES['audio'], $limits['maxbytes']);

    // Release PHP session lock before performing potentially slow remote HTTP request.
    \core\session\manager::write_close();

    $request = new transcription_request(
        audiodata: $binary,
        mimetype: $normalised['mimetype'],
        extension: $normalised['extension'],
        language: $language,
        prompt: $prompt,
    );

    $result = manager::transcribe($request, $targetcontext);

    echo json_encode([
        'text' => $result->text,
        'provider' => $result->provider,
        'language' => $result->language,
    ]);
} catch (require_login_exception | required_capability_exception $e) {
    http_response_code(403);
    echo json_encode([
        'error' => true,
        'errorcode' => $e->errorcode ?? 'nopermissions',
        'message' => $e->getMessage(),
    ]);
} catch (moodle_exception $e) {
    $status = match ($e->errorcode) {
        'error:rate_limit_exceeded' => 429,
        'error:audio_too_large' => 413,
        'error:empty_audio', 'error:invalid_audio', 'error:invalid_mimetype' => 400,
        'error:provider_unreachable', 'error:provider_http_error', 'error:invalid_provider_response' => 502,
        'error:stt_disabled', 'error:provider_not_configured' => 503,
        default => 400,
    };
    http_response_code($status);
    echo json_encode([
        'error' => true,
        'errorcode' => $e->errorcode,
        'message' => $e->getMessage(),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => true,
        'errorcode' => 'error:transcription_failed',
        'message' => get_string('error:transcription_failed', 'local_voicehub'),
    ]);
}
