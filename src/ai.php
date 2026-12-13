<?php
// Optional AI fallback (Cloudflare Workers AI REST) for questions the built-in assistant cannot answer.
// Off unless AI_TOKEN is set. Only the question is sent, with phones and emails removed.

/** Removes email addresses and phone-like digit runs before the question leaves the server. */
function ai_scrub(string $q): string
{
    $q = preg_replace('/[^\s@]+@[^\s@]+/u', '[email]', $q);
    return trim(preg_replace('/\+?\d[\d\s\-]{6,}\d/u', '[phone]', $q));
}

/** Pure: Workers AI JSON -> answer text, or null. Handles both the classic and chat-completions result shapes. */
function ai_parse(?array $json): ?string
{
    $r = $json['result'] ?? null;
    $text = $r['response'] ?? $r['choices'][0]['message']['content'] ?? null;
    if (!is_string($text)) return null;
    $text = trim(preg_replace('/<think>.*?<\/think>/s', '', $text)); // reasoning models may prefix their thoughts
    return $text === '' ? null : mb_substr($text, 0, 1200);
}

function ai_answer(string $q): ?string
{
    if (AI_TOKEN === '' || AI_ACCOUNT === '') return null;
    $system = 'You help visitors of a city directory website for Dera Ismail Khan, Pakistan. '
        . 'Answer in the same language and script as the question (English, Urdu or Roman Urdu), in at most 4 short sentences. '
        . 'Never invent business names, phone numbers, addresses, prices, prayer times or people. '
        . 'If the question needs that kind of data or you are not sure, say so and suggest using the site search.';
    $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(AI_ACCOUNT) . '/ai/run/' . AI_MODEL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . AI_TOKEN, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['max_tokens' => 400, 'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => ai_scrub($q)],
        ]], JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !is_string($body)) {
        error_log("ai_answer: Workers AI HTTP $code");
        return null;
    }
    return ai_parse(json_decode($body, true));
}
