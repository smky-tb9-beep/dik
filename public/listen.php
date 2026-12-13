<?php
// Voice endpoint: POST audio (+csrf) -> JSON {text} or {error}. The clip is read once and never stored.
require __DIR__ . '/../src/app.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$fail = function (int $code, string $msg): void {
    http_response_code($code);
    echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
};
$notHeard = t('Sorry, I could not hear that. Please try again or type your question.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
    $fail(400, t('Please reload the page and try again.'));
}
if (AI_TOKEN === '') $fail(503, $notHeard);
$f = $_FILES['audio'] ?? null;
// a file over PHP's own upload limit arrives as UPLOAD_ERR_INI_SIZE / FORM_SIZE
if ($f && in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) $fail(413, t('The recording is too long.'));
if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $fail(400, t('Please reload the page and try again.'));
if ($f['size'] > 1024 * 1024) $fail(413, t('The recording is too long.'));
if ($f['size'] < 1024) $fail(422, $notHeard);
if (!rate_ok('listen', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 20, 60)) {
    $fail(429, t('You have asked a lot of questions. Please wait a while and try again.'));
}
$text = voice_transcribe((string)file_get_contents($f['tmp_name']));
if ($text === null) $fail(422, $notHeard);
echo json_encode(['text' => $text], JSON_UNESCAPED_UNICODE);
