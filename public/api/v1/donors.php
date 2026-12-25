<?php
require __DIR__ . '/../../../src/app.php';
api_init();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $group = isset($_GET['blood_group']) && $_GET['blood_group'] !== '' ? (string)$_GET['blood_group'] : null;
    $area = isset($_GET['area']) ? (string)$_GET['area'] : null;
    $rows = donors_search($group, $area);
    $viewer = api_current_user();
    $items = array_map(function (array $r) use ($viewer): array { return api_donor_format($r, $viewer); }, $rows);
    api_ok(['items' => $items, 'blood_groups' => BLOOD_GROUPS]);
}

if ($method === 'POST' || $method === 'PUT') {
    $u = api_require_user();
    $body = api_json_body();
    try {
        donor_save($u['id'], $body);
        api_ok(['donor' => donor_get($u['id'])]);
    } catch (InvalidArgumentException $e) {
        api_error($e->getMessage(), 422);
    }
}

if ($method === 'DELETE') {
    $u = api_require_user();
    donor_delete($u['id']);
    api_ok(['deleted' => true]);
}

api_error('Method not allowed.', 405);
