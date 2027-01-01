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
 * Immutable request payload for speech-to-text transcription.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcription_request {
    /** @var string Raw binary audio content. */
    public readonly string $audiodata;

    /** @var string Normalised audio MIME type (e.g. audio/webm). */
    public readonly string $mimetype;

    /** @var string File extension without leading dot (e.g. webm). */
    public readonly string $extension;

    /** @var string Optional ISO-639-1 language code (e.g. pt, en). */
    public readonly string $language;

    /** @var string Optional prompt/context hint for the model. */
    public readonly string $prompt;

    /**
     * Constructor.
     *
     * @param string $audiodata Raw binary audio content.
     * @param string $mimetype Normalised audio MIME type (e.g. audio/webm).
     * @param string $extension File extension without leading dot (e.g. webm).
     * @param string $language Optional ISO-639-1 language code (e.g. pt, en).
     * @param string $prompt Optional prompt/context hint for the model.
     */
    public function __construct(
        string $audiodata,
        string $mimetype,
        string $extension,
        string $language = '',
        string $prompt = '',
    ) {
        $this->audiodata = $audiodata;
        $this->mimetype = $mimetype;
        $this->extension = $extension;
        $this->language = $language;
        $this->prompt = $prompt;
    }
}
