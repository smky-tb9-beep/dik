<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    $items = array_map(function (array $n): array {
        return [
            'id' => (int)$n['id'],
            'title' => $n['title'],
            'body' => $n['body'],
            'poster' => $n['poster'] ?? null,
            'expires_at' => $n['expires_at'],
            'sponsored' => (bool)$n['sponsored'],
            'created_at' => $n['created_at'],
        ];
    }, notices_active($limit));
    api_ok(['items' => $items]);
}

if ($method === 'POST') {
    $u = api_require_user();
    $body = api_json_body();
    try {
        $id = notice_create(
            $u['id'],
            (string)($body['title'] ?? ''),
            (string)($body['body'] ?? ''),
            (string)($body['expires_at'] ?? '')
        );
        api_ok(['id' => $id, 'status' => 'pending'], 201);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

if ($method === 'PUT') { // fix and send again
    $u = api_require_user();
    $body = api_json_body();
    $id = (int)($body['id'] ?? 0);
    try {
        notice_resend($id, $u['id'], (string)($body['title'] ?? ''), (string)($body['body'] ?? ''), (string)($body['expires_at'] ?? ''));
        api_ok(['id' => $id, 'status' => 'pending']);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

if ($method === 'DELETE') {
    $u = api_require_user();
    $body = api_json_body();
    $id = (int)($body['id'] ?? $_GET['id'] ?? 0);
    try {
        notice_remove($id, $u);
        api_ok(['removed' => true]);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

api_error('Method not allowed.', 405);
