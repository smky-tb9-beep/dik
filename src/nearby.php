<?php
// D.I. Khan and the towns around it (Bhakkar, Kulachi, Paharpur). Beyond this, "near me" cannot mean our places.
const NEAR_RADIUS_KM = 60;

/** Pure: [lat, lng, null] inside the radius, [null, null, km] when far away, all null when unknown or invalid. */
function visitor_location(?float $lat, ?float $lng): array
{
    if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) return [null, null, null];
    $km = assistant_haversine_km($lat, $lng, DIK_LAT, DIK_LNG);
    return $km <= NEAR_RADIUS_KM ? [$lat, $lng, null] : [null, null, (int)round($km)];
}

/** Pure: does the question mean "near where I am"? Keep the words in step with getCoordsIfNeeded() in assistant.js. */
function asks_near(string $q): bool
{
    return (bool)preg_match('/(?<![\p{L}\p{N}])(?:near\w{0,3} me|around me|nearby|nearest|closest|qareeb|qarib|kareeb|nazdeek|mere paas|قریب|قریبی|نزدیک|نزدیکی|میرے پاس)(?![\p{L}\p{N}])/u', assistant_normalize($q));
}

function far_note(int $km): string
{
    return t('You are about {n} km from D.I. Khan. We only cover D.I. Khan, so these places are there, not near you.', ['n' => $km]);
}

/** One line to show above an answer, or null. $lat and $farKm come from visitor_location(); $listed: the answer lists places. */
function near_note(string $q, ?float $lat, ?int $farKm, bool $listed): ?string
{
    $near = asks_near($q);
    if ($farKm !== null) return $near || $listed ? far_note($farKm) : null;
    if ($near && $listed && $lat === null && assistant_detect_area($q) === null) {
        return t('I do not have your location, so these are not sorted by distance from you. Turn on location to see the nearest first.');
    }
    return null;
}
