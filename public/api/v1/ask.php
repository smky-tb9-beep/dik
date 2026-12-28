<?php
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('POST');

$body = api_json_body();
$action = strtolower(trim((string)($body['action'] ?? $_GET['action'] ?? 'ask')));

if ($action === 'feedback') {
    api_rate_limit('rl', api_current_user(), 60, 200);
    try {
        $res = rl_record_feedback(
            (string)($body['q'] ?? ''),
            (string)($body['intent'] ?? 'unknown'),
            (string)($body['source'] ?? 'local'),
            (int)($body['reward'] ?? 1)
        );
        api_ok($res);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

$q = (string)($body['q'] ?? '');
if ($err = assistant_question_error($q)) api_error($err, 422);

$user = api_current_user();
api_rate_limit('ask', $user, 30, 100);

$lat = isset($body['lat']) && is_numeric($body['lat']) ? (float)$body['lat'] : null;
$lng = isset($body['lng']) && is_numeric($body['lng']) ? (float)$body['lng'] : null;
$history = is_array($body['history'] ?? null) ? array_slice($body['history'], -12) : [];

api_ok(api_ask_structured($q, $user, $lat, $lng, $history, is_string($body['module'] ?? null) ? $body['module'] : ''));
