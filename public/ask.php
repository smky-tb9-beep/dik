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
$a = assistant_answer($q, current_user());
$ai = $a['understood'] ? null : ai_answer($q);
assistant_log($q, $a['intent'], $a['understood'], $ai !== null); // AI answers still count as unanswered, so the admin keeps teaching the lexicon
if ($ai !== null) {
    $a['html'] = '<p dir="auto">' . nl2br(e($ai)) . '</p><p class="muted" dir="auto">' . e(t('AI answer. It can be wrong, so please check before relying on it.')) . '</p>';
}
$reply(200, $a['html']);
