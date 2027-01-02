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

namespace local_voicehub\provider;

use local_voicehub\contracts\stt_provider;
use local_voicehub\dto\transcription_request;
use local_voicehub\dto\transcription_result;
use local_voicehub\local\audio_validator;
use local_voicehub\local\http_client;
use moodle_exception;

/**
 * OpenAI-compatible Speech-to-Text provider (/v1/audio/transcriptions).
 *
 * Works with OpenAI Whisper, Groq, faster-whisper-server, whisper.cpp server,
 * Speaches, LocalAI, and any server implementing the OpenAI audio transcriptions API.
 *
 * @package     local_voicehub
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class openai_compatible_stt implements stt_provider {
    /** @var string Provider short identifier. */
    public const NAME = 'openai_compatible';

    /** @var http_client HTTP client wrapper. */
    private http_client $client;

    /** @var string Configured endpoint URL. */
    private string $endpoint;

    /** @var string Optional API key for Bearer auth. */
    private string $apikey;

    /** @var string Model name sent in the multipart form. */
    private string $model;

    /** @var string Default language override (empty = use request/user language). */
    private string $defaultlanguage;

    /** @var int Request timeout in seconds. */
    private int $timeout;

    /**
     * Constructor.
     *
     * @param http_client|null $client Optional HTTP client for dependency injection/testing.
     * @param array|null $config Optional explicit config overrides for testing.
     */
    public function __construct(?http_client $client = null, ?array $config = null) {
        $this->client = $client ?? new http_client();

        if ($config === null) {
            $this->endpoint = trim((string) get_config('local_voicehub', 'stt_endpoint'));
            $this->apikey = trim((string) get_config('local_voicehub', 'stt_apikey'));
            $this->model = trim((string) get_config('local_voicehub', 'stt_model'));
            $this->defaultlanguage = trim((string) get_config('local_voicehub', 'stt_language'));
            $this->timeout = (int) get_config('local_voicehub', 'stt_timeout');
        } else {
            $this->endpoint = trim((string) ($config['endpoint'] ?? ''));
            $this->apikey = trim((string) ($config['apikey'] ?? ''));
            $this->model = trim((string) ($config['model'] ?? ''));
            $this->defaultlanguage = trim((string) ($config['language'] ?? ''));
            $this->timeout = (int) ($config['timeout'] ?? 30);
        }

        if ($this->model === '') {
            $this->model = 'whisper-1';
        }
        if ($this->timeout <= 0) {
            $this->timeout = 30;
        }
    }

    /**
     * Return the unique short identifier for this provider.
     *
     * @return string
     */
    public function get_name(): string {
        return self::NAME;
    }

    /**
     * Check whether the endpoint URL is configured and valid.
     *
     * @return bool
     */
    public function is_configured(): bool {
        if ($this->endpoint === '') {
            return false;
        }
        $scheme = strtolower((string) parse_url($this->endpoint, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        return filter_var($this->endpoint, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Transcribe the given audio request using the configured OpenAI-compatible endpoint.
     *
     * @param transcription_request $request Validated transcription request.
     * @return transcription_result
     * @throws moodle_exception If not configured or the remote request fails.
     */
    public function transcribe(transcription_request $request): transcription_result {
        if (!$this->is_configured()) {
            throw new moodle_exception('error:provider_not_configured', 'local_voicehub');
        }

        $tempdir = make_request_directory();
        $filename = 'audio.' . preg_replace('/[^a-z0-9]/', '', strtolower($request->extension));
        $filepath = $tempdir . '/' . $filename;

        if (file_put_contents($filepath, $request->audiodata) === false) {
            throw new moodle_exception('error:transcription_failed', 'local_voicehub');
        }

        try {
            $language = $this->resolve_language($request->language);

            $fields = [
                'file' => curl_file_create($filepath, $request->mimetype, $filename),
                'model' => $this->model,
                'response_format' => 'json',
            ];

            if ($language !== '') {
                $fields['language'] = $language;
            }
            if (trim($request->prompt) !== '') {
                $fields['prompt'] = trim($request->prompt);
            }

            $headers = [];
            if ($this->apikey !== '') {
                $headers[] = 'Authorization: Bearer ' . $this->apikey;
            }

            $response = $this->client->post_multipart($this->endpoint, $fields, $headers, $this->timeout);

            if ($response['errno'] !== 0 || $response['status'] === 0) {
                $detail = $response['error'] !== '' ? $response['error'] : 'Network error';
                throw new moodle_exception('error:provider_unreachable', 'local_voicehub', '', $detail);
            }

            if ($response['status'] < 200 || $response['status'] >= 300) {
                $detail = self::extract_error_detail($response['body']);
                throw new moodle_exception(
                    'error:provider_http_error',
                    'local_voicehub',
                    '',
                    (string) $response['status'],
                    $detail !== '' ? $detail : null
                );
            }

            $decoded = json_decode($response['body'], true);
            if (!is_array($decoded) || !array_key_exists('text', $decoded) || !is_string($decoded['text'])) {
                $detail = self::extract_error_detail($response['body']);
                throw new moodle_exception(
                    'error:invalid_provider_response',
                    'local_voicehub',
                    '',
                    null,
                    $detail !== '' ? $detail : null
                );
            }

            $detectedlang = is_string($decoded['language'] ?? null) ? $decoded['language'] : $language;

            return new transcription_result(
                text: trim($decoded['text']),
                provider: $this->get_name(),
                language: $detectedlang,
            );
        } finally {
            if (file_exists($filepath)) {
                @unlink($filepath);
            }
        }
    }

    /**
     * Extract a short, sanitised diagnostic message from a provider error response body.
     *
     * Supports common OpenAI-compatible and FastAPI error payload shapes without
     * exposing raw HTML pages or oversized payloads.
     *
     * @param string $body Raw HTTP response body.
     * @return string Concise diagnostic message, or empty string if none could be extracted.
     */
    public static function extract_error_detail(string $body): string {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return '';
        }

        $candidate = '';
        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            if (isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
                $candidate = $decoded['error']['message'];
            } else if (isset($decoded['error']) && is_string($decoded['error'])) {
                $candidate = $decoded['error'];
            } else if (isset($decoded['detail']) && is_string($decoded['detail'])) {
                $candidate = $decoded['detail'];
            } else if (isset($decoded['message']) && is_string($decoded['message'])) {
                $candidate = $decoded['message'];
            }
        } else if (!str_starts_with(ltrim($trimmed), '<')) {
            // Plain text error body (skip HTML error pages).
            $candidate = $trimmed;
        }

        $candidate = trim(preg_replace('/\s+/', ' ', strip_tags($candidate)) ?? '');
        if ($candidate === '') {
            return '';
        }

        if (\core_text::strlen($candidate) > 240) {
            $candidate = \core_text::substr($candidate, 0, 237) . '...';
        }

        return $candidate;
    }

    /**
     * Resolve the effective ISO-639-1 language code for the request.
     *
     * @param string $requestlanguage Language provided by the caller.
     * @return string
     */
    private function resolve_language(string $requestlanguage): string {
        if ($this->defaultlanguage !== '') {
            return audio_validator::normalise_language($this->defaultlanguage);
        }
        if ($requestlanguage !== '') {
            return audio_validator::normalise_language($requestlanguage);
        }
        return audio_validator::normalise_language(current_language());
    }
}
