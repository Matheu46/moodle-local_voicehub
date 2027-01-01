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

namespace local_voicehub\local;

use cache;
use core\lock\lock_config;
use moodle_exception;

/**
 * Simple per-user per-minute rate limiter backed by Moodle MUC cache and lock API.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_limiter {
    /** @var int Timeout in seconds when acquiring a per-bucket lock. */
    private const LOCK_TIMEOUT = 5;

    /**
     * Check and consume one request slot for the given user and action.
     *
     * @param int $userid User ID.
     * @param string $action Action bucket (e.g. "stt").
     * @param int $limitperminute Maximum requests allowed per minute (0 = unlimited).
     * @param int|null $now Optional Unix timestamp for testing.
     * @throws moodle_exception When the user has exceeded the configured rate limit.
     */
    public static function consume(int $userid, string $action, int $limitperminute, ?int $now = null): void {
        if ($limitperminute <= 0) {
            return;
        }

        $timestamp = $now ?? time();
        $minute = (int) floor($timestamp / 60);
        $key = $action . '_' . $userid . '_' . $minute;

        $lockfactory = lock_config::get_lock_factory('local_voicehub_ratelimit');
        $lock = $lockfactory->get_lock($key, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('error:rate_limit_exceeded', 'local_voicehub');
        }

        try {
            $cache = cache::make('local_voicehub', 'ratelimit');
            $count = (int) $cache->get($key);

            if ($count >= $limitperminute) {
                throw new moodle_exception('error:rate_limit_exceeded', 'local_voicehub');
            }

            $cache->set($key, $count + 1);
        } finally {
            $lock->release();
        }
    }
}
