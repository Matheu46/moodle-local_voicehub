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
 * English language strings for local_voicehub.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['cachedef_ratelimit'] = 'VoiceHub per-user request rate limiting';
$string['error:audio_too_large'] = 'The recorded audio exceeds the maximum allowed file size.';
$string['error:empty_audio'] = 'The recorded audio is empty.';
$string['error:invalid_audio'] = 'The audio payload is invalid or corrupted.';
$string['error:invalid_mimetype'] = 'Unsupported audio format: {$a}.';
$string['error:invalid_provider_response'] = 'The transcription provider returned an unexpected response.';
$string['error:no_speech'] = 'No speech was detected. Please try again.';
$string['error:provider_http_error'] = 'The transcription provider returned HTTP status {$a}.';
$string['error:provider_not_configured'] = 'No speech-to-text provider endpoint is configured in VoiceHub.';
$string['error:provider_unreachable'] = 'Could not reach the transcription provider: {$a}';
$string['error:rate_limit_exceeded'] = 'Too many transcription requests. Please wait a moment and try again.';
$string['error:stt_disabled'] = 'VoiceHub speech-to-text is currently disabled.';
$string['error:transcription_failed'] = 'Audio transcription failed. Please try again.';
$string['error:unknown_provider'] = 'Unknown speech-to-text provider: {$a}.';
$string['event:audio_transcribed'] = 'Audio transcribed via VoiceHub';
$string['pluginname'] = 'VoiceHub';
$string['privacy:metadata:stt_provider'] = 'Audio clips recorded by the user are forwarded to the speech-to-text endpoint configured by the site administrator for transcription. VoiceHub does not store audio files or transcripts in Moodle.';
$string['privacy:metadata:stt_provider:audio'] = 'The recorded audio clip sent for speech-to-text transcription.';
$string['privacy:metadata:stt_provider:language'] = 'The language code hint sent alongside the audio clip to improve transcription accuracy.';
$string['provider:openai_compatible'] = 'OpenAI-compatible (/v1/audio/transcriptions)';
$string['setting:limits_heading'] = 'Security and limits';
$string['setting:limits_heading_desc'] = 'Configure abuse protection limits for VoiceHub requests.';
$string['setting:rate_limit_per_minute'] = 'Requests per user per minute';
$string['setting:rate_limit_per_minute_desc'] = 'Maximum number of transcription requests a single user can send per minute.';
$string['setting:rate_limit_unlimited'] = 'Unlimited';
$string['setting:stt_apikey'] = 'API key';
$string['setting:stt_apikey_desc'] = 'Bearer token sent in the Authorization header. Leave empty for self-hosted servers that do not require authentication.';
$string['setting:stt_enabled'] = 'Enable speech-to-text';
$string['setting:stt_enabled_desc'] = 'Allow compatible plugins to transcribe user voice recordings through VoiceHub.';
$string['setting:stt_endpoint'] = 'Transcription endpoint URL';
$string['setting:stt_endpoint_desc'] = 'Full URL of an OpenAI-compatible transcription endpoint (for example, https://api.openai.com/v1/audio/transcriptions or http://whisper:8000/v1/audio/transcriptions). Note: for internal/private network hosts, ensure the host is allowed under Site administration > Security > HTTP security.';
$string['setting:stt_heading'] = 'Speech-to-Text (STT)';
$string['setting:stt_heading_desc'] = 'Configure the speech-to-text provider shared across compatible Moodle plugins. After saving your settings, you can verify connectivity on the {$a} page.';
$string['setting:stt_language'] = 'Default language';
$string['setting:stt_language_desc'] = 'Optional ISO-639-1 language code (e.g. "pt", "en"). Leave empty to automatically use the current Moodle user language.';
$string['setting:stt_max_bytes'] = 'Maximum audio size';
$string['setting:stt_max_bytes_desc'] = 'Maximum decoded audio size accepted per transcription request.';
$string['setting:stt_max_duration'] = 'Maximum recording duration';
$string['setting:stt_max_duration_desc'] = 'Maximum recording length (in seconds) enforced by client plugins using VoiceHub.';
$string['setting:stt_model'] = 'Model name';
$string['setting:stt_model_desc'] = 'Model identifier sent to the provider (e.g. "whisper-1", "whisper-large-v3-turbo", or a self-hosted Whisper model name).';
$string['setting:stt_provider'] = 'Speech-to-text provider';
$string['setting:stt_provider_desc'] = 'Select the backend driver used to transcribe audio.';
$string['setting:stt_timeout'] = 'Request timeout';
$string['setting:stt_timeout_desc'] = 'Maximum time in seconds to wait for a response from the transcription provider.';
$string['testconnection:back'] = 'Back to VoiceHub settings';
$string['testconnection:desc'] = 'Send a short test WAV audio sample to the configured speech-to-text endpoint to verify connectivity, authentication, and HTTP security settings.';
$string['testconnection:failed'] = 'Connection test failed: {$a}';
$string['testconnection:run'] = 'Test speech-to-text connection';
$string['testconnection:success'] = 'Connection succeeded using provider "{$a->provider}" ({$a->ms} ms).';
$string['testconnection:title'] = 'Test VoiceHub connection';
$string['voicehub:manage'] = 'Manage VoiceHub settings and run connection tests';
$string['voicehub:transcribe'] = 'Transcribe audio using VoiceHub';
