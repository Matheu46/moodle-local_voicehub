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

/**
 * Transcribe a base64-encoded audio clip via VoiceHub.
 *
 * @param {Object} params Request parameters.
 * @param {string} params.data Base64-encoded audio payload.
 * @param {string} params.mimetype Audio MIME type.
 * @param {string} [params.language=''] Optional language code hint.
 * @param {number} [params.contextid=0] Optional Moodle context ID.
 * @return {Promise<{text: string, provider: string, language: string}>}
 */
export const transcribe = ({data, mimetype, language = '', contextid = 0}) => {
    return Ajax.call([{
        methodname: 'local_voicehub_transcribe',
        args: {
            data,
            mimetype,
            language,
            contextid,
        },
    }])[0];
};

/**
 * Retrieve VoiceHub availability and configured client limits.
 *
 * @return {Promise<{sttavailable: boolean, maxduration: number, maxbytes: number}>}
 */
export const getStatus = () => {
    return Ajax.call([{
        methodname: 'local_voicehub_get_status',
        args: {},
    }])[0];
};
