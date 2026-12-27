<?php
function osm_query(): string
{
    $b = '(' . OSM_BBOX . ')';
    $parts = '';
    foreach (['amenity', 'shop', 'healthcare', 'office', 'craft'] as $k) $parts .= "nwr[\"name\"][\"$k\"]$b;";
    $parts .= "nwr[\"name\"][\"tourism\"~\"^(hotel|guest_house)$\"]$b;";
    return "[out:json][timeout:90];($parts);out center tags;";
}

function osm_fetch(): array
{
    $errors = [];
    foreach (['https://overpass-api.de/api/interpreter', 'https://overpass.kumi.systems/api/interpreter'] as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['data' => osm_query()]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_USERAGENT => 'DIS-directory-import/1.0',
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($code === 200 && is_array($json) && isset($json['elements'])) return $json;
        $errors[] = parse_url($url, PHP_URL_HOST) . " HTTP $code $err";
    }
    throw new RuntimeException('Overpass request failed: ' . implode('; ', $errors));
}

function osm_category(array $t): string
{
    $a = $t['amenity'] ?? '';
    $s = $t['shop'] ?? '';
    $is = function (string $v, array $list): bool { return in_array($v, $list, true); };
    if (isset($t['healthcare']) && !$is($a, ['hospital', 'pharmacy'])) return 'doctor';
    if ($is($a, ['doctors', 'clinic', 'dentist'])) return 'doctor';
    if ($a === 'hospital') return 'hospital';
    if ($a === 'pharmacy' || $s === 'chemist') return 'pharmacy';
    if ($a === 'school') return 'school';
    if ($is($a, ['college', 'university'])) return 'college';
    if ($a === 'bank') return 'bank';
    if ($is($a, ['restaurant', 'cafe', 'fast_food'])) return 'restaurant';
    if ($is($s, ['supermarket', 'convenience', 'general'])) return 'grocery';
    if ($is($s, ['clothes', 'tailor', 'fabric'])) return 'clothing';
    if ($s === 'mobile_phone') return 'mobile';
    if ($s === 'electronics') return 'electronics';
    if ($is($s, ['hardware', 'doityourself'])) return 'hardware';
    if ($is($s, ['beauty', 'hairdresser'])) return 'beauty';
    if ($a === 'place_of_worship') return 'mosque';
    if (($t['office'] ?? '') === 'government' || $is($a, ['townhall', 'police'])) return 'government';
    if ($is($a, ['bus_station', 'fuel'])) return 'transport';
    if (isset($t['shop']) && $is($s, ['car', 'car_repair', 'car_parts', 'motorcycle', 'motorcycle_repair', 'tyres'])) return 'vehicle';
    if ($s === 'travel_agency' || ($t['office'] ?? '') === 'travel_agent') return 'transport';
    if ($is($t['office'] ?? '', ['estate_agent', 'architect', 'construction_company'])) return 'property';
    if ($is($s, ['copyshop', 'photo', 'photo_studio']) || $is($t['craft'] ?? '', ['photographer', 'printer'])) return 'printing';
    if ($a === 'events_venue') return 'hall';
    if ($is($t['tourism'] ?? '', ['hotel', 'guest_house'])) return 'hotel';
    return 'other';
}

/** Pure: Overpass JSON -> listing rows. Elements without a name are dropped. */
function osm_to_listings(array $json): array
{
    $rows = [];
    foreach ($json['elements'] ?? [] as $el) {
        $t = $el['tags'] ?? [];
        $name = trim($t['name:en'] ?? $t['name'] ?? '');
        if ($name === '') continue;
        $addr = implode(', ', array_filter([$t['addr:street'] ?? null, $t['addr:city'] ?? null]));
        $rows[] = [
            'osm_id' => $el['type'] . '/' . $el['id'],
            'name' => mb_substr($name, 0, 200),
            'category' => osm_category($t),
            'phone' => isset($t['phone']) || isset($t['contact:phone']) ? trim(preg_split('/[;,]/', $t['phone'] ?? $t['contact:phone'])[0]) : null,
            'address' => $addr !== '' ? mb_substr($addr, 0, 255) : null,
            'lat' => $el['lat'] ?? $el['center']['lat'] ?? null,
            'lng' => $el['lon'] ?? $el['center']['lon'] ?? null,
            'hours' => isset($t['opening_hours']) ? mb_substr($t['opening_hours'], 0, 255) : null,
        ];
    }
    return $rows;
}
