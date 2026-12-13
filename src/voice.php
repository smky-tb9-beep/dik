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

/**
 * Clip -> text. Null when AI is off, today's cap is reached, or nothing usable came back.
 * One clip is one request toward AI_DAILY_CAP. $request(array $body): ?array is for tests.
 */
function voice_transcribe(string $audio, ?callable $request = null): ?string
{
    if ($request === null) {
        if (AI_TOKEN === '' || AI_ACCOUNT === '') return null;
        $request = 'voice_request';
    }
    if (!ai_count('calls')) return null;
    return voice_parse($request(['audio' => base64_encode($audio), 'language' => 'ur', 'initial_prompt' => VOICE_PROMPT]));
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
