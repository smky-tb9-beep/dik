<?php
// Overture Maps places (open data, CDLA-Permissive-2.0) -> listings. bin/overture_extract.py writes the JSON,
// bin/import_overture.php loads it. Pure mapping here; the upsert is in listing_upsert_overture().

const OVERTURE_MIN_CONFIDENCE = 0.5;   // below this the rows are mostly junk (checked on the D.I. Khan extract)
const OVERTURE_SKIP = ['river', 'military_site'];   // not businesses; military sites are never listed

/** Overture basic_category + taxonomy primary -> our category key. */
function overture_category(?string $basic, ?string $primary): string
{
    $byPrimary = ['mobile_phone_store' => 'mobile', 'medical_school' => 'college', 'grocery_store' => 'grocery',
        'post_office' => 'government', 'car_rental_service' => 'transport', 'graphic_designer' => 'printing', 'event_photography_service' => 'printing',
        'architectural_designer' => 'property', 'solar_installation' => 'solar', 'wedding_planning' => 'hall'];
    if ($primary !== null && isset($byPrimary[$primary])) return $byPrimary[$primary];
    $map = [
        'doctor' => ['diagnostics_imaging_or_lab_service', 'health_care', 'medical_service', 'outpatient_care_facility',
            'physical_medicine_and_rehabilitation', 'specialized_medical_facility', 'surgery'],
        'hospital' => ['hospital'],
        'pharmacy' => ['pharmacy_and_drug_store'],
        'school' => ['place_of_learning', 'high_school', 'middle_school', 'education', 'educational_service', 'specialty_school', 'tutoring_service'],
        'college' => ['college_university', 'research_institute'],
        'bank' => ['bank_or_credit_union'],
        'restaurant' => ['restaurant', 'fast_food_restaurant', 'casual_eatery', 'cafe', 'coffee_shop', 'non_alcoholic_beverage_venue'],
        'grocery' => ['food_and_beverage_store', 'convenience_store', 'discount_store'],
        'clothing' => ['fashion_and_apparel_store'],
        'electronics' => ['electronics_store'],
        'hardware' => ['hardware_home_and_garden_store'],
        'beauty' => ['personal_or_beauty_service', 'wellness_service'],
        'mosque' => ['muslim_place_of_worship'],
        'government' => ['government_office', 'police_station', 'community_and_government'],
        'transport' => ['gas_station', 'airport', 'travel_service'],
        'vehicle' => ['auto_dealer', 'automotive_service', 'vehicle_dealer', 'vehicle_parts_store', 'vehicle_service'],
        'property' => ['building_or_construction_service', 'real_estate_service'],
        'printing' => ['printing_service'],
        'hall' => ['event_or_party_service'],
        'fitness' => ['amusement_park', 'gym', 'park', 'sports_and_recreation', 'stadium_arena'],
        'hotel' => ['hotel', 'lodging', 'resort'],
    ];
    foreach ($map as $cat => $basics) if (in_array($basic, $basics, true)) return $cat;
    return 'other';
}

/** Pure: extract rows -> listing rows. Drops low-confidence, skipped kinds and nameless rows. */
function overture_to_listings(array $places): array
{
    $rows = [];
    foreach ($places as $p) {
        $name = trim((string)($p['name'] ?? ''));
        if ($name === '' || (float)($p['confidence'] ?? 0) < OVERTURE_MIN_CONFIDENCE || in_array($p['basic_category'] ?? null, OVERTURE_SKIP, true)) continue;
        $addr = trim(preg_replace('/\s*(\\\\n|\n)+\s*/', ' ', (string)($p['address'] ?? '')));
        $phone = trim((string)(($p['phones'] ?? [])[0] ?? ''));
        $rows[] = [
            'overture_id' => (string)$p['id'],
            'name' => mb_substr($name, 0, 200),
            'category' => overture_category($p['basic_category'] ?? null, $p['taxonomy'] ?? null),
            'phone' => $phone !== '' ? mb_substr($phone, 0, 30) : null,
            'address' => $addr !== '' ? mb_substr($addr, 0, 255) : null,
            'lat' => isset($p['lat']) ? round((float)$p['lat'], 6) : null,
            'lng' => isset($p['lng']) ? round((float)$p['lng'], 6) : null,
        ];
    }
    return $rows;
}

function overture_name_key(string $name): string
{
    return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($name, 'UTF-8'));
}

/** Metres between two points (equirectangular; fine at city scale). */
function geo_distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $x = deg2rad($lng2 - $lng1) * cos(deg2rad(($lat1 + $lat2) / 2));
    $y = deg2rad($lat2 - $lat1);
    return sqrt($x * $x + $y * $y) * 6371000;
}

/**
 * inserted | updated | skipped (owned or edited since) | duplicate (already listed from another source:
 * same phone, or same name within 150 m / without a location). Imported rows go live.
 */
function listing_upsert_overture(array $row): string
{
    $norm = normalize_phone($row['phone']);
    $vals = [$row['name'], $row['category'], phone_tidy($row['phone']), $norm, $row['address'], $row['lat'], $row['lng']];
    $q = db()->prepare('SELECT id, source, owner_id FROM businesses WHERE overture_id = ?');
    $q->execute([$row['overture_id']]);
    $existing = $q->fetch();
    if ($existing) {
        if ($existing['source'] !== 'overture' || $existing['owner_id'] !== null) return 'skipped';
        db()->prepare('UPDATE businesses SET name=?, category=IF(id IN (SELECT business_id FROM listing_moves), category, ?), phone=?, phone_norm=?, address=?, lat=?, lng=? WHERE id=?')
            ->execute(array_merge($vals, [$existing['id']]));
        return 'updated';
    }
    if ($norm !== null) {
        $q = db()->prepare("SELECT 1 FROM businesses WHERE phone_norm = ? AND status <> 'rejected'");
        $q->execute([$norm]);
        if ($q->fetchColumn()) return 'duplicate';
    }
    $key = overture_name_key($row['name']);
    foreach (db()->query("SELECT name, lat, lng FROM businesses WHERE status <> 'rejected'") as $b) {
        if (overture_name_key($b['name']) !== $key) continue;
        if ($b['lat'] === null || $row['lat'] === null) return 'duplicate';
        if (geo_distance_m((float)$b['lat'], (float)$b['lng'], (float)$row['lat'], (float)$row['lng']) <= 150) return 'duplicate';
    }
    db()->prepare("INSERT INTO businesses (name, category, phone, phone_norm, address, lat, lng, overture_id, source, status)
        VALUES (?,?,?,?,?,?,?,?, 'overture', 'approved')")->execute(array_merge($vals, [$row['overture_id']]));
    return 'inserted';
}
