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
 * Admin connection test page for local_voicehub.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login();
$syscontext = context_system::instance();
require_capability('local/voicehub:manage', $syscontext);

$url = new moodle_url('/local/voicehub/test_connection.php');
$PAGE->set_url($url);
$PAGE->set_context($syscontext);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('testconnection:title', 'local_voicehub'));
$PAGE->set_heading(get_string('testconnection:title', 'local_voicehub'));

$runtest = optional_param('runtest', 0, PARAM_BOOL);
$resultmessage = null;
$resulttype = null;

if ($runtest && confirm_sesskey()) {
    $provider = \local_voicehub\manager::get_stt_provider();
    if (!$provider->is_configured()) {
        $resultmessage = get_string('error:provider_not_configured', 'local_voicehub');
        $resulttype = \core\output\notification::NOTIFY_WARNING;
    } else {
        try {
            // Generate a tiny 0.5-second silent 16kHz mono 16-bit PCM WAV sample.
            $samplerate = 16000;
            $numsamples = 8000;
            $datasize = $numsamples * 2;
            $wav = 'RIFF'
                . pack('V', 36 + $datasize)
                . 'WAVEfmt '
                . pack('VvvVVvv', 16, 1, 1, $samplerate, $samplerate * 2, 2, 16)
                . 'data'
                . pack('V', $datasize)
                . str_repeat("\0", $datasize);

            $request = new \local_voicehub\dto\transcription_request(
                audiodata: $wav,
                mimetype: 'audio/wav',
                extension: 'wav',
            );

            $result = $provider->transcribe($request);
            $resultmessage = get_string('testconnection:success', 'local_voicehub', $result->provider);
            $resulttype = \core\output\notification::NOTIFY_SUCCESS;
        } catch (Throwable $e) {
            $resultmessage = get_string('testconnection:failed', 'local_voicehub', $e->getMessage());
            $resulttype = \core\output\notification::NOTIFY_ERROR;
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('testconnection:title', 'local_voicehub'));

echo html_writer::tag('p', get_string('testconnection:desc', 'local_voicehub'));

if ($resultmessage !== null) {
    echo $OUTPUT->notification($resultmessage, $resulttype);
}

$buttonurl = new moodle_url('/local/voicehub/test_connection.php', [
    'runtest' => 1,
    'sesskey' => sesskey(),
]);
echo html_writer::div(
    $OUTPUT->single_button($buttonurl, get_string('testconnection:run', 'local_voicehub'), 'post'),
    'mb-3'
);

$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_voicehub']);
echo html_writer::link($settingsurl, get_string('testconnection:back', 'local_voicehub'));

echo $OUTPUT->footer();
