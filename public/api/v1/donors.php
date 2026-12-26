<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// GET with page=: names only, one number at a time by action "open". Without page= it is app 1.2, whose list holds the numbers.
if ($method === 'GET') {
    $group = isset($_GET['blood_group']) && $_GET['blood_group'] !== '' ? (string)$_GET['blood_group'] : null;
    $area = isset($_GET['area']) ? (string)$_GET['area'] : null;
    $viewer = api_current_user();
    if (isset($_GET['page'])) {
        $opened = $viewer ? donor_opened((int)$viewer['id']) : [];
        $items = array_map(function (array $r) use ($opened): array { return api_donor_format($r, in_array((int)$r['id'], $opened, true)); }, donors_search($group, $area, (int)$_GET['page']));
    } else $items = api_donors_old(donors_search($group, $area, 1, 200), $viewer);
    api_ok(['items' => $items, 'total' => donors_count($group), 'blood_groups' => BLOOD_GROUPS, 'mine' => $viewer && donor_get((int)$viewer['id'])]);
}

if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) api_error('Method not allowed.', 405);
$u = api_require_user();
$uid = (int)$u['id'];
if ($method === 'DELETE') {
    donor_delete($uid);
    api_ok(['deleted' => true]);
}
$body = api_json_body();
try {
    switch ((string)($body['action'] ?? 'save')) {
        case 'save': donor_save($uid, $body); break;
        case 'confirm': donor_confirm($uid, !empty($body['yes'])); break;
        case 'gave': donor_gave($uid); break;
        case 'open': api_ok(['number' => donor_open((int)($body['id'] ?? 0), $u)]);
        case 'report':
            donor_report((int)($body['id'] ?? 0), $uid, $body);
            api_ok(['reported' => true]);
        case 'report_caller':
            caller_report($uid, $body);
            api_ok(['reported' => true]);
        default: api_error('Unknown donors action.', 400);
    }
    api_ok(['donor' => donor_get($uid)]);
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
