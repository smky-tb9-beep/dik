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

/* ---- Lehar inside a module ---- */

/** Whole messages that say nothing about a module, though a word in them looks like it: "time kya hai", "bohat acha". */
const MODULE_NOT = '/^(?:(?:abhi |ab |what |ابھی |اب )?(?:time|waqt|ٹائم|وقت)(?: kya| is it| now| hai| ho| raha| hua| کیا| ہے| ہو| رہا| ہوا)*|(?:bohat |bahut |very |بہت )?(?:acha|achha|good|nice|best|اچھا|بہتر))$/u';

/** The question with the module's own word in front ("bannu road" -> "restaurant bannu road"), or unchanged when it stands alone. */
function module_question(string $q, string $module): string
{
    $words = ['jobs' => 'jobs', 'notices' => 'notices', 'blood' => 'blood donor', 'mandi' => 'mandi rate'];
    $word = $words[$module] ?? (category_exists($module) ? assistant_lexicon()['categories'][$module][0] ?? null : null);
    $norm = assistant_normalize($q);
    if ($word === null || $norm === '' || count(explode(' ', $norm)) > 6) return $q;
    if (preg_match(MODULE_NOT, $norm)) return $q;
    $p = assistant_parse($q);
    if (!in_array($p['intent'], ['unknown', 'listings'], true) || $p['category'] !== null || $p['specialty'] !== null) return $q;
    if (town_questions($q) || urgent_kind($q) !== null || ai_small_talk($q) !== null || ai_scope_refusal($q) !== null || faq_answer($q) !== null || shop_named($norm, false) !== null) return $q;

    $new = "$word $q";
    $p = assistant_parse($new);
    if (isset($words[$module]) ? $p['intent'] !== ($module === 'blood' ? 'donors' : $module) : $p['category'] !== $module) return $q;
    // only when the module can really answer it; "what is python" is still a general question
    if ($module === 'mandi') { // an item only when nothing else was said: item names are matched loosely, and "bacha beemar hai" would be mutton
        if ($p['item'] !== null) return in_array($p['terms'], ['', 'rate'], true) && !preg_match('/(?<!\p{L})(?:multan|ملتان)(?!\p{L})/u', $norm) ? $new : $q;
        return followup_aspect($q) !== null ? $new : $q;
    }
    if (followup_aspect($q) !== null || assistant_detect_area($q) !== null) return $new;
    if ($p['terms'] === '') return !isset($words[$module]) && assistant_detail_filters($norm, $module) ? $new : $q;
    if ($module === 'jobs') return jobs_for_question($new, $p['terms'])[1] ? $new : $q;
    if ($module === 'notices') return notices_search(['q' => $p['terms']], 1, 1)['total'] ? $new : $q;
    if (isset($words[$module])) return $q;
    return assistant_detail_filters($norm, $module) || listing_search($p['terms'], $module, 1, 1)['total'] ? $new : $q;
}

/** Earlier questions as the module understood them, so "phone number" is about the same places. */
function module_history(array $history, string $module): array
{
    if ($module === '') return $history;
    return array_map(function ($h) use ($module) {
        if (is_array($h) && ($h['role'] ?? '') === 'user' && is_string($h['content'] ?? null)) $h['content'] = module_question($h['content'], $module);
        return $h;
    }, $history);
}

/** The app's list for a listings answer. $rest: the words left when the details in $filters are taken out of $terms. */
function module_see(?string $category, ?string $specialty, string $terms, string $rest, array $filters, bool $open): ?array
{
    if ($specialty !== null) return ['module' => 'doctor', 'q' => $terms, 'sub' => $specialty, 'filters' => []];
    if ($category === null) return $terms === '' ? null : ['module' => 'all', 'q' => $terms, 'sub' => '', 'filters' => $open ? ['f_open' => '1'] : []];
    $see = ['module' => $category, 'q' => $filters ? $rest : $terms, 'sub' => '', 'filters' => $open ? ['f_open' => '1'] : []];
    foreach ($filters as [$field, $v]) {
        if ($see['sub'] === '' && $field === (SUBMENU_FIELD[$category] ?? null)) $see['sub'] = $v;
        else $see['filters']["f_$field-$v"] = '1';
    }
    return $see;
}

/** The same list with its real total, or null when the answer already shows everything. */
function see_all(?array $see, int $shown): ?array
{
    if ($see === null || $shown === 0) return null;
    if ($see['module'] === 'jobs') $total = jobs_search($see['filters'] + ['q' => $see['q'], 'tab' => $see['sub']], 1, 1)['total'];
    elseif ($see['module'] === 'notices') $total = notices_search($see['filters'] + ['q' => $see['q'], 'type' => $see['sub']], 1, 1)['total'];
    else $total = listing_search($see['q'], $see['module'] === 'all' ? null : $see['module'], 1, 1, null, null, [null, null], true,
        array_merge(details_filters_from($see['module'] === 'all' ? null : $see['module'], $see['filters']), submenu_filter($see['module'], $see['sub'])))['total'];
    return $total > $shown ? $see + ['total' => $total] : null;
}
