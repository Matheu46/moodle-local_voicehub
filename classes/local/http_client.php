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

/**
 * Thin testable wrapper around Moodle's curl client for HTTP requests.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class http_client {
    /**
     * Send a multipart/form-data POST request.
     *
     * @param string $url Target URL.
     * @param array $fields Associative array of form fields (including CURLFile).
     * @param array $headers List of HTTP header strings.
     * @param int $timeout Request timeout in seconds.
     * @return array{body: string, status: int, error: string, errno: int}
     */
    public function post_multipart(string $url, array $fields, array $headers = [], int $timeout = 30): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        if (!empty($headers)) {
            $curl->setHeader($headers);
        }

        $options = [
            'CURLOPT_TIMEOUT' => max(1, $timeout),
            'CURLOPT_CONNECTTIMEOUT' => min(10, max(1, $timeout)),
            'CURLOPT_RETURNTRANSFER' => true,
        ];

        $body = $curl->post($url, $fields, $options);
        $info = $curl->get_info();
        $errno = (int) $curl->get_errno();
        $error = (string) $curl->error;

        return [
            'body' => is_string($body) ? $body : '',
            'status' => isset($info['http_code']) ? (int) $info['http_code'] : 0,
            'error' => $error,
            'errno' => $errno,
        ];
    }
}
