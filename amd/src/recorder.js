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
 * Reusable browser audio recorder backed by MediaRecorder and VoiceHub STT.
 *
 * @module      local_voicehub/recorder
 * @copyright   2026 Matheus Mathias
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {transcribeBlob} from 'local_voicehub/repository';

const PREFERRED_MIMETYPES = [
    'audio/webm;codecs=opus',
    'audio/webm',
    'audio/ogg;codecs=opus',
    'audio/ogg',
    'audio/mp4',
];

const SILENCE_POLL_INTERVAL = 150;

/**
 * Check whether the current browser supports MediaRecorder audio capture in a secure context.
 *
 * @return {boolean}
 */
export const isRecorderSupported = () => {
    if (window.isSecureContext === false) {
        return false;
    }
    return Boolean(
        navigator.mediaDevices &&
        typeof navigator.mediaDevices.getUserMedia === 'function' &&
        typeof window.MediaRecorder === 'function'
    );
};

/**
 * Select the best audio MIME type supported by the browser's MediaRecorder.
 *
 * @return {string}
 */
const selectSupportedMimeType = () => {
    if (typeof window.MediaRecorder !== 'function' || typeof window.MediaRecorder.isTypeSupported !== 'function') {
        return '';
    }
    for (const candidate of PREFERRED_MIMETYPES) {
        if (window.MediaRecorder.isTypeSupported(candidate)) {
            return candidate;
        }
    }
    return '';
};

/**
 * Resolve a localised VoiceHub error string with a safe fallback.
 *
 * @param {string} key Language string key in local_voicehub.
 * @param {string} fallback Fallback message if string loading fails.
 * @return {Promise<string>}
 */
const getErrorMessage = (key, fallback) => {
    return getString(key, 'local_voicehub').catch(() => fallback);
};

/**
 * Create a stateful recorder instance that captures audio and sends it to VoiceHub.
 *
 * @param {Object} [options={}] Configuration callbacks and limits.
 * @param {number} [options.maxDuration=60] Max recording duration in seconds.
 * @param {number} [options.maxBytes=0] Optional client-side max audio size in bytes (0 disables check).
 * @param {string} [options.language=''] Optional language code hint.
 * @param {number} [options.contextid=0] Optional Moodle context ID.
 * @param {string} [options.prompt=''] Optional prompt/context hint for the model.
 * @param {number} [options.silenceTimeout=0] Auto-stop after this many ms of silence (0 disables VAD).
 * @param {number} [options.silenceThreshold=0.015] RMS amplitude threshold (0..1) considered speech.
 * @param {Function} [options.onStart] Called when recording starts.
 * @param {Function} [options.onTranscribing] Called when recording stops and upload starts.
 * @param {Function} [options.onResult] Called with `{text, provider, language}` on success.
 * @param {Function} [options.onNoSpeech] Optional callback when silence timeout expires without speech.
 * @param {Function} [options.onError] Called with an Error or exception object on failure.
 * @param {Function} [options.onEnd] Called when the recording/transcription lifecycle completes.
 * @return {Object} Recorder controller API.
 */
export const createRecorder = ({
    maxDuration = 60,
    maxBytes = 0,
    language = '',
    contextid = 0,
    prompt = '',
    silenceTimeout = 0,
    silenceThreshold = 0.015,
    onStart = null,
    onTranscribing = null,
    onResult = null,
    onNoSpeech = null,
    onError = null,
    onEnd = null,
} = {}) => {
    let mediaStream = null;
    let mediaRecorder = null;
    let chunks = [];
    let durationTimer = null;
    let audioContext = null;
    let audioSource = null;
    let silenceInterval = null;
    let state = 'idle'; // 'idle' | 'recording' | 'transcribing'

    const clearDurationTimer = () => {
        if (durationTimer) {
            window.clearTimeout(durationTimer);
            durationTimer = null;
        }
    };

    const stopSilenceMonitor = () => {
        if (silenceInterval) {
            window.clearInterval(silenceInterval);
            silenceInterval = null;
        }
        if (audioSource) {
            try {
                audioSource.disconnect();
            } catch (e) {
                // Ignore disconnect errors.
            }
            audioSource = null;
        }
        if (audioContext) {
            const ctx = audioContext;
            audioContext = null;
            try {
                if (ctx.state !== 'closed' && typeof ctx.close === 'function') {
                    ctx.close().catch(() => {
                        // Ignore AudioContext close errors.
                    });
                }
            } catch (e) {
                // Ignore AudioContext close errors.
            }
        }
    };

    const releaseStream = () => {
        if (mediaStream) {
            mediaStream.getTracks().forEach((track) => {
                try {
                    track.stop();
                } catch (e) {
                    // Ignore track stop errors.
                }
            });
            mediaStream = null;
        }
    };

    const finish = () => {
        clearDurationTimer();
        stopSilenceMonitor();
        releaseStream();
        mediaRecorder = null;
        chunks = [];
        state = 'idle';
        if (typeof onEnd === 'function') {
            onEnd();
        }
    };

    const handleNoSpeechTimeout = async() => {
        if (typeof onNoSpeech === 'function') {
            cancel();
            onNoSpeech();
            return;
        }
        cancel();
        if (typeof onError === 'function') {
            const message = await getErrorMessage(
                'error:no_speech',
                'No speech was detected. Please try again.'
            );
            const err = new Error(message);
            err.code = 'no_speech';
            err.errorcode = 'error:no_speech';
            onError(err);
        }
    };

    const startSilenceMonitor = () => {
        if (!silenceTimeout || silenceTimeout <= 0 || !mediaStream) {
            return;
        }
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!audioContext && typeof AudioContextClass !== 'function') {
            return;
        }

        try {
            if (!audioContext) {
                audioContext = new AudioContextClass();
            }
            if (audioContext.state === 'suspended' && typeof audioContext.resume === 'function') {
                audioContext.resume().catch(() => {
                    // Ignore autoplay resume errors; fallback to maxDuration/manual stop.
                });
            }
            audioSource = audioContext.createMediaStreamSource(mediaStream);
            const analyser = audioContext.createAnalyser();
            analyser.fftSize = 1024;
            audioSource.connect(analyser);

            const samples = new Uint8Array(analyser.fftSize);
            let hasSpoken = false;
            let lastSpeechAt = Date.now();

            silenceInterval = window.setInterval(() => {
                if (state !== 'recording') {
                    stopSilenceMonitor();
                    return;
                }

                analyser.getByteTimeDomainData(samples);
                let sumSquares = 0;
                for (let i = 0; i < samples.length; i++) {
                    const normalized = (samples[i] - 128) / 128;
                    sumSquares += normalized * normalized;
                }
                const rms = Math.sqrt(sumSquares / samples.length);

                if (rms >= silenceThreshold) {
                    hasSpoken = true;
                    lastSpeechAt = Date.now();
                } else if (Date.now() - lastSpeechAt >= silenceTimeout) {
                    if (hasSpoken) {
                        stop();
                    } else {
                        handleNoSpeechTimeout();
                    }
                }
            }, SILENCE_POLL_INTERVAL);
        } catch (e) {
            // Gracefully fall back to manual / maxDuration stop if Web Audio API fails.
            stopSilenceMonitor();
        }
    };

    const start = async() => {
        if (!isRecorderSupported()) {
            const err = new Error('Audio recording is not supported in this browser.');
            err.code = 'unsupported';
            if (typeof onError === 'function') {
                onError(err);
            }
            return false;
        }

        if (state !== 'idle') {
            return false;
        }

        // Pre-create AudioContext synchronously during the user gesture so Safari/iOS
        // does not leave it permanently suspended after awaiting getUserMedia().
        if (silenceTimeout > 0) {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (typeof AudioContextClass === 'function') {
                try {
                    audioContext = new AudioContextClass();
                } catch (e) {
                    audioContext = null;
                }
            }
        }

        try {
            mediaStream = await navigator.mediaDevices.getUserMedia({audio: true});
        } catch (err) {
            stopSilenceMonitor();
            if (typeof onError === 'function') {
                onError(err);
            }
            return false;
        }

        const chosenMime = selectSupportedMimeType();
        const recorderOptions = chosenMime ? {mimeType: chosenMime} : {};

        try {
            mediaRecorder = new window.MediaRecorder(mediaStream, recorderOptions);
        } catch (err) {
            stopSilenceMonitor();
            releaseStream();
            if (typeof onError === 'function') {
                onError(err);
            }
            return false;
        }

        chunks = [];
        state = 'recording';

        mediaRecorder.ondataavailable = (event) => {
            if (event.data && event.data.size > 0) {
                chunks.push(event.data);
            }
        };

        mediaRecorder.onstop = async() => {
            clearDurationTimer();
            stopSilenceMonitor();
            releaseStream();

            const effectiveMime = (mediaRecorder && mediaRecorder.mimeType) || chosenMime || 'audio/webm';
            const recordedChunks = chunks;
            chunks = [];
            mediaRecorder = null;

            if (!recordedChunks.length) {
                finish();
                return;
            }

            const blob = new Blob(recordedChunks, {type: effectiveMime});
            if (maxBytes > 0 && blob.size > maxBytes) {
                if (typeof onError === 'function') {
                    const message = await getErrorMessage(
                        'error:audio_too_large',
                        'The recorded audio exceeds the maximum allowed file size.'
                    );
                    const err = new Error(message);
                    err.code = 'audio_too_large';
                    err.errorcode = 'error:audio_too_large';
                    onError(err);
                }
                finish();
                return;
            }

            state = 'transcribing';
            if (typeof onTranscribing === 'function') {
                onTranscribing();
            }

            try {
                const response = await transcribeBlob({
                    blob,
                    mimetype: effectiveMime,
                    language,
                    contextid,
                    prompt,
                });
                if (typeof onResult === 'function') {
                    onResult(response);
                }
            } catch (err) {
                if (typeof onError === 'function') {
                    onError(err);
                }
            } finally {
                finish();
            }
        };

        mediaRecorder.onerror = (event) => {
            const err = (event && event.error) || new Error('MediaRecorder error.');
            if (typeof onError === 'function') {
                onError(err);
            }
            finish();
        };

        mediaRecorder.start();

        if (maxDuration > 0) {
            durationTimer = window.setTimeout(() => {
                stop();
            }, maxDuration * 1000);
        }

        startSilenceMonitor();

        if (typeof onStart === 'function') {
            onStart();
        }

        return true;
    };

    const stop = () => {
        clearDurationTimer();
        stopSilenceMonitor();
        if (mediaRecorder && state === 'recording') {
            try {
                mediaRecorder.stop();
            } catch (e) {
                finish();
            }
        }
    };

    const cancel = () => {
        clearDurationTimer();
        stopSilenceMonitor();
        if (mediaRecorder && state === 'recording') {
            mediaRecorder.onstop = null;
            try {
                mediaRecorder.stop();
            } catch (e) {
                // Ignore.
            }
        }
        finish();
    };

    return {
        isSupported: isRecorderSupported,
        getState: () => state,
        start,
        stop,
        cancel,
    };
};
