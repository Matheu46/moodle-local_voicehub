# VoiceHub (`local_voicehub`)

Provider-agnostic Speech-to-Text (STT) — and future Text-to-Speech (TTS) — service hub for Moodle 5.0+.

## Features (v0.1.0)
- **OpenAI-compatible STT driver (`/v1/audio/transcriptions`)**: works with OpenAI Whisper, Groq, `faster-whisper-server`, `whisper.cpp` server, Speaches, LocalAI, and other compatible servers.
- **Server-side proxy**: API keys and internal endpoints are never exposed to the browser.
- **Reusable PHP facade**: `\local_voicehub\manager::is_stt_available()` and `\local_voicehub\manager::transcribe()`.
- **Reusable AJAX web services**: `local_voicehub_transcribe` and `local_voicehub_get_status`.
- **Reusable AMD recorder module**: `local_voicehub/recorder` (`MediaRecorder` + base64 + VoiceHub upload).
- **Security & privacy**: capability checks (`local/voicehub:transcribe`, `local/voicehub:manage`), per-user MUC rate limiting, MIME/size validation, no audio persisted in Moodledata, Moodle Privacy API metadata, and connection test page (`test_connection.php`).

## Integration example (optional dependency in another plugin)

```php
$usevoicehub = class_exists(\local_voicehub\manager::class)
    && \local_voicehub\manager::is_stt_available($context);
```
