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

    if (isset($_GET['fields'])) api_ok(['fields' => details_form_data((string)$_GET['fields'])]);
    if (isset($_GET['form'])) { // the owner's or helper's form of one business
        $u = api_require_user();
        $s = db()->prepare('SELECT * FROM businesses WHERE id = ?');
        $s->execute([(int)$_GET['form']]);
        $b = $s->fetch();
        if (!$b || ((int)$b['owner_id'] !== $u['id'] && !listing_can_check($u, $b))) api_error('Forbidden.', 403);
        api_ok(['item' => api_listing_format($b), 'version' => details_version((int)$b['id']), 'fields' => details_form_data($b['category'], details_for([$b['id']])[$b['id']] ?? [])]);
    }
    if (isset($_GET['to_check'])) {
        $u = api_require_user();
        if (!listing_is_helper($u)) api_error('Forbidden.', 403);
        $tab = (string)$_GET['to_check'];
        $page = max(1, (int)($_GET['page'] ?? 1));
        $r = listings_to_check($u, $tab, (string)($_GET['category'] ?? ''), (string)($_GET['area'] ?? ''), $page);
        api_ok(['items' => api_listings_format($r['items']), 'total' => $r['total'], 'page' => $page, 'counts' => listings_to_check_counts($u), 'areas' => listing_check_areas($u, $tab)]);
    }

    $q = isset($_GET['q']) ? (string)$_GET['q'] : null;
    $cat = isset($_GET['category']) && $_GET['category'] !== '' ? (string)$_GET['category'] : null;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
    $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
    $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;

    [$lat, $lng, $farKm] = visitor_location($lat, $lng);
    $known = $cat !== null && category_exists($cat) ? $cat : null;
    $res = listing_search($q, $cat, $page, $perPage, $lat, $lng, [null, null], true, array_merge(details_filters_from($known, $_GET), submenu_filter($known, (string)($_GET['sub'] ?? '')), empty($_GET['verified']) ? [] : [['verified', '1']]));
    api_ok([
        'items' => api_listings_format($res['items']),
        'total' => $res['total'],
        'page' => $page,
        'per_page' => $perPage,
        'far_km' => $farKm,
        'filters' => details_filters_data($known),
    ] + ($page === 1 ? ['submenu' => submenu_for($known)] : []));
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

        case 'check':
        case 'later':
            $u = api_require_user();
            if (!listing_is_helper($u)) api_error('Forbidden.', 403);
            $id = (int)($body['id'] ?? 0);
            if ($action === 'later') listing_check_later($id, $u);
            else listing_check_save($id, $u, array_map(function ($v) { return is_scalar($v) ? (string)$v : ''; }, $body));
            api_ok(['updated' => true]);
            break;

        default:
            api_error('Unknown listings action.', 400);
    }
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
