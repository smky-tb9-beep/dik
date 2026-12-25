<?php
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('POST');

$user = api_current_user();
api_rate_limit('device', $user, 20, 60);
$body = api_json_body();

try {
    $saved = api_device_register($user ? (int)$user['id'] : null, $body);
    api_ok($saved);
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422);
}
