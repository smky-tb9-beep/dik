<?php
// Mandi rates: two lists (official shop prices, wholesale prices at the Sabzi Mandi), entered by admins and helpers.
const MANDI_LISTS = ['shop' => 'unit', 'whole' => 'whole_unit']; // list => its unit columns (_en, _ur); '' = item not on the list
const MANDI_GROUPS = ['veg', 'fruit', 'grocery', 'meat'];
const MANDI_WARN_DAYS = 2;    // from this age the page warns
const MANDI_MAX_DAYS = 7;     // older prices are not shown anywhere
const MANDI_CHART_DAYS = 30;  // chart, comparison for the "is this right?" question, and how long photos are kept

/** Prices far from the last ones, waiting for "Yes, it is right". */
class MandiDoubt extends InvalidArgumentException
{
    public array $items; // item id => ['name', 'was', 'now']

    public function __construct(array $items)
    {
        parent::__construct(t('Some prices changed a lot. Please check them and tick "Yes, it is right".'));
        $this->items = $items;
    }
}

function mandi_list_name(string $list): string
{
    return $list === 'whole' ? t('Sabzi Mandi (wholesale)') : t('Shop prices');
}

function mandi_group_name(string $grp): string
{
    return ['veg' => t('Vegetables'), 'fruit' => t('Fruit'), 'grocery' => t('Grocery'), 'meat' => t('Meat, milk and eggs')][$grp] ?? $grp;
}

/** Items in page order. $list: only those shown on that list. */
function mandi_items(?string $list = null): array
{
    $where = $list === null ? '' : 'WHERE hidden = 0 AND ' . MANDI_LISTS[$list] . "_en <> ''";
    return db()->query("SELECT * FROM mandi_items $where ORDER BY grp, sort, id")->fetchAll();
}

function mandi_item(int $id): ?array
{
    $q = db()->prepare('SELECT * FROM mandi_items WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function mandi_name(array $item): string
{
    return lang() === 'ur' ? $item['name_ur'] : $item['name_en'];
}

function mandi_unit(array $item, string $list = 'shop'): string
{
    return $item[MANDI_LISTS[$list] . (lang() === 'ur' ? '_ur' : '_en')];
}

/** 1850 -> "1,850"; 12.50 -> "12.5". */
function mandi_money(float $v): string
{
    $s = number_format($v, 2, '.', ',');
    return rtrim(rtrim($s, '0'), '.');
}

function mandi_range(?string $min, ?string $max): string
{
    if ($min !== null && $max !== null && (float)$min !== (float)$max) return mandi_money((float)$min) . ' – ' . mandi_money((float)$max);
    return mandi_money((float)($min ?? $max));
}

/** "Rs 90 – 110", or "90 – 110 روپے" with the numbers kept in order on a right-to-left page. */
function mandi_rs(array $r): string
{
    return t('Rs {n}', ['n' => "\u{2066}" . mandi_range($r['price_min'], $r['price_max']) . "\u{2069}"]);
}

/** The middle of the lowest and highest price: what changes and charts compare. */
function mandi_mid($min, $max): float
{
    return ((float)($min ?? $max) + (float)($max ?? $min)) / 2;
}

/** Days from a rate's day to today, in Pakistan time (days_ago() counts by the database's clock). */
function mandi_age(string $date): int
{
    return (int)round((strtotime(date('Y-m-d')) - strtotime($date)) / 86400);
}

function mandi_when(string $date): string
{
    $n = mandi_age($date);
    return $n <= 0 ? t('Today') : ($n === 1 ? t('Yesterday') : t('{n} days ago', ['n' => $n]));
}

/**
 * The newest price of every item on a list, however old, with the price before it (prev, null for a first price).
 * Whoever shows prices goes through mandi_list(), which drops the old ones.
 */
function mandi_newest(string $list): array
{
    $unit = MANDI_LISTS[$list];
    $q = db()->prepare("SELECT i.*, r.rate_date, r.price_min, r.price_max, p.price_min AS prev_min, p.price_max AS prev_max
        FROM mandi_items i
        JOIN mandi_rates r ON r.item_id = i.id AND r.list = :a AND r.rate_date = (SELECT MAX(rate_date) FROM mandi_rates WHERE item_id = i.id AND list = :b)
        LEFT JOIN mandi_rates p ON p.item_id = i.id AND p.list = :c AND p.rate_date = (SELECT MAX(rate_date) FROM mandi_rates WHERE item_id = i.id AND list = :d AND rate_date < r.rate_date)
        WHERE i.hidden = 0 AND i.{$unit}_en <> '' ORDER BY i.grp, i.sort, i.id");
    $q->execute(['a' => $list, 'b' => $list, 'c' => $list, 'd' => $list]);
    return array_map(function ($r) {
        $first = $r['prev_min'] === null && $r['prev_max'] === null;
        $r['change'] = $first ? null : round(mandi_mid($r['price_min'], $r['price_max']) - mandi_mid($r['prev_min'], $r['prev_max']), 2);
        $r['age'] = mandi_age($r['rate_date']);
        return $r;
    }, $q->fetchAll());
}

/** ['date' => newest day, 'age' => days, 'rows' => prices of the last 7 days], or null when the list never had a price. */
function mandi_list(string $list): ?array
{
    $all = mandi_newest($list);
    if (!$all) return null;
    $date = max(array_column($all, 'rate_date'));
    return ['date' => $date, 'age' => mandi_age($date), 'rows' => array_values(array_filter($all, function ($r) { return $r['age'] <= MANDI_MAX_DAYS; }))];
}

/** What app 1.2 gets: its screens write one date, and "Today", over every price. So the shop prices of one day, today or yesterday. */
function mandi_old_app(): ?array
{
    $l = mandi_list('shop');
    if (!$l || $l['age'] > 1) return null;
    return ['date' => $l['date'], 'rows' => array_values(array_filter($l['rows'], function ($r) use ($l) { return $r['rate_date'] === $l['date']; }))];
}

/** One item's prices of the last 30 days, oldest first. */
function mandi_history(int $itemId, string $list): array
{
    $q = db()->prepare('SELECT rate_date, price_min, price_max FROM mandi_rates WHERE item_id = ? AND list = ? AND rate_date > ? ORDER BY rate_date');
    $q->execute([$itemId, $list, date('Y-m-d', strtotime('-' . MANDI_CHART_DAYS . ' days'))]);
    return $q->fetchAll();
}

/** Text for WhatsApp: at most 15 prices, an older one with its age. */
function mandi_share(string $list): string
{
    $l = mandi_list($list);
    if (!$l || !$l['rows']) return '';
    $text = t('Mandi rates') . ', ' . fmt_date($l['date']) . "\n" . mandi_list_name($list) . ' (' . t('Rs') . ")\n";
    foreach (array_slice($l['rows'], 0, 15) as $r) {
        $text .= mandi_name($r) . ' (' . mandi_unit($r, $list) . '): ' . (lang() === 'ur' ? "\u{2066}" . mandi_range($r['price_min'], $r['price_max']) . "\u{2069}" : mandi_range($r['price_min'], $r['price_max'])) . ($r['rate_date'] === $l['date'] ? '' : ' (' . mandi_when($r['rate_date']) . ')') . "\n";
    }
    return $text . APP_URL . '/mandi.php' . ($list === 'whole' ? '?list=whole' : '');
}

/* ---- Entering prices ---- */

function mandi_can_enter(?array $user): bool
{
    return $user && ($user['is_admin'] || $user['rates_helper']);
}

/** "1,850" and Urdu digits are fine; "80-100" in one box is not. */
function mandi_price(string $v): ?string
{
    $v = strtr(trim($v), array_combine(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], range(0, 9)));
    $v = preg_replace('/,(?=\d{3}(?!\d))/', '', $v);
    if ($v === '') return null;
    if (!preg_match('/^\d+(\.\d+)?$/', $v) || round((float)$v, 2) <= 0 || (float)$v > 999999) throw new InvalidArgumentException(t('Prices must be positive numbers.'));
    return number_format((float)$v, 2, '.', '');
}

/** The form of one day and list: every item with what is saved for the day and the last price before it (not older than 30 days). */
function mandi_form(string $list, string $date): array
{
    $q = db()->prepare('SELECT * FROM mandi_rates WHERE list = ? AND rate_date BETWEEN ? AND ? ORDER BY rate_date');
    $q->execute([$list, date('Y-m-d', strtotime("$date -" . MANDI_CHART_DAYS . ' days')), $date]);
    $saved = $last = [];
    foreach ($q->fetchAll() as $r) if ($r['rate_date'] === $date) $saved[$r['item_id']] = $r; else $last[$r['item_id']] = $r;
    return array_map(function ($i) use ($saved, $last) { return $i + ['saved' => $saved[$i['id']] ?? null, 'last' => $last[$i['id']] ?? null]; }, mandi_items($list));
}

/** A real day that is not in the future. */
function mandi_day_ok(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $date <= date('Y-m-d');
}

function mandi_check_entry(array $user, string $date): void
{
    if (!mandi_can_enter($user)) throw new InvalidArgumentException(t('You cannot enter rates.'));
    if (!mandi_day_ok($date)) throw new FieldException('date', t('Please choose a valid date.'));
    if (!$user['is_admin'] && $date !== date('Y-m-d')) throw new InvalidArgumentException(t('The day has changed. Please open the page again.'));
}

/**
 * Saves one day's prices of one list: [item id => ['min' => '', 'max' => '', 'was' => 'min|max' the form was opened with, 'sure' => ticked]].
 * Both empty removes the item's price. An item left as it was is skipped, so two helpers at work never undo each other. Returns how many changed.
 */
function mandi_save_day(string $date, array $prices, string $list = 'shop', ?int $userId = null): int
{
    if (!mandi_day_ok($date)) throw new FieldException('date', t('Please choose a valid date.'));
    if (!isset(MANDI_LISTS[$list])) throw new InvalidArgumentException(t('Not found.'));
    $save = $doubt = [];
    foreach (mandi_form($list, $date) as $i) {
        $id = (int)$i['id'];
        $p = $prices[$id] ?? null;
        if (!is_array($p) || (isset($p['was']) && $p['was'] === trim((string)($p['min'] ?? '')) . '|' . trim((string)($p['max'] ?? '')))) continue;
        try {
            $min = mandi_price((string)($p['min'] ?? ''));
            $max = mandi_price((string)($p['max'] ?? ''));
            if ($min !== null && $max !== null && (float)$min > (float)$max) throw new InvalidArgumentException(t('Lowest price cannot be more than highest price.'));
        } catch (InvalidArgumentException $e) {
            throw new FieldException("min_$id", mandi_name($i) . ': ' . $e->getMessage());
        }
        $save[$id] = [$min, $max];
        if (($min ?? $max) === null || !$i['last'] || !empty($p['sure'])) continue;
        $was = mandi_mid($i['last']['price_min'], $i['last']['price_max']);
        if (abs(mandi_mid($min, $max) - $was) > $was / 2) $doubt[$id] = ['name' => mandi_name($i), 'was' => mandi_range($i['last']['price_min'], $i['last']['price_max']), 'now' => mandi_range($min, $max)];
    }
    if ($doubt) throw new MandiDoubt($doubt);
    $db = db();
    $db->beginTransaction();
    try {
        foreach ($save as $id => [$min, $max]) {
            if ($min === null && $max === null) $db->prepare('DELETE FROM mandi_rates WHERE item_id = ? AND list = ? AND rate_date = ?')->execute([$id, $list, $date]);
            else $db->prepare('INSERT INTO mandi_rates (item_id, list, rate_date, price_min, price_max, saved_by, saved_at) VALUES (?,?,?,?,?,?,NOW())
                ON DUPLICATE KEY UPDATE price_min = VALUES(price_min), price_max = VALUES(price_max), saved_by = VALUES(saved_by), saved_at = VALUES(saved_at)')
                ->execute([$id, $list, $date, $min, $max, $userId]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    return count($save);
}

/** min_5, max_5, was_5 and sure_5 of the website's form as mandi_save_day() wants them. */
function mandi_posted(array $post): array
{
    $out = [];
    foreach ($post as $k => $v) if (is_string($v) && preg_match('/^(min|max|was|sure)_(\d+)$/', (string)$k, $m)) $out[(int)$m[2]][$m[1]] = $v;
    return $out;
}

/* ---- Photo of the official list ---- */

/** The newest photo that visitors may see, or null. */
function mandi_photo(): ?array
{
    $q = db()->prepare('SELECT * FROM mandi_photos WHERE rate_date >= ? ORDER BY rate_date DESC LIMIT 1');
    $q->execute([date('Y-m-d', strtotime('-' . MANDI_MAX_DAYS . ' days'))]);
    return $q->fetch() ?: null;
}

function mandi_photo_of(string $date): ?string
{
    $q = db()->prepare('SELECT file FROM mandi_photos WHERE rate_date = ?');
    $q->execute([$date]);
    return $q->fetchColumn() ?: null;
}

/** $file null removes that day's photo. Photos older than 30 days go too. */
function mandi_photo_save(string $date, ?array $file, ?int $userId): void
{
    $db = db();
    $old = $db->prepare('SELECT file FROM mandi_photos WHERE rate_date = ? OR rate_date < ?');
    $old->execute([$date, date('Y-m-d', strtotime('-' . MANDI_CHART_DAYS . ' days'))]);
    $gone = $old->fetchAll(PDO::FETCH_COLUMN);
    if ($file) {
        try {
            $name = store_proof_photo($file, PHOTO_DIR);
            photo_strip(PHOTO_DIR . "/$name");
        } catch (InvalidArgumentException $e) {
            throw new FieldException('photo', $e->getMessage());
        }
    }
    foreach ($gone as $f) $db->prepare('DELETE FROM mandi_photos WHERE file = ?')->execute([$f]);
    if ($file) $db->prepare('INSERT INTO mandi_photos (rate_date, file, saved_by) VALUES (?,?,?)')->execute([$date, $name, $userId]);
    photos_drop($gone);
}

/** Public for 7 days, then only for those who enter rates. */
function mandi_photo_allowed(string $file, ?array $user): bool
{
    $q = db()->prepare('SELECT rate_date FROM mandi_photos WHERE file = ?');
    $q->execute([$file]);
    $date = $q->fetchColumn();
    return $date && (mandi_age($date) <= MANDI_MAX_DAYS || mandi_can_enter($user));
}

/* ---- Admin: helpers, entries, items ---- */

function mandi_helpers(): array
{
    return db()->query('SELECT u.id, u.name, u.email, (SELECT MAX(r.rate_date) FROM mandi_rates r WHERE r.saved_by = u.id) AS last_day
        FROM users u WHERE u.rates_helper = 1 ORDER BY u.name')->fetchAll();
}

function mandi_helper_add(string $email): void
{
    $q = db()->prepare('SELECT id, is_admin FROM users WHERE email = ?');
    $q->execute([mb_strtolower(trim($email))]);
    $u = $q->fetch();
    if (!$u) throw new FieldException('email', t('No account uses this email. Ask them to sign up first.'));
    if ($u['is_admin']) throw new FieldException('email', t('Admins can already enter rates.'));
    db()->prepare('UPDATE users SET rates_helper = 1 WHERE id = ?')->execute([$u['id']]);
}

function mandi_helper_remove(int $userId): void
{
    db()->prepare('UPDATE users SET rates_helper = 0 WHERE id = ?')->execute([$userId]);
}

/** The latest days entered, one row per day, list and person. */
function mandi_entries(int $limit = 10): array
{
    return db()->query('SELECT r.rate_date, r.list, r.saved_by, u.name, COUNT(*) AS n, MAX(p.file) AS photo FROM mandi_rates r
        LEFT JOIN users u ON u.id = r.saved_by LEFT JOIN mandi_photos p ON p.rate_date = r.rate_date AND r.list = \'shop\'
        GROUP BY r.rate_date, r.list, r.saved_by, u.name ORDER BY r.rate_date DESC, r.list, n DESC LIMIT ' . $limit)->fetchAll();
}

/** Adds ($id null) or changes an item. A new unit makes its old prices on that list wrong, so they are deleted after a tick. */
function mandi_item_save(?int $id, array $d): void
{
    $old = $id === null ? null : mandi_item($id);
    if ($id !== null && !$old) throw new InvalidArgumentException(t('Not found.'));
    $v = [];
    foreach (['name_en' => 60, 'name_ur' => 60, 'unit_en' => 20, 'unit_ur' => 20, 'whole_unit_en' => 20, 'whole_unit_ur' => 20] as $k => $max) {
        $v[$k] = trim((string)($d[$k] ?? ''));
        if (mb_strlen($v[$k]) > $max) throw new FieldException($k, t('Please write at most {n} letters.', ['n' => $max]));
    }
    foreach (['name_en', 'name_ur'] as $k) if (mb_strlen($v[$k]) < 2) throw new FieldException($k, t('Please write the name in English and Urdu.'));
    foreach (MANDI_LISTS as $u) if (($v["{$u}_en"] === '') !== ($v["{$u}_ur"] === '')) throw new FieldException($v["{$u}_en"] === '' ? "{$u}_en" : "{$u}_ur", t('Please write the unit in English and Urdu.'));
    if ($v['unit_en'] === '' && $v['whole_unit_en'] === '') throw new FieldException('unit_en', t('Write a unit for at least one list.'));
    $v['grp'] = (string)($d['grp'] ?? '');
    if (!in_array($v['grp'], MANDI_GROUPS, true)) throw new FieldException('grp', t('Please choose a group.'));
    $v['sort'] = max(0, min(9999, (int)($d['sort'] ?? 0)));
    $v['hidden'] = (int)!empty($d['hidden']);
    $db = db();
    $clear = [];
    foreach ($old ? MANDI_LISTS : [] as $list => $u) {
        if (mb_strtolower($old["{$u}_en"]) === mb_strtolower($v["{$u}_en"])) continue;
        $q = $db->prepare('SELECT 1 FROM mandi_rates WHERE item_id = ? AND list = ? LIMIT 1');
        $q->execute([$id, $list]);
        if ($q->fetchColumn()) $clear[] = $list;
    }
    if ($clear && empty($d['unit_sure'])) throw new FieldException('unit_sure', t('A new unit deletes the older prices of this item on that list. Tick to go on.'));
    $db->beginTransaction();
    try {
        $set = implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($v)));
        $db->prepare($old ? "UPDATE mandi_items SET $set WHERE id = ?" : "INSERT INTO mandi_items SET $set")->execute(array_merge(array_values($v), $old ? [$id] : []));
        foreach ($clear as $list) $db->prepare('DELETE FROM mandi_rates WHERE item_id = ? AND list = ?')->execute([$id, $list]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        if ($e instanceof PDOException && $e->getCode() === '23000') throw new FieldException('name_en', t('An item with this name exists already.'));
        throw $e;
    }
    $GLOBALS['__lexicon_cache'] = null; // Lehar learns the names
}
