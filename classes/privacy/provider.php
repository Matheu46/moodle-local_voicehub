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

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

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
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Return metadata about external data transmissions performed by VoiceHub.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    #[\Override]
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

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * VoiceHub does not store personal data locally in Moodle.
     *
     * @param int $userid The user to search.
     * @return contextlist
     */
    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        // VoiceHub does not store personal data locally in Moodle.
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     */
    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        // VoiceHub does not store personal data locally in Moodle.
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param context $context The specific context to delete data for.
     */
    #[\Override]
    public static function delete_data_for_all_users_in_context(context $context): void {
        // VoiceHub does not store personal data locally in Moodle.
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user information to delete information for.
     */
    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        // VoiceHub does not store personal data locally in Moodle.
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        // VoiceHub does not store personal data locally in Moodle.
    }
}
