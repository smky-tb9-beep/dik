<?php
// Optional AI fallback (Cloudflare Workers AI REST) for questions the built-in assistant cannot answer.
// Off unless AI_TOKEN is set. Sent: the question (phones and emails removed) and matching public listings.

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
    $places = ai_context($q);
    $system = 'You help visitors of a city directory website for Dera Ismail Khan, Pakistan. '
        . 'Answer in the same language and script as the question (English, Urdu or Roman Urdu), in at most 4 short sentences. '
        . 'Never invent business names, phone numbers, addresses, prices, prayer times, Islamic dates or people. '
        . 'If the question needs that kind of data or you are not sure, say so and suggest using the site search. '
        . 'Only answer questions about D.I. Khan, everyday local life there (offices, services, procedures such as CNIC or domicile) or this website. '
        . 'For anything else (other cities or countries, world facts, news, sports, coding, homework, chat) reply with one sentence, in the language and script of the question, that you can only help with D.I. Khan.';
    if ($places) {
        $system .= "\nPlaces from our directory that may match (name | category | area | address | phone). "
            . 'Mention only those that fit the question, with their details copied exactly; ignore the rest:';
        foreach ($places as $b) {
            $system .= "\n- " . implode(' | ', [$b['name'], category_label($b['category']), $b['area'] ?: '-', $b['address'] ?: '-', $b['phone'] ?: '-']);
        }
    }
    for ($try = 0; $try < 2; $try++) { // one retry: a bad answer (e.g. Hindi letters) is usually fine the second time
        if (!ai_count('calls')) return null; // today's cap reached
        $json = $request($system, $q);
        if ($json === null) return null; // HTTP failure: do not retry, the visitor is waiting
        if (($text = ai_parse($json)) !== null && ai_phones_ok($text, $places)) {
            $db->prepare('REPLACE INTO ai_answers (q_hash, question, answer) VALUES (?, ?, ?)')->execute([$hash, mb_substr($q, 0, 300), $text]);
            return $text;
        }
    }
    return null;
}

/**
 * Retrieval for the model: up to 5 approved listings sharing the most whole words (3+ letters, not stop words)
 * with the question, in name, area, address or category.
 * shortcut: LIKE prefilter + word scoring in PHP; move to FULLTEXT or embeddings if the logs show misses or it gets slow.
 */
function ai_context(string $q): array
{
    $stop = assistant_lexicon()['stop'];
    $words = array_values(array_unique(array_filter(explode(' ', assistant_normalize($q)), function ($w) use ($stop) {
        return mb_strlen($w) >= 3 && !in_array($w, $stop, true);
    })));
    if (!$words) return [];
    $or = [];
    $args = [];
    foreach (array_slice($words, 0, 8) as $w) {
        $or[] = '(name LIKE ? OR area LIKE ? OR address LIKE ? OR category LIKE ?)';
        array_push($args, ...array_fill(0, 4, '%' . addcslashes($w, '\\%_') . '%'));
    }
    $rows = db()->prepare("SELECT id, name, category, area, address, phone FROM businesses WHERE status = 'approved' AND ("
        . implode(' OR ', $or) . ') LIMIT 200');
    $rows->execute($args);
    $scored = [];
    foreach ($rows->fetchAll() as $b) {
        $text = assistant_normalize(implode(' ', [$b['name'], $b['area'], $b['address'], $b['category'], category_label($b['category'])]));
        $score = count(array_filter($words, function ($w) use ($text) { return assistant_has($text, $w); }));
        if ($score > 0) $scored[] = [$score, $b];
    }
    usort($scored, function ($a, $b) { return $b[0] <=> $a[0]; });
    return array_column(array_slice($scored, 0, 5), 1);
}

/** Every phone-like number in $text must be one of the given listings' phones (compared by last 10 digits). */
function ai_phones_ok(string $text, array $places): bool
{
    $known = array_map(function ($b) { return substr(preg_replace('/\D/', '', (string)$b['phone']), -10); }, $places);
    preg_match_all('/\+?\d[\d\s\-]{6,}\d/u', $text, $m);
    foreach ($m[0] as $n) {
        if (!in_array(substr(preg_replace('/\D/', '', $n), -10), $known, true)) return false;
    }
    return true;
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
/** Saved answers with n = times asked in the last 30 days (the log keeps 30 days), most asked first. */
function ai_saved(int $limit = 100): array
{
    return db()->query('SELECT a.q_hash, a.question, a.answer, a.created_at, a.pinned,
        (SELECT COUNT(*) FROM assistant_log l WHERE l.question = a.question) AS n
        FROM ai_answers a ORDER BY n DESC, a.pinned DESC, a.created_at DESC LIMIT ' . max(1, $limit))->fetchAll();
}

function ai_valid_answer(string $answer): string
{
    $answer = trim($answer);
    if ($answer === '' || mb_strlen($answer) > 1200 || preg_match('/\p{Devanagari}/u', $answer)) {
        throw new InvalidArgumentException(t('Please enter a valid answer.'));
    }
    return $answer;
}

/** Admin's own question and answer: pinned, so it is served for 0 neurons and offered as a hint. */
function ai_saved_add(string $question, string $answer): void
{
    $question = trim($question);
    if ($question === '' || mb_strlen($question) > 300) throw new InvalidArgumentException(t('Please enter a question.'));
    $answer = ai_valid_answer($answer);
    $hash = hash('sha256', assistant_normalize(ai_scrub($question))); // same key ai_answer() looks up
    db()->prepare('REPLACE INTO ai_answers (q_hash, question, answer, pinned) VALUES (?, ?, ?, 1)')->execute([$hash, $question, $answer]);
}

function ai_saved_pin(string $hash): void
{
    db()->prepare('UPDATE ai_answers SET pinned = 1 WHERE q_hash = ?')->execute([$hash]);
}

/**
 * Chat autocomplete: questions the built-in assistant answers (English and Urdu, from the lexicon) plus
 * pinned answers. Picking one costs 0 neurons. Unpinned questions are visitors' own text, so never shown.
 */
function ask_hints(): array
{
    $lex = assistant_lexicon();
    $urdu = function (array $words): string {
        foreach ($words as $w) if (preg_match('/\p{Arabic}/u', $w)) return $w;
        return '';
    };
    $out = [];
    foreach ($lex['categories'] as $words) array_push($out, ucfirst($words[0]), $urdu($words));
    foreach ($lex['items'] as $item => $words) array_push($out, $item . ' price', $urdu($words) . ' کی قیمت');
    foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $g) array_push($out, "$g blood", "$g خون");
    array_push($out, 'Next prayer', 'نماز کا وقت');
    $pinned = db()->query('SELECT question FROM ai_answers WHERE pinned = 1 AND question IS NOT NULL ORDER BY created_at DESC LIMIT 200');
    return array_values(array_unique(array_filter(array_merge($out, $pinned->fetchAll(PDO::FETCH_COLUMN)))));
}

/** Admin correction of a saved answer. It is pinned: kept forever and served for 0 neurons. */
function ai_saved_update(string $hash, string $answer): void
{
    $answer = ai_valid_answer($answer);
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
