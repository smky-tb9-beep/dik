<?php
/** Insert or refresh an OSM row; never touches rows that an owner has claimed or that came from elsewhere. */
function listing_upsert_osm(array $row): string
{
    $phone = $row['phone'] !== null ? mb_substr($row['phone'], 0, 30) : null;
    $vals = [$row['name'], $row['category'], $phone, normalize_phone($phone), $row['address'], $row['lat'], $row['lng'], $row['hours']];
    $q = db()->prepare('SELECT id, source, owner_id FROM businesses WHERE osm_id = ?');
    $q->execute([$row['osm_id']]);
    $existing = $q->fetch();
    if (!$existing) {
        db()->prepare("INSERT INTO businesses (name, category, phone, phone_norm, address, lat, lng, hours, osm_id, source, status)
            VALUES (?,?,?,?,?,?,?,?,?, 'osm', 'approved')")->execute(array_merge($vals, [$row['osm_id']]));
        return 'inserted';
    }
    if ($existing['source'] !== 'osm' || $existing['owner_id'] !== null) return 'skipped';
    db()->prepare('UPDATE businesses SET name=?, category=?, phone=?, phone_norm=?, address=?, lat=?, lng=?, hours=? WHERE id=?')
        ->execute(array_merge($vals, [$existing['id']]));
    return 'updated';
}

function listing_search(?string $q, ?string $category, int $page = 1, int $perPage = 20): array
{
    $where = ["status = 'approved'"];
    $args = [];
    $q = trim((string)$q);
    if ($q !== '') {
        $like = '%' . addcslashes($q, '\\%_') . '%';
        $where[] = '(name LIKE ? OR area LIKE ? OR address LIKE ?)';
        array_push($args, $like, $like, $like);
    }
    if ($category !== null && isset(CATEGORIES[$category])) {
        $where[] = 'category = ?';
        $args[] = $category;
    }
    $sqlWhere = implode(' AND ', $where);
    $count = db()->prepare("SELECT COUNT(*) FROM businesses WHERE $sqlWhere");
    $count->execute($args);
    $offset = (max(1, $page) - 1) * $perPage;
    $items = db()->prepare("SELECT * FROM businesses WHERE $sqlWhere ORDER BY name, id LIMIT $perPage OFFSET $offset");
    $items->execute($args);
    return ['items' => $items->fetchAll(), 'total' => (int)$count->fetchColumn()];
}

function listing_get(int $id): ?array
{
    $q = db()->prepare("SELECT * FROM businesses WHERE id = ? AND status = 'approved'");
    $q->execute([$id]);
    return $q->fetch() ?: null;
}
