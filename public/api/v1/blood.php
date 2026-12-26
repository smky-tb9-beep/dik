<?php
// Requests for blood. GET ?id= one live request, otherwise all live ones, soonest needed first.
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $r = blood_get((int)$_GET['id']);
        if (!$r || !blood_live($r)) api_error(t('This request has ended'), 404);
        api_ok(['request' => api_blood_format($r)]);
    }
    api_ok(['items' => array_map('api_blood_format', blood_active())]);
}
if ($method !== 'POST') api_error('Method not allowed.', 405);

$u = api_require_user();
$uid = (int)$u['id'];
$body = api_json_body();
$id = (int)($body['id'] ?? 0);
try {
    switch ((string)($body['action'] ?? 'create')) {
        case 'create': api_ok(['id' => blood_create($uid, $body), 'status' => 'pending'], 201);
        case 'resend':
            blood_resend($id, $uid, $body);
            api_ok(['id' => $id, 'status' => 'pending']);
        case 'found':
            blood_found($id, $uid);
            api_ok(['id' => $id, 'status' => 'found']);
        case 'extend':
            blood_extend($id, $uid, $body);
            api_ok(['id' => $id]);
        case 'remove':
            post_remove('blood_requests', $id, $u);
            api_ok(['removed' => true]);
        default: api_error('Unknown blood action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
