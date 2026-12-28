<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// GET ?id= one live notice; otherwise the list with the website's filters (q, type, area, tab, page); tab=important is the popup
if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $n = notice_get((int)$_GET['id']);
        if (!$n || !notice_live($n)) api_error(t('This notice has ended'), 404);
        api_ok(['notice' => api_notice_format($n)]);
    }
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 30)));
    $r = notices_search($_GET, max(1, (int)($_GET['page'] ?? 1)), $limit);
    api_ok(['items' => array_map('api_notice_format', $r['items']), 'total' => $r['total'], 'counts' => $r['counts'], 'types' => (object)$r['types'], 'areas' => notice_areas()]);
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
            if ($copy && (!($old = notice_get($copy)) || !notice_closed($old))) api_error(t('Not found.'), 422);
            api_ok(['id' => notice_create($uid, $body, $photos, $copy), 'status' => 'pending'], 201);
        case 'resend':
            notice_resend($id, $uid, $body, $photos);
            api_ok(['id' => $id, 'status' => 'pending']);
        case 'solve':
            notice_solve($id, $uid);
            api_ok(['id' => $id, 'status' => 'solved']);
        case 'extend':
            notice_extend($id, $uid, $body);
            api_ok(['id' => $id]);
        case 'remove':
            notice_remove($id, $u);
            api_ok(['removed' => true]);
        default:
            api_error('Unknown notices action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
