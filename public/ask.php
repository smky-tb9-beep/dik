<?php
// Ask DIS endpoint: POST q (+csrf) -> JSON {html}. Read-only answers from our own data.
require __DIR__ . '/../src/app.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$reply = function (int $code, string $html): void {
    http_response_code($code);
    echo json_encode(['html' => $html], JSON_UNESCAPED_UNICODE);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
    $reply(400, '<p>' . e(t('Please reload the page and try again.')) . '</p>');
}
$q = (string)($_POST['q'] ?? '');
if ($err = assistant_question_error($q)) $reply(422, '<p>' . e($err) . '</p>');
if (!assistant_rate_ok(session_id(), $_SERVER['REMOTE_ADDR'] ?? '')) {
    $reply(429, '<p>' . e(t('You have asked a lot of questions. Please wait a while and try again.')) . '</p>');
}
$lat = isset($_POST['lat']) && is_numeric($_POST['lat']) ? (float)$_POST['lat'] : null;
$lng = isset($_POST['lng']) && is_numeric($_POST['lng']) ? (float)$_POST['lng'] : null;
[$lat, $lng, $farKm] = visitor_location($lat, $lng);
$history = is_array($_SESSION['ask_history'] ?? null) ? $_SESSION['ask_history'] : [];
$a = shop_answer($q, $lat, $lng, $history) ?? followup_answer($q, current_user(), $lat, $lng, $history) ?? assistant_answer($q, current_user(), true, $lat, $lng);
$unanswered = $a['unanswered'] ?? [];
$ai = null;
$aiCards = [];
$renderAi = function (string $text) use ($q, $lat, $lng, &$aiCards): string {
    $out = '<p dir="auto">' . nl2br(e($text)) . '</p>';
    $cards = assistant_attach_distances(ai_matched_places($text, ai_last_places()), $q, $lat, $lng);
    if ($cards) {
        $aiCards = array_merge($aiCards, $cards);
        $out .= '<ul class="list">' . implode('', array_map('assistant_card', $cards)) . '</ul>';
    }
    return $out . '<p class="muted" dir="auto">' . e(t('AI answer. It can be wrong, so please check before relying on it.')) . '</p>';
};
if (!$a['understood']) {
    $ai = ai_answer($q, null, $history);
    if ($ai !== null) {
        $a['html'] = $renderAi($ai);
    }
} elseif ($unanswered) {
    $aiQ = count($unanswered) === 1
        ? $unanswered[0]
        : implode("\n", array_map(function ($c, $i) { return ($i + 1) . ') ' . $c; }, $unanswered, array_keys($unanswered)));
    $ai = ai_answer($aiQ, null, $history);
    if ($ai !== null) {
        $a['html'] .= '<hr class="a-sep">' . $renderAi($ai);
    }
}
if (!in_array($a['intent'], ['out_of_scope', 'urgent'], true) && ($note = near_note($q, $lat, $farKm, $a['understood'] && strpos($a['html'], 'data-biz-id') !== false)) !== null) {
    $a['html'] = '<p dir="auto">' . e($note) . '</p>' . $a['html'];
}
if (preg_match_all('/data-biz-id="(\d+)"/', $a['html'], $m)) listing_stat_add($m[1], 'shown');
assistant_log($q, $a['intent'], $a['understood'], $ai !== null); // AI answers still count as unanswered, so the admin keeps teaching the lexicon
// Append contextual one-tap follow-up chips when not already showing fallback example chips
if (!in_array($a['intent'], ['out_of_scope', 'urgent'], true) && strpos($a['html'], 'a-examples') === false) {
    $chips = assistant_followups($ai !== null ? 'ai' : $a['intent'], $a['category'] ?? null, ai_detect_lang($q), $q, $aiCards);
    if ($chips) {
        $a['html'] .= '<div class="a-examples a-followups">' . implode('', array_map(function ($x) {
            return '<button type="button" class="chip">' . e($x) . '</button>';
        }, $chips)) . '</div>';
    }
}
// Keep the last 6 turns so "its number", "its address" still find what they are about; the AI gets only the last 2.
$replyText = $ai ?? trim(preg_replace('/\s+/u', ' ', strip_tags($a['html'])));
$history[] = ['role' => 'user', 'content' => mb_substr(ai_scrub($q), 0, 220)];
$history[] = ['role' => 'assistant', 'content' => mb_substr($replyText, 0, 220)];
$_SESSION['ask_history'] = array_slice($history, -12);
$reply(200, $a['html']);
