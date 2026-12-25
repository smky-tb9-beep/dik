<?php
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('GET');

$latest = mandi_latest();
if (!$latest) {
    api_ok(['date' => null, 'items' => []]);
}

$items = array_map(function (array $r): array {
    return [
        'id' => (int)$r['id'],
        'name_en' => $r['name_en'],
        'name_ur' => $r['name_ur'],
        'unit_en' => $r['unit_en'],
        'unit_ur' => $r['unit_ur'],
        'price_min' => $r['price_min'] !== null ? (float)$r['price_min'] : null,
        'price_max' => $r['price_max'] !== null ? (float)$r['price_max'] : null,
        'range' => mandi_range($r['price_min'], $r['price_max']),
    ];
}, $latest['rows']);

api_ok(['date' => $latest['date'], 'items' => $items]);
