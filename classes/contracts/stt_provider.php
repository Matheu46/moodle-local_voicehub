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

namespace local_voicehub\contracts;

use local_voicehub\dto\transcription_request;
use local_voicehub\dto\transcription_result;

/**
 * Contract for speech-to-text provider drivers.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface stt_provider {
    /**
     * Return the unique short identifier for this provider.
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Check whether this provider has all required settings configured.
     *
     * @return bool
     */
    public function is_configured(): bool;

    /**
     * Transcribe the given audio request into text.
     *
     * @param transcription_request $request Validated transcription request.
     * @return transcription_result
     */
    public function transcribe(transcription_request $request): transcription_result;
}
