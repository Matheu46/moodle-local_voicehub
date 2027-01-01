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

namespace local_voicehub\privacy;

use core_privacy\local\metadata\collection;

/**
 * Privacy API provider for local_voicehub.
 *
 * VoiceHub does not persist user audio or transcripts in Moodle. When enabled,
 * it forwards user audio clips to the administrator-configured external or
 * self-hosted transcription endpoint.
 *
 * @package     local_voicehub
 * @category    privacy
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\data_provider {
    /**
     * Return metadata about external data transmissions performed by VoiceHub.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link(
            'stt_provider',
            [
                'audio' => 'privacy:metadata:stt_provider:audio',
                'language' => 'privacy:metadata:stt_provider:language',
            ],
            'privacy:metadata:stt_provider'
        );

        return $collection;
    }
}
