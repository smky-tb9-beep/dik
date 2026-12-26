<?php
require __DIR__ . '/../../../src/app.php';
api_init();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// Without lists=, item= or enter= it is app 1.2, which gets one day's shop prices and only fresh ones.
if ($method === 'GET' && isset($_GET['enter'])) {
    $u = api_require_user();
    if (!mandi_can_enter($u)) api_error(t('You cannot enter rates.'), 403);
    $list = $_GET['enter'] === 'whole' ? 'whole' : 'shop';
    $today = date('Y-m-d');
    $range = function (?array $r): ?array { return $r ? ['min' => $r['price_min'] === null ? '' : mandi_money((float)$r['price_min']), 'max' => $r['price_max'] === null ? '' : mandi_money((float)$r['price_max'])] : null; };
    $photo = mandi_photo_of($today);
    api_ok(['date' => $today, 'photo' => $photo ? APP_URL . '/photo.php?f=' . $photo : null, 'items' => array_map(function (array $i) use ($list, $range): array {
        return api_mandi_item($i, $list) + ['saved' => $range($i['saved']), 'last' => $range($i['last'])];
    }, mandi_form($list, $today))]);
}
if ($method === 'GET' && isset($_GET['item'])) {
    $i = mandi_item((int)$_GET['item']);
    if (!$i || $i['hidden']) api_error(t('Not found.'), 404);
    $history = [];
    foreach (array_keys(MANDI_LISTS) as $list) $history[$list] = array_map(function (array $r): array {
        return ['date' => $r['rate_date'], 'range' => mandi_range($r['price_min'], $r['price_max']), 'middle' => mandi_mid($r['price_min'], $r['price_max'])];
    }, mandi_history((int)$i['id'], $list));
    api_ok(['history' => $history]);
}
if ($method === 'GET' && isset($_GET['lists'])) {
    $photo = mandi_photo();
    api_ok(['shop' => api_mandi_list('shop'), 'whole' => api_mandi_list('whole'), 'photo' => $photo ? ['date' => $photo['rate_date'], 'url' => APP_URL . '/photo.php?f=' . $photo['file']] : null]);
}
if ($method === 'GET') {
    $old = mandi_old_app();
    api_ok(['date' => $old['date'] ?? null, 'items' => array_map(function (array $r): array {
        return ['id' => (int)$r['id'], 'name_en' => $r['name_en'], 'name_ur' => $r['name_ur'], 'unit_en' => $r['unit_en'], 'unit_ur' => $r['unit_ur'],
            'price_min' => $r['price_min'] !== null ? (float)$r['price_min'] : null, 'price_max' => $r['price_max'] !== null ? (float)$r['price_max'] : null,
            'range' => mandi_range($r['price_min'], $r['price_max'])];
    }, $old['rows'] ?? [])]);
}
if ($method !== 'POST') api_error('Method not allowed.', 405);

// {date, list, prices: {id: {min, max, was, sure}}}, or a multipart post with photo (or drop_photo) for the day's list
$u = api_require_user();
if (!mandi_can_enter($u)) api_error(t('You cannot enter rates.'), 403);
$body = api_json_body();
$date = (string)($body['date'] ?? '');
try {
    mandi_check_entry($u, $date);
    $photo = $_FILES['photo'] ?? null;
    if ($photo || !empty($body['drop_photo'])) mandi_photo_save($date, $photo, (int)$u['id']);
    $n = mandi_save_day($date, (array)($body['prices'] ?? []), (string)($body['list'] ?? 'shop'), (int)$u['id']);
    api_ok(['saved' => $n]);
} catch (MandiDoubt $e) {
    api_error($e->getMessage(), 422, ['doubt' => $e->items]);
} catch (InvalidArgumentException $e) {
    api_error($e->getMessage(), 422, $e instanceof FieldException ? ['field' => $e->field] : []);
}
