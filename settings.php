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
 * Admin settings for local_voicehub.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_voicehub', get_string('pluginname', 'local_voicehub'));

    $testurl = new moodle_url('/local/voicehub/test_connection.php');
    $testlink = html_writer::link($testurl, get_string('testconnection:title', 'local_voicehub'));

    // Speech-to-Text heading.
    $settings->add(new admin_setting_heading(
        'local_voicehub/stt_heading',
        get_string('setting:stt_heading', 'local_voicehub'),
        get_string('setting:stt_heading_desc', 'local_voicehub', $testlink)
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_voicehub/stt_enabled',
        get_string('setting:stt_enabled', 'local_voicehub'),
        get_string('setting:stt_enabled_desc', 'local_voicehub'),
        0
    ));

    $settings->add(new admin_setting_configselect(
        'local_voicehub/stt_provider',
        get_string('setting:stt_provider', 'local_voicehub'),
        get_string('setting:stt_provider_desc', 'local_voicehub'),
        'openai_compatible',
        [
            'openai_compatible' => get_string('provider:openai_compatible', 'local_voicehub'),
        ]
    ));

    $settings->add(new admin_setting_configtext(
        'local_voicehub/stt_endpoint',
        get_string('setting:stt_endpoint', 'local_voicehub'),
        get_string('setting:stt_endpoint_desc', 'local_voicehub'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_voicehub/stt_apikey',
        get_string('setting:stt_apikey', 'local_voicehub'),
        get_string('setting:stt_apikey_desc', 'local_voicehub'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'local_voicehub/stt_model',
        get_string('setting:stt_model', 'local_voicehub'),
        get_string('setting:stt_model_desc', 'local_voicehub'),
        'whisper-1',
        PARAM_TEXT
    ));

    $settings->add(new admin_setting_configtext(
        'local_voicehub/stt_language',
        get_string('setting:stt_language', 'local_voicehub'),
        get_string('setting:stt_language_desc', 'local_voicehub'),
        '',
        PARAM_ALPHANUMEXT
    ));

    $settings->add(new admin_setting_configselect(
        'local_voicehub/stt_max_duration',
        get_string('setting:stt_max_duration', 'local_voicehub'),
        get_string('setting:stt_max_duration_desc', 'local_voicehub'),
        60,
        [
            30 => '30 s',
            60 => '60 s',
            120 => '120 s',
            180 => '180 s',
        ]
    ));

    $settings->add(new admin_setting_configselect(
        'local_voicehub/stt_max_bytes',
        get_string('setting:stt_max_bytes', 'local_voicehub'),
        get_string('setting:stt_max_bytes_desc', 'local_voicehub'),
        5242880,
        [
            2097152 => '2 MB',
            5242880 => '5 MB',
            10485760 => '10 MB',
        ]
    ));

    $settings->add(new admin_setting_configselect(
        'local_voicehub/stt_timeout',
        get_string('setting:stt_timeout', 'local_voicehub'),
        get_string('setting:stt_timeout_desc', 'local_voicehub'),
        30,
        [
            15 => '15 s',
            30 => '30 s',
            60 => '60 s',
        ]
    ));

    // Security & Limits heading.
    $settings->add(new admin_setting_heading(
        'local_voicehub/limits_heading',
        get_string('setting:limits_heading', 'local_voicehub'),
        get_string('setting:limits_heading_desc', 'local_voicehub')
    ));

    $settings->add(new admin_setting_configselect(
        'local_voicehub/rate_limit_per_minute',
        get_string('setting:rate_limit_per_minute', 'local_voicehub'),
        get_string('setting:rate_limit_per_minute_desc', 'local_voicehub'),
        10,
        [
            0 => get_string('setting:rate_limit_unlimited', 'local_voicehub'),
            5 => '5',
            10 => '10',
            20 => '20',
            30 => '30',
        ]
    ));

    $ADMIN->add('localplugins', $settings);
}
