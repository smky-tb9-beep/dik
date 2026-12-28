<?php
/** Insert or refresh an OSM row; never touches rows that an owner has claimed or that came from elsewhere. */
function listing_upsert_osm(array $row): string
{
    $phone = $row['phone'] !== null ? phone_tidy(mb_substr($row['phone'], 0, 30)) : null;
    $vals = [$row['name'], $row['category'], $phone, normalize_phone($phone), $row['address'], $row['lat'], $row['lng'], hours_tidy($row['hours'])];
    $q = db()->prepare('SELECT id, source, owner_id FROM businesses WHERE osm_id = ?');
    $q->execute([$row['osm_id']]);
    $existing = $q->fetch();
    if (!$existing) {
        db()->prepare("INSERT INTO businesses (name, category, phone, phone_norm, address, lat, lng, hours, osm_id, source, status)
            VALUES (?,?,?,?,?,?,?,?,?, 'osm', 'approved')")->execute(array_merge($vals, [$row['osm_id']]));
        return 'inserted';
    }
    if ($existing['source'] !== 'osm' || $existing['owner_id'] !== null) return 'skipped';
    db()->prepare('UPDATE businesses SET name=?, category=IF(id IN (SELECT business_id FROM listing_moves), category, ?), phone=?, phone_norm=?, address=?, lat=?, lng=?, hours=? WHERE id=?')
        ->execute(array_merge($vals, [$existing['id']]));
    return 'updated';
}

/** Common Roman Urdu / local spelling variants for a single search token. */
function listing_word_variants(string $w): array
{
    static $groups = [
        ['saddar', 'sadar'],
        ['hospital', 'haspatal', 'hospatal'],
        ['pharmacy', 'farmacy', 'medical', 'medikal'],
        ['doctor', 'daktar', 'dr'],
        ['clinic', 'klinik'],
        ['bazaar', 'bazar'],
        ['chowk', 'chawk', 'chok'],
        ['school', 'skool'],
        ['mosque', 'masjid'],
        ['circular', 'sarkular'],
        ['dawai', 'dawae', 'dawa'],
        ['restaurant', 'resturant', 'hotel'],
        ['mobile', 'mobail'],
        ['marriage', 'marquee'],
        ['dewan', 'deewan', 'diwan'],
        ['mechanic', 'auto'],
        ['lawyer', 'advocate', 'law chamber', 'bar association', 'لاء ایسوسی'],
        ['ladies', 'women'],
    ];
    $low = mb_strtolower($w, 'UTF-8');
    $out = [$w];
    foreach ($groups as $g) {
        if (in_array($low, $g, true)) {
            $out = array_merge($out, $g);
        }
    }
    // Also collapse repeated ASCII letters for 4+ char words (e.g. "bazaar" -> "bazar", "shiffa" -> "shifa")
    if (preg_match('/^[a-z]{4,}$/', $low)) {
        $collapsed = preg_replace('/([a-z])\1+/', '$1', $low);
        if ($collapsed !== $low) $out[] = $collapsed;
    }
    return array_values(array_unique($out));
}

function listing_search(?string $q, ?string $category, int $page = 1, int $perPage = 20, ?float $lat = null, ?float $lng = null, array $kind = [null, null], bool $paidFirst = false, array $filters = []): array
{
    // $filters: see details_filters_from(); every one must match
    // $paidFirst: Featured listings lead and carry 'sponsored' = 1. For browsing only, never for Lehar or a text search.
    $paid = $paidFirst && trim((string)$q) === '' ? "COALESCE(featured_until >= '" . date('Y-m-d') . "', 0)" : '0';
    $where = ["status = 'approved'"];
    $args = [];
    $q = trim((string)$q);
    // "heart doctor", "dil ka doctor", "dentist": by specialty, or nearly every doctor listing would match on "doctor"
    $p = $q !== '' ? assistant_parse($q) : null;
    $specialty = $p !== null && $p['intent'] === 'listings' ? $p['specialty'] : null;
    if ($specialty !== null) {
        $ids = specialty_ids($specialty, $p['terms']);
        $where[] = $ids ? 'id IN (' . implode(',', $ids) . ')' : '0';
    } elseif ($q !== '') {
        $words = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice($words, 0, 6) as $w) {
            $variants = listing_word_variants($w);
            $or = [];
            foreach ($variants as $v) {
                $like = '%' . addcslashes($v, '\\%_') . '%';
                $or[] = '(name LIKE ? OR area LIKE ? OR address LIKE ? OR description LIKE ?)';
                array_push($args, $like, $like, $like, $like);
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        }
    }
    if ($category !== null && category_exists($category)) {
        $where[] = 'category = ?';
        $args[] = $category;
    }
    foreach (['REGEXP', 'NOT REGEXP'] as $i => $op) { // $kind: see assistant_kind()
        if ($kind[$i] === null) continue;
        $where[] = "name $op ?";
        $args[] = $kind[$i];
    }
    foreach ($filters as $f) {
        if ($f[0] === 'verified') {
            $where[] = 'verified_at IS NOT NULL';
            continue;
        }
        if ($f[0] === 'open') $ids = listing_open_ids($category);
        elseif ($f[0] === 'submenu') $ids = submenu_ids($f[2])[$f[1]] ?? [];
        else $ids = details_filter_ids($f[0], $f[1], $f[2] ?? null);
        $where[] = $ids ? 'id IN (' . implode(',', $ids) . ')' : '0';
    }
    $sqlWhere = implode(' AND ', $where);
    $count = db()->prepare("SELECT COUNT(*) FROM businesses WHERE $sqlWhere");
    $count->execute($args);
    $offset = (max(1, $page) - 1) * $perPage;

    $near = $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180;
    if ($near) {
        $distExpr = '(6371 * ACOS(LEAST(1, COS(RADIANS(?)) * COS(RADIANS(lat)) * COS(RADIANS(lng) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(lat)))))';
        $sql = "SELECT *, $paid AS sponsored, CASE WHEN lat IS NOT NULL AND lng IS NOT NULL THEN $distExpr ELSE NULL END AS distance_km
                FROM businesses WHERE $sqlWhere
                ORDER BY sponsored DESC, (lat IS NULL OR lng IS NULL) ASC, distance_km ASC, name, id
                LIMIT $perPage OFFSET $offset";
        $items = db()->prepare($sql);
        $items->execute(array_merge([$lat, $lng, $lat], $args));
    } else {
        $items = db()->prepare("SELECT b.*, $paid AS sponsored FROM businesses b
                LEFT JOIN listing_rewards lr ON lr.business_id = b.id
                WHERE $sqlWhere
                ORDER BY sponsored DESC, (COALESCE(lr.clicks, 0) / (COALESCE(lr.impressions, 0) + 10)) DESC, b.name, b.id
                LIMIT $perPage OFFSET $offset");
        $items->execute($args);
    }
    return ['items' => $items->fetchAll(), 'total' => (int)$count->fetchColumn()];
}

/** Published businesses (of a category) whose hours we can read: id => hours. */
function listing_hours(?string $category): array
{
    $q = db()->prepare("SELECT id, hours FROM businesses WHERE status = 'approved' AND COALESCE(hours, '') <> ''" . ($category !== null ? ' AND category = ?' : ''));
    $q->execute($category !== null ? [$category] : []);
    return array_filter($q->fetchAll(PDO::FETCH_KEY_PAIR), function ($h) { return assistant_is_open_now($h) !== null; });
}

function listing_open_ids(?string $category, ?int $ts = null): array
{
    return array_keys(array_filter(listing_hours($category), function ($h) use ($ts) { return assistant_is_open_now($h, $ts) === true; }));
}

function listing_get(int $id): ?array
{
    $q = db()->prepare("SELECT * FROM businesses WHERE id = ? AND status = 'approved'");
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function listing_find_by_phone(string $phoneNorm): ?array
{
    $q = db()->prepare("SELECT * FROM businesses WHERE phone_norm = ? AND status <> 'rejected' LIMIT 1");
    $q->execute([$phoneNorm]);
    return $q->fetch() ?: null;
}

/** Validates the owner-editable fields shared by add and edit forms. Returns cleaned values. */
function listing_clean(array $d, array $keys): array
{
    $out = [];
    foreach ($keys as $k) {
        $v = isset($d[$k]) ? trim((string)$d[$k]) : '';
        switch ($k) {
            case 'name':
                if ($v === '' || mb_strlen($v) > 200) throw new FieldException('name', t('Please enter the business name.'));
                break;
            case 'category':
                if (!category_exists($v)) throw new FieldException('category', t('Please choose a category.'));
                break;
            case 'area':
                if ($v === '' || mb_strlen($v) > 100) throw new FieldException('area', t('Please enter the area.'));
                break;
            case 'phone':
                $v = phone_clean($v);
                break;
            case 'lat':
            case 'lng':
                $lim = $k === 'lat' ? 90 : 180;
                $v = ($v === '' || !is_numeric($v) || abs((float)$v) > $lim) ? null : round((float)$v, 6);
                break;
            case 'hours':
                $v = hours_clean($v);
                break;
            case 'address':
                $v = $v === '' ? null : mb_substr($v, 0, 255);
                break;
            case 'description':
                $v = $v === '' ? null : mb_substr($v, 0, 2000);
                break;
        }
        $out[$k] = $v;
    }
    return $out;
}

function listing_create(array $data, int $ownerId, string $proofPhoto): int
{
    $c = listing_clean($data, ['name', 'category', 'area', 'phone', 'address', 'lat', 'lng', 'hours', 'description']);
    $details = isset($data['details']) ? details_clean($c['category'], $data) : [];
    db()->prepare("INSERT INTO businesses (name, category, area, phone, phone_norm, address, lat, lng, hours, description,
        owner_id, proof_photo, source, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'owner', 'pending')")
        ->execute([$c['name'], $c['category'], $c['area'], $c['phone'], normalize_phone($c['phone']), $c['address'],
            $c['lat'], $c['lng'], $c['hours'], $c['description'], $ownerId, $proofPhoto]);
    $id = (int)db()->lastInsertId();
    listing_owner_details($id, $c['category'], $details);
    return $id;
}

/** Details the owner entered with a new or corrected business. */
function listing_owner_details(int $id, string $category, array $clean): void
{
    details_save($id, $category, $clean);
    if ($clean) db()->prepare("UPDATE businesses SET checked_at = ?, checked_how = 'owner', checked_by = NULL WHERE id = ?")->execute([date('Y-m-d H:i:s'), $id]);
}

function listings_owned_by(int $userId): array
{
    $q = db()->prepare('SELECT * FROM businesses WHERE owner_id = ? ORDER BY name');
    $q->execute([$userId]);
    return $q->fetchAll();
}

/** Owners may change contact details only; name/category changes go through admin. */
function listing_owner_update(int $id, int $userId, array $data): void
{
    $q = db()->prepare('SELECT owner_id, category FROM businesses WHERE id = ?');
    $q->execute([$id]);
    $b = $q->fetch();
    if (!$b || (int)$b['owner_id'] !== $userId) throw new InvalidArgumentException(t('You can only edit your own business.'));
    $keys = array_values(array_intersect(['phone', 'hours', 'description', 'address'], array_keys($data)));
    $details = isset($data['details']); // older apps do not send them
    if (!$keys && !$details) return;
    $c = listing_clean($data, $keys);
    if (isset($c['phone'])) $c['phone_norm'] = normalize_phone($c['phone']);
    $category = $b['category'];
    $clean = $details ? details_clean($category, $data) : [];
    if ($details) $c += ['checked_at' => date('Y-m-d H:i:s'), 'checked_how' => 'owner', 'checked_by' => null];
    $set = implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($c)));
    db()->beginTransaction();
    try {
        db()->prepare('SELECT id FROM businesses WHERE id = ? FOR UPDATE')->execute([$id]);
        details_version_check($id, $data);
        db()->prepare("UPDATE businesses SET $set WHERE id = ?")->execute(array_merge(array_values($c), [$id]));
        if ($details) details_save($id, $category, $clean);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function listing_set_status(int $id, string $status, ?string $reason = null): void
{
    review_set('businesses', $id, $status, $reason);
}

/** The owner corrects a waiting or rejected business; it goes (back) to the queue. The old photo stays unless a new one is sent. */
function listing_resend(int $id, int $userId, array $data, array $file = []): void
{
    $q = db()->prepare("SELECT status, proof_photo FROM businesses WHERE id = ? AND owner_id = ? AND status IN ('pending','rejected')");
    $q->execute([$id, $userId]);
    $old = $q->fetch();
    if (!$old) throw new InvalidArgumentException(t('Only your own business that is waiting or not accepted can be sent again.'));
    details_version_check($id, $data);
    user_require_phone($userId);
    $c = listing_clean($data, array_values(array_unique(array_merge(['name', 'category', 'area', 'phone'],
        array_intersect(['address', 'lat', 'lng', 'hours', 'description'], array_keys($data))))));
    $c['phone_norm'] = normalize_phone($c['phone']);
    $dup = db()->prepare("SELECT 1 FROM businesses WHERE phone_norm = ? AND id <> ? AND status <> 'rejected'");
    $dup->execute([$c['phone_norm'], $id]);
    if ($dup->fetch()) throw new FieldException('phone', t('This phone number is already listed.'));
    $details = isset($data['details']) ? details_clean($c['category'], $data) : null;
    $photo = ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : store_proof_photo($file);
    if ($photo) $c['proof_photo'] = $photo;
    try {
        db()->prepare('UPDATE businesses SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($c)))
            . ", created_at = IF(status = 'rejected', NOW(), created_at), status = 'pending', reject_reason = NULL WHERE id = ?")->execute(array_merge(array_values($c), [$id]));
        if ($details !== null) listing_owner_details($id, $c['category'], $details);
    } catch (Throwable $e) {
        if ($photo) @unlink(PROOF_DIR . "/$photo");
        throw $e;
    }
    if ($photo && proof_name_ok((string)$old['proof_photo'])) @unlink(PROOF_DIR . '/' . $old['proof_photo']);
}

/** Shown when an added business's phone is already listed. Names of unreviewed submissions stay private. */
function duplicate_phone_message(array $dup): string
{
    if ($dup['status'] !== 'approved') return e(t('This phone number has already been submitted and is waiting for review.'));
    $msg = t('This number is already listed: {name}.', ['name' => '<strong>' . e($dup['name']) . '</strong>']);
    if ($dup['owner_id'] === null) $msg .= ' <a href="claim.php?id=' . (int)$dup['id'] . '">' . e(t('Claim it instead')) . '</a>';
    return $msg;
}

/** Validate, store the proof photo, insert; the photo is deleted again if the insert fails. */
function listing_submit(array $data, array $file, int $ownerId): int
{
    $c = listing_clean($data, ['name', 'category', 'area', 'phone']);
    if (isset($data['details'])) details_clean($c['category'], $data); // before the photo is stored
    user_require_phone($ownerId);
    $photo = store_proof_photo($file);
    try {
        return listing_create($data, $ownerId, $photo);
    } catch (Throwable $e) {
        @unlink(PROOF_DIR . '/' . $photo);
        throw $e;
    }
}

/** category => number of approved listings (categories with none are absent). */
function listing_category_counts(): array
{
    $rows = db()->query("SELECT category, COUNT(*) n FROM businesses WHERE status = 'approved' GROUP BY category")->fetchAll();
    return array_map('intval', array_column($rows, 'n', 'category'));
}

function listings_recent(int $limit = 6): array
{
    $q = db()->prepare("SELECT * FROM businesses WHERE status = 'approved' ORDER BY created_at DESC, id DESC LIMIT " . max(1, $limit));
    $q->execute();
    return $q->fetchAll();
}

/** Home search dropdown: up to 5 approved places as plain data (the page builds the list with textContent). */
function listing_suggest(string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    // name starts with it, then name contains it, then area/address matches; alphabetical within each
    $rank = function ($b) use ($q) {
        $p = mb_stripos($b['name'], $q);
        return $p === 0 ? 0 : ($p !== false ? 1 : 2);
    };
    $items = listing_search($q, null, 1, 50)['items'];
    usort($items, function ($a, $b) use ($rank) { return [$rank($a), $a['name']] <=> [$rank($b), $b['name']]; });
    return array_map(function ($b) {
        return ['name' => $b['name'], 'category' => category_label($b['category']), 'url' => 'business.php?id=' . (int)$b['id']];
    }, array_slice($items, 0, 5));
}
