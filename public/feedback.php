<?php
// RL feedback endpoint: POST type=answer (q, intent, source, reward, csrf) or type=click (business_id, csrf).
require __DIR__ . '/../src/app.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$out = function (int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
    $out(400, ['ok' => false]);
}
if (!rate_ok('rl', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 60, 200)) {
    $out(429, ['ok' => false]);
}

$type = (string)($_POST['type'] ?? 'answer');
if ($type === 'click') {
    $ok = rl_record_click((int)($_POST['business_id'] ?? 0));
    $out(200, ['ok' => $ok]);
}

try {
    $res = rl_record_feedback(
        (string)($_POST['q'] ?? ''),
        (string)($_POST['intent'] ?? 'unknown'),
        (string)($_POST['source'] ?? 'local'),
        (int)($_POST['reward'] ?? 0) >= 0 ? 1 : -1
    );
    $out(200, ['ok' => true] + $res);
} catch (InvalidArgumentException $e) {
    $out(422, ['ok' => false]);
}
