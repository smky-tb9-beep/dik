<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    if (isset($_GET['id']) && is_numeric($_GET['id'])) {
        $b = listing_get((int)$_GET['id']);
        if (!$b) api_error('Not found.', 404);
        api_ok(api_listing_format($b));
    }

    $q = isset($_GET['q']) ? (string)$_GET['q'] : null;
    $cat = isset($_GET['category']) && $_GET['category'] !== '' ? (string)$_GET['category'] : null;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
    $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
    $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;

    [$lat, $lng, $farKm] = visitor_location($lat, $lng);
    $res = listing_search($q, $cat, $page, $perPage, $lat, $lng, [null, null], true);
    api_ok([
        'items' => array_map('api_listing_format', $res['items']),
        'total' => $res['total'],
        'page' => $page,
        'per_page' => $perPage,
        'far_km' => $farKm,
    ]);
}

api_require_method('POST');
$body = api_json_body();
$action = strtolower(trim((string)($body['action'] ?? $_GET['action'] ?? 'create')));

try {
    switch ($action) {
        case 'click':
            api_rate_limit('rl', api_current_user(), 60, 200);
            $id = (int)($body['business_id'] ?? $body['id'] ?? 0);
            api_ok(['recorded' => rl_record_click($id)]);
            break;

        case 'suggest':
            api_rate_limit('suggest', api_current_user(), 5, 20);
            $id = (int)($body['business_id'] ?? $body['id'] ?? 0);
            $sid = suggestion_create($id, $body);
            api_ok(['id' => $sid], 201);
            break;

        case 'claim':
            $u = api_require_user();
            $id = (int)($body['business_id'] ?? $body['id'] ?? 0);
            $cid = claim_create($id, $u['id'], (string)($body['note'] ?? ''));
            api_ok(['id' => $cid], 201);
            break;

        case 'create':
            $u = api_require_user();
            if (empty($_FILES['proof'])) api_error('Proof photo is required.', 422);
            $id = listing_submit($_POST, $_FILES['proof'], $u['id']);
            api_ok(['id' => $id, 'status' => 'pending'], 201);
            break;

        case 'resend':
            $u = api_require_user();
            $id = (int)($body['id'] ?? 0);
            listing_resend($id, $u['id'], $body, $_FILES['proof'] ?? []);
            api_ok(['id' => $id, 'status' => 'pending']);
            break;

        case 'update':
            $u = api_require_user();
            $id = (int)($body['id'] ?? 0);
            listing_owner_update($id, $u['id'], $body);
            api_ok(['updated' => true]);
            break;

        default:
            api_error('Unknown listings action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422);
}
