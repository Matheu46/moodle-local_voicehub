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
 * External service definitions for local_voicehub.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_voicehub_transcribe' => [
        'classname' => 'local_voicehub\\external\\transcribe',
        'methodname' => 'execute',
        'description' => 'Transcribe an audio clip using the configured speech-to-text provider.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_voicehub_get_status' => [
        'classname' => 'local_voicehub\\external\\get_status',
        'methodname' => 'execute',
        'description' => 'Get the current VoiceHub availability and limits for the current user.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
