<?php
// Voice questions: a recorded clip -> text, via Cloudflare Whisper. The audio is never stored.

// Urdu-only word hint. Tested 2026-12-13: with language "ur" and this prompt, Urdu and mixed speech come back in
// Urdu script; Latin words in the prompt brought Hindi script back.
const VOICE_PROMPT = 'ڈی آئی خان: فارمیسی، ڈاکٹر، ہسپتال، ٹماٹر کی قیمت، منڈی ریٹ، او پازیٹو خون، نماز کا وقت، صدر۔';

/** Pure: Whisper JSON -> question text (max 300), or null when empty or in Hindi script. */
function voice_parse(?array $json): ?string
{
    $text = $json['result']['text'] ?? null;
    if (!is_string($text)) return null;
    $text = trim($text);
    if ($text === '' || preg_match('/\p{Devanagari}/u', $text)) return null;
    return mb_substr($text, 0, 300);
}

/** Pure: true when Whisper itself heard English. Forcing Urdu on English speech gives nonsense Urdu. */
function voice_is_english(array $json): bool
{
    $info = $json['result']['transcription_info'] ?? [];
    return ($info['language'] ?? '') === 'en' && (float)($info['language_probability'] ?? 0) >= 0.6;
}

/**
 * Clip -> text. Null when AI is off, today's cap is reached, or nothing usable came back.
 * An English clip is one request toward AI_DAILY_CAP, any other is two. $request(array $body): ?array is for tests.
 */
function voice_transcribe(string $audio, ?callable $request = null): ?string
{
    if ($request === null) {
        if (AI_TOKEN === '' || AI_ACCOUNT === '') return null;
        $request = 'voice_request';
    }
    $clip = ['audio' => base64_encode($audio)];
    if (!ai_count('calls')) return null;
    $auto = $request($clip);
    if ($auto === null) return null;
    if (voice_is_english($auto)) return voice_parse($auto);
    // Urdu, Saraiki, mixed or unsure: ask again with the Urdu settings, which keep the text in Urdu script
    if (!ai_count('calls')) return null;
    return voice_parse($request($clip + ['language' => 'ur', 'initial_prompt' => VOICE_PROMPT]));
}

/** Raw Whisper JSON, or null on an HTTP or network failure. */
function voice_request(array $body): ?array
{
    $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(AI_ACCOUNT) . '/ai/run/@cf/openai/whisper-large-v3-turbo');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . AI_TOKEN, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !is_string($res)) {
        error_log("voice_request: Workers AI HTTP $code");
        return null;
    }
    $json = json_decode($res, true);
    return is_array($json) ? $json : null;
}

/**
 * Text -> MP3 audio bytes via optional Azure Neural TTS (ur-PK-UzmaNeural for Urdu, en-US-AriaNeural for English).
 * Cached on disk by text hash so repeated replies cost 0. Returns null if TTS_KEY is empty or request fails.
 */
function voice_speak(string $text, ?callable $request = null): ?string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '') return null;
    $text = mb_substr($text, 0, 800);
    $isUr = (bool)preg_match('/\p{Arabic}/u', $text);
    $lang = $isUr ? 'ur-PK' : 'en-US';
    $voice = $isUr ? 'ur-PK-UzmaNeural' : 'en-US-AriaNeural';

    $cacheFile = CACHE_DIR . '/tts_' . hash('sha256', $voice . '|' . $text) . '.mp3';
    if ($request === null && is_file($cacheFile) && filemtime($cacheFile) > time() - 7 * 86400) {
        $cached = @file_get_contents($cacheFile);
        if (is_string($cached) && $cached !== '') return $cached;
    }
    if ($request === null) {
        if (TTS_KEY === '' || TTS_REGION === '') return null;
        $request = 'voice_tts_request';
    }
    $esc = htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $ssml = "<speak version='1.0' xml:lang='$lang'><voice name='$voice'>$esc</voice></speak>";
    $mp3 = $request($ssml);
    if (!is_string($mp3) || $mp3 === '') return null;
    if (!is_dir(CACHE_DIR)) @mkdir(CACHE_DIR, 0775, true);
    @file_put_contents($cacheFile, $mp3);
    return $mp3;
}

function voice_tts_request(string $ssml): ?string
{
    $url = 'https://' . rawurlencode(TTS_REGION) . '.tts.speech.microsoft.com/cognitiveservices/v1';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Ocp-Apim-Subscription-Key: ' . TTS_KEY,
            'Content-Type: application/ssml+xml',
            'X-Microsoft-OutputFormat: audio-24khz-48kbitrate-mono-mp3',
            'User-Agent: DIS-Directory',
        ],
        CURLOPT_POSTFIELDS => $ssml,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !is_string($res) || $res === '') {
        error_log("voice_tts_request: Azure TTS HTTP $code");
        return null;
    }
    return $res;
}
