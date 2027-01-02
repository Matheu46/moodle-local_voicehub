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
 * Web service repository for VoiceHub.
 *
 * @module      local_voicehub/repository
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Config from 'core/config';

/**
 * Transcribe a base64-encoded audio clip via the Moodle AJAX web service.
 *
 * @param {Object} params Request parameters.
 * @param {string} params.data Base64-encoded audio payload.
 * @param {string} params.mimetype Audio MIME type.
 * @param {string} [params.language=''] Optional language code hint.
 * @param {number} [params.contextid=0] Optional Moodle context ID.
 * @param {string} [params.prompt=''] Optional prompt/context hint.
 * @return {Promise<{text: string, provider: string, language: string}>}
 */
export const transcribe = ({data, mimetype, language = '', contextid = 0, prompt = ''}) => {
    return Ajax.call([{
        methodname: 'local_voicehub_transcribe',
        args: {
            data,
            mimetype,
            language,
            contextid,
            prompt,
        },
    }])[0];
};

/**
 * Transcribe a raw audio Blob via multipart/form-data upload (avoids base64 overhead).
 *
 * @param {Object} params Request parameters.
 * @param {Blob} params.blob Recorded audio Blob.
 * @param {string} [params.mimetype=''] Audio MIME type (defaults to blob.type).
 * @param {string} [params.language=''] Optional language code hint.
 * @param {number} [params.contextid=0] Optional Moodle context ID.
 * @param {string} [params.prompt=''] Optional prompt/context hint.
 * @return {Promise<{text: string, provider: string, language: string}>}
 */
export const transcribeBlob = async({blob, mimetype = '', language = '', contextid = 0, prompt = ''}) => {
    const effectiveMime = mimetype || (blob && blob.type) || 'audio/webm';
    const formData = new FormData();
    formData.append('sesskey', Config.sesskey);
    formData.append('audio', blob, 'recording');
    formData.append('mimetype', effectiveMime);
    if (language) {
        formData.append('language', language);
    }
    if (contextid > 0) {
        formData.append('contextid', String(contextid));
    }
    if (prompt) {
        formData.append('prompt', prompt);
    }

    const response = await fetch(`${Config.wwwroot}/local/voicehub/upload.php`, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
    });

    let payload = null;
    try {
        payload = await response.json();
    } catch (e) {
        payload = null;
    }

    if (!response.ok || !payload || payload.error) {
        const message = (payload && payload.message)
            || `Audio transcription failed (HTTP ${response.status}).`;
        const err = new Error(message);
        err.errorcode = (payload && payload.errorcode) || 'error:transcription_failed';
        err.status = response.status;
        throw err;
    }

    return {
        text: payload.text || '',
        provider: payload.provider || '',
        language: payload.language || '',
    };
};

/**
 * Retrieve VoiceHub availability and configured client limits.
 *
 * @param {number} [contextid=0] Optional Moodle context ID.
 * @return {Promise<{sttavailable: boolean, maxduration: number, maxbytes: number}>}
 */
export const getStatus = (contextid = 0) => {
    return Ajax.call([{
        methodname: 'local_voicehub_get_status',
        args: {contextid},
    }])[0];
};
