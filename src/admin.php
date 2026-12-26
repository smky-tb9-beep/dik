<?php
function admin_queue(): array
{
    return [
        'businesses' => db()->query("SELECT b.*, u.name AS user_name, u.email AS user_email FROM businesses b
            LEFT JOIN users u ON u.id = b.owner_id WHERE b.status = 'pending' ORDER BY b.created_at")->fetchAll(),
        'claims' => db()->query("SELECT c.*, b.name AS business_name, u.name AS user_name, u.email AS user_email
            FROM claims c JOIN businesses b ON b.id = c.business_id JOIN users u ON u.id = c.user_id
            WHERE c.status = 'pending' ORDER BY c.created_at")->fetchAll(),
        'notices' => db()->query("SELECT n.*, u.name AS user_name, u.email AS user_email FROM notices n
            JOIN users u ON u.id = n.user_id WHERE n.status = 'pending' ORDER BY n.created_at")->fetchAll(),
        'jobs' => db()->query("SELECT j.*, u.name AS user_name, u.email AS user_email FROM jobs j
            JOIN users u ON u.id = j.user_id WHERE j.status = 'pending' ORDER BY j.created_at")->fetchAll(),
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
    if ($source === 'osm' || $source === 'overture') $c['source'] = 'admin'; // imports skip non-imported rows, so the edit survives
    if (!$c) return;
    $set = implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($c)));
    db()->prepare("UPDATE businesses SET $set WHERE id = ?")->execute(array_merge(array_values($c), [$id]));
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

/** Tab row shown on every admin page. */
function admin_tabs(string $current): string
{
    $tabs = ['admin.php' => t('Review queue'), 'admin_manage.php' => t('Listings'), 'admin_categories.php' => t('Categories'),
        'admin_posts.php' => t('Jobs & notices'), 'admin_donors.php' => t('Donors'), 'admin_assistant.php' => t('Assistant'),
        'admin_listings.php' => t('Add listings'), 'admin_mandi.php' => t('Mandi'), 'admin_prayer.php' => t('Prayer & calendar')];
    $html = '<nav class="admin-tabs" aria-label="' . e(t('Admin')) . '">';
    foreach ($tabs as $href => $label) {
        $html .= '<a href="' . $href . '"' . ($href === $current ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    return $html . '</nav>';
}
