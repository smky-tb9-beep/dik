# Voice for the Ask AI chat — Design

Date: 2026-12-13 · Status: design approved in chat, awaiting spec review

## Why
Many visitors find speaking easier than typing, especially in Urdu. Voice should feed the existing assistant
(built-in answers first, then saved answers, then AI) and cost little of the 10,000 free neurons a day.

## What the test showed (2026-12-13, Whisper on three real clips)
- Model `@cf/openai/whisper-large-v3-turbo`, ~1.5–2.5 s per 4–5 s clip, ~4 neurons per clip. Phone `.m4a` works.
- Without a language hint, mixed Urdu/English came back in **Hindi script**. With `language: "ur"` plus an
  Urdu-only `initial_prompt` of expected words, Urdu and mixed speech came back in Urdu script and English stayed
  English. A prompt with Latin words brought Hindi script back.
- Spoken English words come back in Urdu letters (بلڈ, پوزیٹیو), which the built-in lexicon partly lacks.

## User flow
1. A **mic button** sits between the question box and Send. It is shown only when the browser has
   `MediaRecorder` and `getUserMedia`, the page is a secure context (HTTPS or localhost), and AI is on (`AI_TOKEN` set).
2. Tap → the browser asks for microphone permission (first time) → recording starts: the button turns into a
   stop button (`aria-pressed="true"`, label "Stop recording"), a seconds counter shows, the orb uses a new
   `listening` state (between idle and thinking speed). Recording stops on a second tap or after **15 seconds**.
3. The clip uploads to `listen.php`; the orb shows `thinking`; the bubble says "Listening…".
4. The returned text appears as the visitor's own message and is sent through the existing `ask()` path, exactly
   as if typed. On failure the bubble says "Sorry, I could not hear that. Please try again or type your question."
5. Permission denied → a one-line message "Microphone is blocked. Allow it in your browser settings, or type."
6. Under the mic, on first use only (localStorage): "Your voice is sent to Cloudflare to turn it into text. It is not saved."

## Read aloud
- Each assistant answer gets a small **speaker button** ("Read aloud" / "Stop reading").
- Uses the browser's `speechSynthesis`. Voice: Urdu (`ur*`) when the answer text contains Arabic script,
  else English (`en*`). If the device has no voice for that language, the button is not shown for that answer.
- Reads the answer's text only (not buttons or "AI answer" notes). Starting one answer stops any other.
- No server work, no neurons.

## Server: `listen.php` and `src/voice.php`
- `POST listen.php` with multipart `audio` (the recording) and `csrf`. Returns JSON `{"text": "..."}` (200) or
  `{"error": "..."}` with 400 (bad request / CSRF), 413 (too large), 429 (limits), 503 (AI off, cap reached,
  Whisper failed), 422 (nothing usable heard).
- Checks in order: POST + CSRF; AI on; `rate_ok('listen', session, ip, 20, 60)` per hour; file present, upload OK,
  size 1 KB–1 MB; today's AI cap via `ai_count('calls')` (one voice request = one call).
- `voice_transcribe(string $audio, ?callable $request = null): ?string` sends base64 audio with
  `language: "ur"` and the Urdu-only `initial_prompt`
  `ڈی آئی خان: فارمیسی، ڈاکٹر، ہسپتال، ٹماٹر کی قیمت، منڈی ریٹ، او پازیٹو خون، نماز کا وقت، صدر۔`
- `voice_parse(?array $json): ?string`: `result.text`, trimmed, max 300 characters; null when empty or when it
  contains Devanagari (no retry: the visitor can just speak again).
- The upload is never stored: PHP's temporary upload file is read once and discarded. Nothing about the audio is
  logged; the resulting question is logged by `ask.php` as usual.

## Lexicon additions (`src/assistant_lexicon.php`)
- donors: `بلڈ`, `بلڈ گروپ`, `ڈونیٹ`
- blood_signs: `پوزیٹیو` (+), `نیگیٹو` is present; add `نیگیٹِو` variants only if a test shows them.
- Each new word gets a parse test with the exact Whisper output from the test clips, e.g.
  `ڈی آئی خان میں او پازیٹیو بلڈ چاہیے` → donors, O+.

## Accessibility and look
- Mic and speaker buttons are 44×44 px, icon plus `aria-label`; recording state is announced through the existing
  `aria-live` log. Keyboard: both are normal buttons.
- Same quiet style as the chat; the only motion is the orb, which already respects reduced motion.

## Testing
- PHPUnit: `voice_parse` (good text, empty, Devanagari, over-long trimmed); `voice_transcribe` with a fake request
  (sends `language: ur` and the prompt; counts toward the cap; returns null at the cap); `listen.php` over HTTP:
  400 without CSRF, 413 for a >1 MB upload, 503 when AI is off is covered by the function test.
- Lexicon: parse tests for the Whisper outputs above.
- Live: upload the three test clips and a Chrome-style `webm/opus` file (made with ffmpeg from a clip) to
  `listen.php`; check text and script.
- Browser: chat panel shows the mic only on localhost with AI on; recording UI states; read-aloud button appears
  only when a matching voice exists. Real microphone capture is checked by the user on a phone.

## Out of scope
Live two-way conversation, server-side text-to-speech (no Urdu voice on Cloudflare), storing audio, voice on
other pages than the chat.

## Before going live
Microphones only work on HTTPS. The live site needs an SSL certificate.
