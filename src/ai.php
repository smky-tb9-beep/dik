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
    // The model sometimes slips Hindi letters into Urdu; never valid here, so treat it as no answer
    return ($text === '' || preg_match('/\p{Devanagari}/u', $text)) ? null : mb_substr($text, 0, 1200);
}

/**
 * Saved answer if the same question was asked in the last AI_CACHE_DAYS, else asks Cloudflare while today's
 * AI_DAILY_CAP lasts. $request is for tests; by default the live API, which needs AI_TOKEN. Saved (and pinned)
 * answers are served even when AI is off: they cost nothing.
 */
function ai_answer(string $q, ?callable $request = null): ?string
{
    if ($request === null && AI_TOKEN !== '' && AI_ACCOUNT !== '') $request = 'ai_request';
    $q = ai_scrub($q);
    $hash = hash('sha256', assistant_normalize($q));
    $db = db();
    $db->exec('DELETE FROM ai_answers WHERE pinned = 0 AND created_at < NOW() - INTERVAL ' . AI_CACHE_DAYS . ' DAY');
    $saved = $db->prepare('SELECT answer FROM ai_answers WHERE q_hash = ?');
    $saved->execute([$hash]);
    if (($answer = $saved->fetchColumn()) !== false) {
        ai_count('reused');
        return $answer;
    }
    if ($request === null) return null;
    $system = 'You help visitors of a city directory website for Dera Ismail Khan, Pakistan. '
        . 'Answer in the same language and script as the question (English, Urdu or Roman Urdu), in at most 4 short sentences. '
        . 'Never invent business names, phone numbers, addresses, prices, prayer times or people. '
        . 'If the question needs that kind of data or you are not sure, say so and suggest using the site search.';
    for ($try = 0; $try < 2; $try++) { // one retry: a bad answer (e.g. Hindi letters) is usually fine the second time
        if (!ai_count('calls')) return null; // today's cap reached
        $json = $request($system, $q);
        if ($json === null) return null; // HTTP failure: do not retry, the visitor is waiting
        if (($text = ai_parse($json)) !== null) {
            $db->prepare('REPLACE INTO ai_answers (q_hash, question, answer) VALUES (?, ?, ?)')->execute([$hash, mb_substr($q, 0, 300), $text]);
            return $text;
        }
    }
    return null;
}

/** Adds one to today's (UTC) 'calls' or 'reused'. For 'calls', false once AI_DAILY_CAP is reached (atomic). */
function ai_count(string $col): bool
{
    $db = db();
    $day = gmdate('Y-m-d');
    $db->prepare('INSERT IGNORE INTO ai_usage (day) VALUES (?)')->execute([$day]);
    $col = $col === 'calls' ? 'calls' : 'reused';
    $cap = $col === 'calls' ? ' AND calls < ' . AI_DAILY_CAP : '';
    $up = $db->prepare("UPDATE ai_usage SET $col = $col + 1 WHERE day = ?$cap");
    $up->execute([$day]);
    return $up->rowCount() === 1;
}

/** Today's (UTC) usage for the admin page. */
function ai_usage_today(): array
{
    $s = db()->prepare('SELECT calls, reused FROM ai_usage WHERE day = ?');
    $s->execute([gmdate('Y-m-d')]);
    $r = $s->fetch() ?: ['calls' => 0, 'reused' => 0];
    return ['calls' => (int)$r['calls'], 'reused' => (int)$r['reused']];
}

/** Raw Workers AI JSON, or null on an HTTP or network failure. */
function ai_request(string $system, string $q): ?array
{
    $ch = curl_init('https://api.cloudflare.com/client/v4/accounts/' . rawurlencode(AI_ACCOUNT) . '/ai/run/' . AI_MODEL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . AI_TOKEN, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['max_tokens' => 250, 'temperature' => 0.2, 'messages' => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $q],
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
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

/** Saved answers for the admin: pinned first, then newest. */
function ai_saved(int $limit = 100): array
{
    return db()->query('SELECT q_hash, question, answer, created_at, pinned FROM ai_answers
        ORDER BY pinned DESC, created_at DESC LIMIT ' . max(1, $limit))->fetchAll();
}

/** Admin correction of a saved answer. It is pinned: kept forever and served for 0 neurons. */
function ai_saved_update(string $hash, string $answer): void
{
    $answer = trim($answer);
    if ($answer === '' || mb_strlen($answer) > 1200 || preg_match('/\p{Devanagari}/u', $answer)) {
        throw new InvalidArgumentException(t('Please enter a valid answer.'));
    }
    $q = db()->prepare('UPDATE ai_answers SET answer = ?, pinned = 1, created_at = NOW() WHERE q_hash = ?');
    $q->execute([$answer, $hash]);
    $exists = db()->prepare('SELECT 1 FROM ai_answers WHERE q_hash = ?');
    $exists->execute([$hash]);
    if (!$exists->fetch()) throw new InvalidArgumentException(t('Not found.'));
}

function ai_saved_delete(string $hash): void
{
    db()->prepare('DELETE FROM ai_answers WHERE q_hash = ?')->execute([$hash]);
}

/** The last $days UTC days, newest first, with zeros for days without use. */
function ai_usage_days(int $days = 7): array
{
    $q = db()->prepare('SELECT day, calls, reused FROM ai_usage WHERE day >= ?');
    $q->execute([gmdate('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]);
    $found = [];
    foreach ($q->fetchAll() as $r) $found[$r['day']] = ['calls' => (int)$r['calls'], 'reused' => (int)$r['reused']];
    $out = [];
    for ($i = 0; $i < $days; $i++) {
        $day = gmdate('Y-m-d', strtotime("-$i days"));
        $out[] = ['day' => $day] + ($found[$day] ?? ['calls' => 0, 'reused' => 0]);
    }
    return $out;
}
