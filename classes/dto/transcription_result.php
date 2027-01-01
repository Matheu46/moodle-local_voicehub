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

namespace local_voicehub\dto;

/**
 * Immutable result payload returned by a speech-to-text provider.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcription_result {
    /** @var string Transcribed text. */
    public readonly string $text;

    /** @var string Provider identifier that processed the request. */
    public readonly string $provider;

    /** @var string Detected or requested language, if available. */
    public readonly string $language;

    /**
     * Constructor.
     *
     * @param string $text Transcribed text.
     * @param string $provider Provider identifier that processed the request.
     * @param string $language Detected or requested language, if available.
     */
    public function __construct(
        string $text,
        string $provider,
        string $language = '',
    ) {
        $this->text = $text;
        $this->provider = $provider;
        $this->language = $language;
    }
}
