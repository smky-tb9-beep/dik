<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $items = array_map(function (array $j): array {
        return [
            'id' => (int)$j['id'],
            'title' => $j['title'],
            'employer' => $j['employer'],
            'area' => $j['area'],
            'description' => $j['description'],
            'contact' => $j['contact'],
            'expires_at' => $j['expires_at'],
            'sponsored' => (bool)$j['sponsored'],
            'created_at' => $j['created_at'],
        ];
    }, jobs_active($limit));
    api_ok(['items' => $items]);
}

if ($method === 'POST') {
    $u = api_require_user();
    $body = api_json_body();
    try {
        $id = job_create($u['id'], $body);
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
        job_resend($id, $u['id'], $body);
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
        job_remove($id, $u);
        api_ok(['removed' => true]);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

api_error('Method not allowed.', 405);
