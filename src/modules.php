<?php
// The app's module screens: each business type can have a submenu made from one of its details.

const SUBMENU_FIELD = ['restaurant' => 'food', 'doctor' => 'specialty', 'school' => 'for', 'college' => 'for'];

/** Words that place a business by its name, besides DETAIL_WORDS. Kept apart from those, which also read Lehar's questions. */
const SUBMENU_WORDS = [
    'food-pakistani' => ['pulao', 'pulav', 'karahi', 'sobat', 'biryani', 'shinwari', 'namak mandi', 'پلاؤ', 'کڑاہی', 'ثوبت', 'بریانی', 'شنواری'],
    'food-bbq' => ['grill', 'kabab', 'کباب'],
    'food-fast' => ['fast food', 'broaster', 'broast', 'fried chicken', 'فاسٹ فوڈ', 'پیزا'],
    'food-bakery' => ['bakers', 'baker', 'halwa', 'حلوہ'],
    'food-tea' => ['cafe', 'cafeteria', 'کیفے'],
];

/** item => ids of the published businesses under it. What was entered wins; the name and description only fill a gap. */
function submenu_ids(string $category): array
{
    if (!$field = SUBMENU_FIELD[$category] ?? null) return [];
    $keys = array_diff(array_map('strval', array_keys(details_fields($category)[$field]['options'])), ['both']);
    $q = db()->prepare("SELECT value, business_id FROM business_details d JOIN businesses b ON b.id = d.business_id WHERE b.status = 'approved' AND b.category = ? AND d.field = ?");
    $q->execute([$category, $field]);
    $entered = [];
    foreach ($q as $r) $entered[(int)$r['business_id']][] = $r['value'];
    $words = [];
    foreach ($keys as $k) {
        $words[$k] = $field === 'specialty' ? array_merge(SPECIALTIES[$k][2] ?? [], SPECIALTIES[$k][3] ?? [])
            : array_merge(DETAIL_WORDS["$field-$k"] ?? [], SUBMENU_WORDS["$field-$k"] ?? []);
    }
    $out = array_fill_keys($keys, []);
    $q = db()->prepare("SELECT id, name, description FROM businesses WHERE status = 'approved' AND category = ?");
    $q->execute([$category]);
    foreach ($q as $b) {
        $has = $entered[(int)$b['id']] ?? null;
        $about = $has === null ? assistant_normalize($b['name'] . ' ' . $b['description']) : '';
        foreach ($keys as $k) {
            $in = $has === null ? assistant_find($about, $words[$k]) !== null
                : in_array($k, $has, true) || ($field === 'for' && in_array('both', $has, true));
            if ($in) $out[$k][] = (int)$b['id'];
        }
    }
    return $out;
}

/** The submenu to show: only items that have a business. */
function submenu_for(?string $category): array
{
    $out = [];
    foreach (submenu_ids((string)$category) as $k => $ids) {
        if ($ids) $out[] = ['value' => (string)$k, 'label' => details_fields($category)[SUBMENU_FIELD[$category]]['options'][$k], 'count' => count($ids)];
    }
    return $out;
}

/** The chosen item as a filter for listing_search(); nothing when this category has no such item. */
function submenu_filter(?string $category, string $sub): array
{
    $field = SUBMENU_FIELD[$category] ?? null;
    if ($field === null || $sub === '' || $sub === 'both' || !isset(details_fields($category)[$field]['options'][$sub])) return [];
    return [['submenu', $sub, $category]];
}
