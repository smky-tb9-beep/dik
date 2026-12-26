<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// GET ?id= one live job; otherwise the list with the website's filters (q, type, area, time, tab, page)
if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $j = job_get((int)$_GET['id']);
        if (!$j || !job_live($j)) api_error(t('This job is closed'), 404);
        api_ok(['job' => api_job_format($j)]);
    }
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 50)));
    $r = jobs_search($_GET, max(1, (int)($_GET['page'] ?? 1)), $limit);
    api_ok(['items' => array_map('api_job_format', $r['items']), 'total' => $r['total'], 'counts' => $r['counts'], 'areas' => job_areas()]);
}

if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) api_error('Method not allowed.', 405);

$u = api_require_user();
$uid = (int)$u['id'];
$body = api_json_body();
$id = (int)($body['id'] ?? $_GET['id'] ?? 0);
$photos = $_FILES['photos'] ?? [];
// PUT (fix and send again) and DELETE are how app 1.2 asks; pictures can only come with POST
$action = ['PUT' => 'resend', 'DELETE' => 'remove'][$method] ?? (string)($body['action'] ?? 'create');
try {
    switch ($action) {
        case 'create':
            $copy = (int)($body['copy_of'] ?? 0) ?: null;
            if ($copy && (!($old = job_get($copy)) || !job_closed($old))) api_error(t('Not found.'), 422);
            api_ok(['id' => job_create($uid, $body, $photos, $copy), 'status' => 'pending'], 201);
        case 'resend':
            job_resend($id, $uid, $body, $photos);
            api_ok(['id' => $id, 'status' => 'pending']);
        case 'fill':
            job_fill($id, $uid);
            api_ok(['id' => $id, 'status' => 'filled']);
        case 'extend':
            job_extend($id, $uid, (string)($body['expires_at'] ?? ''));
            api_ok(['id' => $id, 'expires_at' => $body['expires_at']]);
        case 'remove':
            job_remove($id, $u);
            api_ok(['removed' => true]);
        default:
            api_error('Unknown jobs action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
