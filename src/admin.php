<?php
function admin_queue(): array
{
    return [
        'businesses' => db()->query("SELECT b.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses FROM businesses b
            LEFT JOIN users u ON u.id = b.owner_id WHERE b.status = 'pending' ORDER BY b.created_at")->fetchAll(),
        'claims' => db()->query("SELECT c.*, b.name AS business_name, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses
            FROM claims c JOIN businesses b ON b.id = c.business_id JOIN users u ON u.id = c.user_id
            WHERE c.status = 'pending' ORDER BY c.created_at")->fetchAll(),
        'notices' => notices_attach(db()->query("SELECT n.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses FROM notices n
            JOIN users u ON u.id = n.user_id WHERE n.status = 'pending' ORDER BY n.created_at")->fetchAll()),
        'jobs' => jobs_attach(db()->query("SELECT j.*, u.is_admin AS user_admin, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses FROM jobs j
            JOIN users u ON u.id = j.user_id WHERE j.status = 'pending' ORDER BY j.created_at")->fetchAll()),
        'donors' => db()->query("SELECT d.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses FROM donors d
            JOIN users u ON u.id = d.user_id WHERE d.status = 'pending' AND d.hidden = 0 ORDER BY d.updated_at")->fetchAll(),
        'blood' => db()->query("SELECT r.*, u.name AS user_name, u.email AS user_email, u.phone AS user_phone, u.uses AS user_uses FROM blood_requests r
            JOIN users u ON u.id = r.user_id WHERE r.status = 'pending' AND r.needed_at > " . db()->quote(date('Y-m-d H:i:s')) . ' ORDER BY r.needed_at')->fetchAll(),
    ];
}

/** Admin-entered listing: published straight away, phone optional, no proof photo. */
function listing_admin_create(array $data): int
{
    $phone = trim((string)($data['phone'] ?? ''));
    $keys = ['name', 'category', 'area', 'address', 'hours', 'description'];
    if ($phone !== '') $keys[] = 'phone';
    $c = listing_clean($data, $keys) + ['phone' => null];
    $norm = normalize_phone($c['phone']);
    if ($norm && listing_find_by_phone($norm)) throw new InvalidArgumentException(t('This phone number is already listed.'));
    $same = db()->prepare("SELECT 1 FROM businesses WHERE name = ? AND area = ? AND status <> 'rejected'");
    $same->execute([$c['name'], $c['area']]);
    if ($same->fetch()) throw new InvalidArgumentException(t('A business with this name is already listed in this area.'));
    db()->prepare("INSERT INTO businesses (name, category, area, phone, phone_norm, address, hours, description, source, status)
        VALUES (?,?,?,?,?,?,?,?, 'admin', 'approved')")
        ->execute([$c['name'], $c['category'], $c['area'], $c['phone'], $norm, $c['address'], $c['hours'], $c['description']]);
    return (int)db()->lastInsertId();
}

/** Category from a key ("pharmacy") or its label ("Pharmacies"), any case. */
function category_from_text(string $text): string
{
    $t = mb_strtolower(trim($text));
    foreach (categories_map() as $key => $label) {
        if ($t === $key || $t === mb_strtolower($label)) return $key;
    }
    return $t;
}

/**
 * Imports a UTF-8 CSV with header name,category,area,phone[,address,hours,description].
 * Returns ['added' => int, 'skipped' => [['line' => int, 'reason' => string], ...]]. Safe to re-upload.
 */
function listings_import_csv(string $path, int $maxRows = 2000): array
{
    $fh = fopen($path, 'r');
    if (!$fh) throw new InvalidArgumentException(t('Could not read the file.'));
    $header = fgetcsv($fh);
    if (!$header) throw new InvalidArgumentException(t('The file is empty.'));
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
    $header = array_map(function ($h) { return strtolower(trim((string)$h)); }, $header);
    foreach (['name', 'category', 'area', 'phone'] as $col) {
        if (!in_array($col, $header, true)) throw new InvalidArgumentException(t('The first row must include the column "{col}". Download the template.', ['col' => $col]));
    }
    $added = 0;
    $skipped = [];
    $line = 1;
    while (($cells = fgetcsv($fh)) !== false) {
        $line++;
        if ($cells === [null]) continue; // blank line
        if ($line - 1 > $maxRows) {
            $skipped[] = ['line' => $line, 'reason' => t('Only the first {n} rows are imported at a time.', ['n' => $maxRows])];
            break;
        }
        $row = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        $row['category'] = category_from_text((string)$row['category']);
        try {
            listing_admin_create($row);
            $added++;
        } catch (InvalidArgumentException $e) {
            $skipped[] = ['line' => $line, 'reason' => $e->getMessage()];
        }
    }
    fclose($fh);
    return ['added' => $added, 'skipped' => $skipped];
}

/**
 * Admin edit of any listing. Validates and saves only the keys present; an empty phone clears it.
 * An OSM or Overture listing becomes 'admin'-sourced so a later import (which skips other sources) keeps the edit.
 */
function listing_admin_update(int $id, array $data): void
{
    $q = db()->prepare('SELECT source FROM businesses WHERE id = ?');
    $q->execute([$id]);
    $source = $q->fetchColumn();
    if ($source === false) throw new InvalidArgumentException(t('Not found.'));
    $keys = array_values(array_intersect(['name', 'category', 'area', 'phone', 'address', 'hours', 'description', 'lat', 'lng'], array_keys($data)));
    $clearPhone = in_array('phone', $keys, true) && trim((string)$data['phone']) === '';
    if ($clearPhone) $keys = array_values(array_diff($keys, ['phone']));
    $c = listing_clean($data, $keys);
    if ($clearPhone) $c['phone'] = null;
    if (array_key_exists('phone', $c)) $c['phone_norm'] = normalize_phone($c['phone']);
    if (!$c) return;
    if ($source === 'osm' || $source === 'overture') $c['source'] = 'admin'; // imports skip non-imported rows, so the edit survives
    $set = implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($c)));
    db()->prepare("UPDATE businesses SET $set WHERE id = ?")->execute(array_merge(array_values($c), [$id]));
}

/** The admin edit page: saves the business fields that changed plus the paid dates and Lehar details, all or nothing. */
function listing_admin_save(int $id, array $d): void
{
    db()->beginTransaction();
    try {
        $q = db()->prepare('SELECT * FROM businesses WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $old = $q->fetch() ?: [];
        details_version_check($id, $d);
        // only what changed: an imported listing with no area stays saveable, and a new paid date does not mark it as edited by hand
        $norm = function ($v): string { return trim(str_replace("\r\n", "\n", (string)$v)); };
        $changed = array_filter($d, function ($v, $k) use ($old, $norm) { return !array_key_exists($k, $old) || $norm($v) !== $norm($old[$k]); }, ARRAY_FILTER_USE_BOTH);
        listing_admin_update($id, $changed);
        if (isset($d['details'])) {
            $category = $changed['category'] ?? $old['category'];
            details_save($id, $category, details_clean($category, $d));
            if (in_array($d['how'] ?? '', ['phone', 'visit'], true)) db()->prepare("UPDATE businesses SET checked_at = ?, checked_how = ?, checked_by = ?, source = IF(source IN ('osm','overture'), 'admin', source) WHERE id = ?")->execute([date('Y-m-d H:i:s'), $d['how'], $_SESSION['uid'] ?? null, $id]);
        }
        listing_plan_update($id, $d);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function listing_verify(int $id): void
{
    db()->prepare('UPDATE businesses SET verified_at = NOW() WHERE id = ?')->execute([$id]);
}

/** Admin listings table. $f: q, category, status (live|hidden|pending), source, no_phone, unverified. */
function admin_listings(array $f, int $page = 1, int $perPage = 25): array
{
    $where = ['1=1'];
    $args = [];
    $qText = trim((string)($f['q'] ?? ''));
    if ($qText !== '') {
        $like = '%' . addcslashes($qText, '\\%_') . '%';
        $or = 'name LIKE ? OR area LIKE ? OR address LIKE ?';
        array_push($args, $like, $like, $like);
        if (($norm = normalize_phone($qText)) !== null) {
            $or .= ' OR phone_norm = ?';
            $args[] = $norm;
        }
        $where[] = "($or)";
    }
    if (category_exists($f['category'] ?? '')) {
        $where[] = 'category = ?';
        $args[] = $f['category'];
    }
    $status = ['live' => 'approved', 'hidden' => 'rejected', 'pending' => 'pending'][$f['status'] ?? ''] ?? null;
    if ($status) {
        $where[] = 'status = ?';
        $args[] = $status;
    }
    if (in_array($f['source'] ?? '', ['osm', 'owner', 'admin'], true)) {
        $where[] = 'source = ?';
        $args[] = $f['source'];
    }
    if (!empty($f['no_phone'])) $where[] = "(phone IS NULL OR phone = '')";
    if (!empty($f['unverified'])) $where[] = 'verified_at IS NULL';
    if (!empty($f['paid'])) {
        $where[] = '(featured_until >= ? OR sponsor_until >= ? OR lehar_until >= ?)';
        array_push($args, date('Y-m-d'), date('Y-m-d'), date('Y-m-d'));
    }
    $sql = implode(' AND ', $where);
    $count = db()->prepare("SELECT COUNT(*) FROM businesses WHERE $sql");
    $count->execute($args);
    $offset = (max(1, $page) - 1) * $perPage;
    $items = db()->prepare("SELECT * FROM businesses WHERE $sql ORDER BY name, id LIMIT $perPage OFFSET $offset");
    $items->execute($args);
    return ['items' => $items->fetchAll(), 'total' => (int)$count->fetchColumn()];
}

/** Live listings needing work, plus pending visitor corrections. */
function admin_quality_counts(): array
{
    $r = db()->query("SELECT SUM(phone IS NULL OR phone = '') AS no_phone, SUM(category = 'other') AS other,
        SUM(verified_at IS NULL) AS unverified FROM businesses WHERE status = 'approved'")->fetch();
    return ['no_phone' => (int)$r['no_phone'], 'other' => (int)$r['other'], 'unverified' => (int)$r['unverified'],
        'corrections' => (int)db()->query("SELECT COUNT(*) FROM suggestions WHERE status = 'pending'")->fetchColumn()];
}

/** How many things wait for the admin's decision. */
function admin_waiting(): int
{
    return count(reports_pending()) + (int)db()->query("SELECT (SELECT COUNT(*) FROM blood_requests WHERE status = 'pending' AND needed_at > '" . date('Y-m-d H:i:s') . "')
        + (SELECT COUNT(*) FROM businesses WHERE status = 'pending') + (SELECT COUNT(*) FROM claims WHERE status = 'pending')
        + (SELECT COUNT(*) FROM notices WHERE status = 'pending') + (SELECT COUNT(*) FROM jobs WHERE status = 'pending')
        + (SELECT COUNT(*) FROM donors WHERE status = 'pending' AND hidden = 0)
        + (SELECT COUNT(*) FROM suggestions WHERE status = 'pending')")->fetchColumn();
}

/** Side menu of every admin page; it also opens the content column, which layout_footer() closes. */
function admin_tabs(string $current): string
{
    $GLOBALS['__admin'] = true;
    $groups = [t('Daily work') => ['admin.php' => [t('Review queue'), 'check'], 'admin_manage.php' => [t('Listings'), 'store'], 'admin_posts.php' => [t('Jobs & notices'), 'briefcase'], 'admin_donors.php' => [t('Donors'), 'droplet']],
        t('Content') => ['admin_mandi.php' => [t('Mandi'), 'wheat'], 'admin_categories.php' => [t('Categories'), 'shopping-basket'], 'admin_prayer.php' => [t('Prayer & calendar'), 'moon-star'], 'admin_assistant.php' => [t('Assistant'), 'sparkles']]];
    $waiting = ['admin.php' => admin_waiting(), 'admin_prayer.php' => (int)(hijri_question(date('Y-m-d')) !== null)];
    $html = '<nav class="side" aria-label="' . e(t('Admin')) . '">';
    foreach ($groups as $name => $tabs) {
        $html .= '<p>' . e($name) . '</p>';
        foreach ($tabs as $href => [$label, $ic]) {
            $html .= '<a href="' . $href . '"' . ($href === $current ? ' aria-current="page"' : '') . '>' . icon($ic) . e($label)
                . (empty($waiting[$href]) ? '' : '<span class="n">' . $waiting[$href] . '</span>') . '</a>';
        }
    }
    return $html . '</nav><div class="admin-body">';
}

/** The business fields shared by the add and edit pages. $v returns the escaped value of a field. */
function admin_listing_fields(callable $v, ?string $hours = null, bool $areaRequired = true): string
{
    $input = function (string $name, string $label, int $max, string $attrs = '') use ($v): string {
        return '<label>' . e($label) . ' <input name="' . $name . '" maxlength="' . $max . '" ' . $attrs . ' value="' . $v($name) . '"></label>';
    };
    $options = $v('category') === '' ? '<option value="">' . e(t('Choose…')) . '</option>' : '';
    foreach (array_keys(categories_map()) as $k) $options .= '<option value="' . e($k) . '"' . ($v('category') === e($k) ? ' selected' : '') . '>' . e(category_label($k)) . '</option>';
    return $input('name', t('Business name'), 200, 'required dir="auto"')
        . '<label>' . e(t('Category')) . ' <select name="category" required>' . $options . '</select></label>'
        . '<label>' . e(t('Phone')) . ' ' . phone_input(html_entity_decode($v('phone'), ENT_QUOTES, 'UTF-8'), false) . '</label>'
        . $input('area', t('Area / Mohalla'), 100, 'dir="auto"' . ($areaRequired ? ' required' : ''))
        . str_replace('<label>', '<label class="full">', $input('address', t('Address'), 255, 'dir="auto"'))
        . hours_fields($hours, $_POST)
        . '<label class="full">' . e(t('Description')) . ' <textarea name="description" dir="auto" maxlength="2000" rows="6" placeholder="' . e(t('For a doctor, write the specialty: heart, skin, child…')) . '">' . $v('description') . '</textarea></label>';
}
