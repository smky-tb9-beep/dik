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
