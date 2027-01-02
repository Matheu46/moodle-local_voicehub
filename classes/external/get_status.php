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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_voicehub\manager;

/**
 * External service returning VoiceHub availability and client limits for the current user.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_status extends external_api {
    /**
     * Define parameters for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Optional context ID to check availability in.', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Return VoiceHub STT availability and configured limits.
     *
     * @param int $contextid Optional context ID (defaults to system context).
     * @return array{sttavailable: bool, maxduration: int, maxbytes: int}
     */
    public static function execute(int $contextid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
        ]);

        $targetcontext = $params['contextid'] > 0
            ? context::instance_by_id($params['contextid'], MUST_EXIST)
            : context_system::instance();

        self::validate_context($targetcontext);

        $available = manager::is_stt_available($targetcontext);
        $limits = manager::get_stt_limits();

        return [
            'sttavailable' => $available,
            'maxduration' => $limits['maxduration'],
            'maxbytes' => $limits['maxbytes'],
            'allowedmimetypes' => $limits['allowedmimetypes'],
        ];
    }

    /**
     * Define return structure for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'sttavailable' => new external_value(PARAM_BOOL, 'Whether STT is available for the current user.'),
            'maxduration' => new external_value(PARAM_INT, 'Maximum recording duration in seconds.'),
            'maxbytes' => new external_value(PARAM_INT, 'Maximum audio payload size in bytes.'),
            'allowedmimetypes' => new external_multiple_structure(
                new external_value(PARAM_RAW_TRIMMED, 'Allowed audio MIME type.'),
                'List of supported audio MIME types.'
            ),
        ]);
    }
}
