<?php
// Database-backed business categories (seeded from defaults, full CRUD for admins).

function categories_defaults(): array
{
    return [
        ['doctor', 'Doctors & Clinics', 'ڈاکٹر اور کلینک', 'stethoscope', 10],
        ['hospital', 'Hospitals', 'ہسپتال', 'hospital', 20],
        ['pharmacy', 'Pharmacies', 'فارمیسی / میڈیکل اسٹور', 'pill', 30],
        ['school', 'Schools', 'اسکول', 'school', 40],
        ['college', 'Colleges & Universities', 'کالج اور یونیورسٹیاں', 'graduation-cap', 50],
        ['bank', 'Banks', 'بینک', 'landmark', 60],
        ['restaurant', 'Restaurants & Cafes', 'ریسٹورنٹ اور کیفے', 'utensils', 70],
        ['grocery', 'Grocery & General Stores', 'کریانہ اور جنرل اسٹور', 'shopping-basket', 80],
        ['clothing', 'Clothing & Tailors', 'کپڑے اور درزی', 'shirt', 90],
        ['mobile', 'Mobile Shops', 'موبائل شاپس', 'smartphone', 100],
        ['electronics', 'Electronics', 'الیکٹرانکس', 'tv', 110],
        ['hardware', 'Hardware', 'ہارڈویئر', 'wrench', 120],
        ['beauty', 'Beauty & Salons', 'بیوٹی اور سیلون', 'scissors', 130],
        ['mosque', 'Mosques', 'مساجد', 'moon-star', 140],
        ['government', 'Government Offices', 'سرکاری دفاتر', 'building-2', 150],
        ['transport', 'Transport, Travel & Fuel', 'ٹرانسپورٹ، سفر اور پٹرول', 'fuel', 160],
        ['hotel', 'Hotels', 'ہوٹل', 'bed-double', 170],
        ['hall', 'Marriage Halls', 'شادی ہال', 'party-popper', 180],
        ['vehicle', 'Vehicles & Spare Parts', 'گاڑیاں اور اسپیئر پارٹس', 'car', 190],
        ['property', 'Property & Construction', 'پراپرٹی اور تعمیرات', 'house', 200],
        ['printing', 'Printing & Photos', 'پرنٹنگ اور فوٹو', 'printer', 210],
        ['solar', 'Solar', 'سولر', 'solar-panel', 220],
        ['fitness', 'Gyms, Sports & Parks', 'جم، کھیل اور پارک', 'dumbbell', 230],
        ['other', 'Other', 'دیگر', 'store', 999],
    ];
}

function category_icons_available(): array
{
    return [
        'store', 'stethoscope', 'hospital', 'pill', 'school', 'graduation-cap',
        'landmark', 'utensils', 'shopping-basket', 'shirt', 'smartphone', 'tv',
        'wrench', 'scissors', 'moon-star', 'building-2', 'fuel', 'bed-double',
        'party-popper', 'car', 'house', 'printer', 'solar-panel', 'dumbbell',
        'briefcase', 'droplet', 'wheat', 'map-pin', 'sparkles', 'phone',
    ];
}

/** Clears in-process category & lexicon caches after any CRUD write. */
function categories_reset_cache(): void
{
    $GLOBALS['__categories_cache'] = null;
    $GLOBALS['__lexicon_cache'] = null;
}

/** Ensures default categories exist when the table is empty (e.g. fresh DB or test reset). */
function categories_seed_defaults(): void
{
    $st = db()->prepare('INSERT IGNORE INTO categories (slug, name_en, name_ur, icon, sort) VALUES (?,?,?,?,?)');
    foreach (categories_defaults() as $row) $st->execute($row);
    categories_reset_cache();
}

/** All categories keyed by slug, ordered by sort then English name. */
function categories_all(bool $fresh = false): array
{
    if (!$fresh && isset($GLOBALS['__categories_cache']) && is_array($GLOBALS['__categories_cache'])) {
        return $GLOBALS['__categories_cache'];
    }
    try {
        $rows = db()->query('SELECT slug, name_en, name_ur, icon, sort FROM categories ORDER BY sort ASC, name_en ASC')->fetchAll();
        if (!$rows) {
            categories_seed_defaults();
            $rows = db()->query('SELECT slug, name_en, name_ur, icon, sort FROM categories ORDER BY sort ASC, name_en ASC')->fetchAll();
        }
        $out = [];
        foreach ($rows as $r) $out[$r['slug']] = $r;
        return $GLOBALS['__categories_cache'] = $out;
    } catch (Throwable $e) {
        $out = [];
        foreach (categories_defaults() as [$slug, $en, $ur, $ic, $sort]) {
            $out[$slug] = ['slug' => $slug, 'name_en' => $en, 'name_ur' => $ur, 'icon' => $ic, 'sort' => $sort];
        }
        return $out;
    }
}

/** [slug => name_en] map, drop-in replacement for the legacy CATEGORIES constant. */
function categories_map(): array
{
    $out = [];
    foreach (categories_all() as $slug => $c) $out[$slug] = $c['name_en'];
    return $out;
}

function category_exists(?string $slug): bool
{
    return $slug !== null && $slug !== '' && isset(categories_all()[$slug]);
}

function category_slugify(string $raw): string
{
    $s = strtolower(trim($raw));
    $s = preg_replace('/[^a-z0-9]+/', '_', $s);
    return trim((string)$s, '_');
}

function category_clean(array $d, bool $requireSlug = true): array
{
    $nameEn = trim((string)($d['name_en'] ?? ''));
    if (mb_strlen($nameEn) < 2 || mb_strlen($nameEn) > 100) {
        throw new InvalidArgumentException(t('Please enter a category name (2–100 characters).'));
    }
    $nameUr = trim((string)($d['name_ur'] ?? ''));
    if (mb_strlen($nameUr) > 100) {
        throw new InvalidArgumentException(t('Urdu name must be under 100 characters.'));
    }
    $icon = trim((string)($d['icon'] ?? 'store'));
    if (!in_array($icon, category_icons_available(), true)) $icon = 'store';
    $sort = isset($d['sort']) && $d['sort'] !== '' && is_numeric($d['sort']) ? max(0, min(9999, (int)$d['sort'])) : 100;
    $out = ['name_en' => $nameEn, 'name_ur' => $nameUr, 'icon' => $icon, 'sort' => $sort];
    if ($requireSlug) {
        $rawSlug = trim((string)($d['slug'] ?? ''));
        $slug = category_slugify($rawSlug !== '' ? $rawSlug : $nameEn);
        if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $slug)) {
            throw new InvalidArgumentException(t('Category key must be 2–40 lowercase English letters, numbers or underscores.'));
        }
        $out['slug'] = $slug;
    }
    return $out;
}

function category_create(array $data): string
{
    $c = category_clean($data, true);
    if (category_exists($c['slug'])) {
        throw new InvalidArgumentException(t('A category with this key already exists.'));
    }
    db()->prepare('INSERT INTO categories (slug, name_en, name_ur, icon, sort) VALUES (?,?,?,?,?)')
        ->execute([$c['slug'], $c['name_en'], $c['name_ur'], $c['icon'], $c['sort']]);
    categories_reset_cache();
    return $c['slug'];
}

function category_update(string $slug, array $data): void
{
    if (!category_exists($slug)) throw new InvalidArgumentException(t('Not found.'));
    $c = category_clean($data, false);
    db()->prepare('UPDATE categories SET name_en = ?, name_ur = ?, icon = ?, sort = ? WHERE slug = ?')
        ->execute([$c['name_en'], $c['name_ur'], $c['icon'], $c['sort'], $slug]);
    categories_reset_cache();
}

/** Deletes a category (except 'other') and moves any listings in it to 'other'. Returns moved count. */
function category_delete(string $slug): int
{
    if ($slug === 'other') throw new InvalidArgumentException(t('The "Other" category cannot be deleted.'));
    if (!category_exists($slug)) throw new InvalidArgumentException(t('Not found.'));
    $db = db();
    $db->beginTransaction();
    try {
        $move = $db->prepare("UPDATE businesses SET category = 'other' WHERE category = ?");
        $move->execute([$slug]);
        $moved = $move->rowCount();
        $db->prepare('DELETE FROM categories WHERE slug = ?')->execute([$slug]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    categories_reset_cache();
    return $moved;
}
