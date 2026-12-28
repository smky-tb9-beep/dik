<?php
/** Lower-case, unify Arabic letter forms to Urdu, drop diacritics/tatweel and punctuation (keeps + and - for blood groups). */
function assistant_normalize(string $q): string
{
    $q = mb_strtolower($q, 'UTF-8');
    $q = str_replace("\u{0627}\u{0653}", 'آ', $q);                                // alef + combining madda -> آ (before diacritics go)
    $q = strtr($q, ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ه' => 'ہ', 'ة' => 'ہ', 'ۀ' => 'ہ', 'أ' => 'ا', 'إ' => 'ا']);
    $q = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $q);          // harakat, superscript alef, tatweel
    $q = preg_replace('/[^\p{L}\p{N}\s+\-]/u', ' ', $q);                         // punctuation incl. ؟ ۔ ،
    return trim(preg_replace('/\s+/u', ' ', $q));
}

/** Does $phrase occur in $text as whole word(s)? Unicode-aware (no \b, which fails for Urdu). */
function assistant_has(string $text, string $phrase): bool
{
    return (bool)preg_match('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/u', $text);
}

function assistant_remove(string $text, string $phrase): string
{
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/u', ' ', $text)));
}

/** First synonym (longest phrases first) from $words found in $text, or null. */
function assistant_find(string $text, array $words): ?string
{
    usort($words, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); });
    foreach ($words as $w) {
        if (assistant_has($text, $w)) return $w;
    }
    return null;
}

/**
 * Pure: question -> ['intent', 'category', 'specialty', 'blood_group', 'item', 'terms'].
 * intent: listings | donors | mandi | prayer | calendar | weather | jobs | notices | unknown.
 * fiqh: hanafi | jafaria | ahle_hadith | null. days: Islamic day keys ("month-day") asked about.
 */
const FORECAST_WORDS = 'tomorrow|forecast|week|tonight|kal|parson|کل|پرسوں|ہفتے';

function assistant_parse(string $q, bool $calendar = true): array
{
    $lex = assistant_lexicon();
    $text = assistant_alias(assistant_normalize($q));
    $out = ['intent' => 'unknown', 'category' => null, 'specialty' => null, 'alt_category' => null, 'blood_group' => null, 'item' => null, 'whole' => false, 'terms' => '', 'fiqh' => null, 'days' => [], 'also_calendar' => false];

    $specialty = specialty_find($text); // before mandi items: "sugar ka doctor" is not about sugar

    // Blood group candidate: "o+", "b-ve", "ab +", "a positive", or Urdu "او پازیٹو". Accepted further down
    // only with a donor word or when no business category was asked for ("a+ grade school" is a school).
    $group = null;
    if (preg_match('/(?<![\p{L}])(ab|a|b|o)\s*(\+|-)(?:ve)?(?![\p{L}])|(?<![\p{L}])(ab|a|b|o)\s+(positive|pos|negative|neg)(?![\p{L}])/u', $text, $m)) {
        $letter = $m[1] !== '' ? $m[1] : $m[3];
        $sign = ($m[2] ?? '') !== '' ? $m[2] : (in_array($m[4], ['positive', 'pos'], true) ? '+' : '-');
        $group = strtoupper($letter) . (in_array($sign, ['+', 'positive', 'pos'], true) ? '+' : '-');
        $text = trim(str_replace($m[0], ' ', $text));
    } else {
        foreach ($lex['blood_signs'] as $signWord => $sign) {
            foreach ($lex['blood_letters'] as $letterWord => $letter) {
                $phrase = $letterWord . ' ' . $signWord;
                if (assistant_has($text, $phrase)) {
                    $group = $letter . $sign;
                    $text = assistant_remove($text, $phrase);
                    break 2;
                }
            }
        }
    }

    $hit = function (string $key) use (&$text, $lex): bool {
        $w = assistant_find($text, $lex[$key]);
        if ($w === null) return false;
        $text = assistant_remove($text, $w);
        return true;
    };

    // Islamic days before mandi items: "bakra eid" is Eid ul-Adha, not mutton. Longest phrase first, every match.
    $days = [];
    while ($calendar) {
        $best = null;
        foreach ($lex['calendar_days'] as $keys => $syn) {
            $w = assistant_find($text, $syn);
            if ($w !== null && ($best === null || mb_strlen($w) > mb_strlen($best[1]))) $best = [$keys, $w];
        }
        if ($best === null) break;
        $days = array_merge($days, explode(',', $best[0]));
        $text = assistant_remove($text, $best[1]);
    }
    $out['days'] = array_values(array_unique($days));
    $calWord = $calendar && $hit('calendar');
    foreach ($lex['fiqh'] as $fiqh => $syn) {   // kept in the text: "shia masjid" is still a search
        if (assistant_find($text, $syn) !== null) { $out['fiqh'] = $fiqh; break; }
    }

    $donorWord = $hit('donors');
    $item = null;
    foreach ($lex['items'] as $name => $syn) {
        while (($w = assistant_find($text, $syn)) !== null) {
            $item = $item ?? $name;
            $text = assistant_remove($text, $w);
        }
    }
    $out['whole'] = assistant_find($text, $lex['whole']) !== null;
    $priceWord = $hit('mandi');
    // Fuzzy fallback for minor English/Roman Urdu typos in mandi items when asking about rates (e.g. "pottatoes rate")
    if ($item === null && $priceWord) {
        foreach (explode(' ', $text) as $tok) {
            if (!preg_match('/^[a-z]{5,}$/', $tok) || in_array($tok, $lex['stop'], true)) continue;
            foreach ($lex['items'] as $name => $syn) {
                foreach ($syn as $w) {
                    if (preg_match('/^[a-z]{5,}$/', $w) && levenshtein($tok, $w) <= 2) {
                        $item = $name;
                        $text = assistant_remove($text, $tok);
                        break 3;
                    }
                }
            }
        }
    }
    $prayer = $hit('prayer');
    $weather = $hit('weather');
    $jobs = $hit('jobs');
    $notices = $hit('notices');

    // category: longest synonym across all categories wins ("medical store" beats "store")
    $best = null;
    foreach ($lex['categories'] as $cat => $syn) {
        foreach ($syn as $w) {
            $cands = [$w];
            if (!preg_match('/\p{Arabic}/u', $w)) array_push($cands, $w . 's', preg_replace('/y$/', 'ies', $w)); // English/Roman plurals: shops, pharmacies
            foreach ($cands as $c) {
                if (assistant_has($text, $c) && ($best === null || mb_strlen($c) > mb_strlen($best[1]))) $best = [$cat, $c];
            }
        }
    }
    // "cardiologist", "skin specialist": a doctor without the word doctor
    if (!$best && $specialty !== null && (specialty_is_title($text) || assistant_find($text, ['dard', 'pain', 'takleef', 'درد', 'تکلیف']) !== null)) $best = ['doctor', ''];
    // Fuzzy typo fallback for English/Roman Urdu categories (e.g. "hospitl", "farmecy", "doctr", "resturant")
    if (!$best) {
        foreach (explode(' ', $text) as $tok) {
            if (!preg_match('/^[a-z]{5,}$/', $tok) || in_array($tok, $lex['stop'], true)) continue;
            $maxDist = strlen($tok) >= 7 ? 2 : 1;
            foreach ($lex['categories'] as $cat => $syn) {
                foreach ($syn as $w) {
                    if (!preg_match('/^[a-z]{5,}$/', $w)) continue;
                    $d = levenshtein($tok, $w);
                    if ($d > 0 && $d <= $maxDist && ($best === null || $d < $best[2])) {
                        $best = [$cat, $tok, $d];
                    }
                }
            }
        }
    }
    if ($best && assistant_find($text, CATEGORY_NOT[$best[0]] ?? []) !== null && !($best[0] === 'vehicle' && assistant_find($text, CAR_WORDS) !== null)) $best = null;
    if ($best) {
        $out['category'] = $best[0];
        if ($best[1] !== '') $text = assistant_remove($text, $best[1]);
        if ($specialty !== null && in_array($best[0], ['doctor', 'hospital'], true)) {
            $out['specialty'] = $specialty;
            $text = specialty_strip($text, $specialty);
        }
        foreach ($lex['categories'] as $cat => $syn) {   // "pharmacy and doctor": offer the second one, don't search for it
            if ($cat === $best[0]) continue;
            $w = assistant_find($text, $syn);
            if ($w !== null) {
                $out['alt_category'] = $cat;
                $text = assistant_remove($text, $w);
                break;
            }
        }
    }

    // what is left (minus stop words and stray +/-) becomes free search terms, e.g. an area or a name
    $words = array_filter(explode(' ', $text), function ($w) use ($lex) {
        return $w !== '' && !in_array($w, $lex['stop'], true) && !preg_match('/^[+\-]+$/', $w);
    });
    $out['terms'] = implode(' ', $words);

    if ($group !== null && ($donorWord || $out['category'] === null)) $out['blood_group'] = $group;
    $cat = $out['category'];
    if ($out['blood_group'] !== null || ($donorWord && $cat === null)) $out['intent'] = 'donors';
    // food words mean mandi only alone or with a price word: "chicken restaurant" is a restaurant search
    elseif (($item !== null || $priceWord) && ($cat === null || ($item !== null && $priceWord))) $out['intent'] = 'mandi';
    elseif ($prayer) { $out['intent'] = 'prayer'; $out['also_calendar'] = (bool)($days || $calWord); }
    elseif ($weather) $out['intent'] = trim(preg_replace('/(?<!\p{L})(?:' . FORECAST_WORDS . '|it|will|be|going|hogi|hoga|kaisa|kaisi|رہے|کیسی|گا|گی)(?!\p{L})/u', '', $out['terms'])) === '' ? 'weather' : 'unknown'; // "weather in UK": we only know ours
    elseif ($jobs) $out['intent'] = 'jobs';
    elseif ($notices) $out['intent'] = 'notices';
    elseif (($days || $calWord) && $out['category'] === null && $out['terms'] === '') $out['intent'] = 'calendar';
    elseif ($out['category'] !== null || $out['terms'] !== '') $out['intent'] = 'listings';
    $out['item'] = $item;
    // not a calendar question after all: parse again keeping those words for listings, so "chand medical store" still searches "chand"
    if ($calendar && $out['intent'] === 'listings' && ($days || $calWord)) return assistant_parse($q, false);
    return $out;
}

/** One listing row inside an answer bubble. The category is left out when it is the one asked for. */
function assistant_card(array $b, ?string $asked = null): string
{
    $tel = $b['phone'] ? preg_replace('/[^\d+]/', '', $b['phone']) : null;
    $wa = whatsapp_url($b['phone'] ?? null);
    $dir = (isset($b['lat'], $b['lng']) && $b['lat'] !== null && $b['lng'] !== null)
        ? directions_url((float)$b['lat'], (float)$b['lng'])
        : null;
    $end = '';
    if ($dir) {
        $end .= '<a class="btn secondary sm" target="_blank" rel="noopener" href="' . e($dir) . '" aria-label="' . e(t('Directions to {name}', ['name' => $b['name']])) . '">' . icon('map-pin') . '</a>';
    }
    if ($wa) {
        $end .= '<a class="btn secondary sm" target="_blank" rel="noopener" href="' . e($wa) . '" aria-label="' . e(t('WhatsApp {name}', ['name' => $b['name']])) . '">' . icon('message-circle') . '</a>';
    }
    if ($tel) {
        $end .= '<a class="btn secondary sm" href="tel:' . e($tel) . '" aria-label="' . e(t('Call {name}', ['name' => $b['name']])) . '">' . icon('phone') . '</a>';
    }
    $dist = (isset($b['distance_km']) && $b['distance_km'] !== null)
        ? '<span dir="ltr">' . e(number_format((float)$b['distance_km'], 1)) . ' km</span>'
        : '';
    $tags = details_tags($b, details_for([$b['id']])[$b['id']] ?? [], 3);
    return '<li class="row" data-biz-id="' . (int)$b['id'] . '">'
        . '<span class="ic ' . category_class($b['category']) . '">' . category_icon($b['category']) . '</span>'
        . '<span class="main"><a href="business.php?id=' . (int)$b['id'] . '">' . e($b['name']) . '</a>'
        . '<span class="meta">' . ($b['category'] !== $asked ? '<span>' . e(category_label($b['category'])) . '</span>' : '')
        . (($b['area'] || $b['address']) ? '<span>' . e($b['area'] ?: $b['address']) . '</span>' : '')
        . $dist . '</span>' . details_tags_html($tags, $tags ? details_checked_line($b + ['checked_at' => null, 'checked_how' => null]) : null) . '</span>'
        . ($end !== '' ? '<span class="end">' . $end . '</span>' : '')
        . '</li>';
}

/** Pure: great-circle distance in km between two lat/lng coordinates. */
function assistant_haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 6371.0 * 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
}

/** Attaches distance_km to listing cards from live GPS, a landmark mentioned in $q, or D.I. Khan center. */
function assistant_attach_distances(array $cards, string $q = '', ?float $lat = null, ?float $lng = null): array
{
    if (!$cards) return [];
    $origin = null;
    if ($lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180) {
        $origin = ['lat' => $lat, 'lng' => $lng];
    } elseif ($q !== '' && ($geo = assistant_resolve_place($q)) !== null) {
        $origin = $geo;
    } else {
        $origin = ['lat' => DIK_LAT, 'lng' => DIK_LNG];
    }
    foreach ($cards as &$b) {
        if (!isset($b['distance_km']) && isset($b['lat'], $b['lng']) && $b['lat'] !== null && $b['lng'] !== null) {
            $b['distance_km'] = round(assistant_haversine_km($origin['lat'], $origin['lng'], (float)$b['lat'], (float)$b['lng']), 1);
        }
    }
    return $cards;
}

/**
 * Resolves a D.I. Khan area/landmark string to ['lat' => float, 'lng' => float] using built-in
 * landmarks first, then any approved listing with coordinates that mentions those terms.
 */
function assistant_resolve_place(string $terms): ?array
{
    static $landmarks = [
        'saddar' => [31.8344, 70.9097], 'sadar' => [31.8344, 70.9097], 'صدر' => [31.8344, 70.9097],
        'fowara' => [31.8338, 70.9107], 'fawara' => [31.8338, 70.9107], 'فوارہ' => [31.8338, 70.9107],
        'topanwala' => [31.8313, 70.9055], 'توپانوالہ' => [31.8313, 70.9055],
        'chota bazar' => [31.8284, 70.9047], 'chota bazaar' => [31.8284, 70.9047], 'چھوٹا بازار' => [31.8284, 70.9047],
        'circular road' => [31.8315, 70.9080], 'sarkular' => [31.8315, 70.9080], 'سرکلر روڈ' => [31.8315, 70.9080],
        'cantt' => [31.8165, 70.9085], 'cantonment' => [31.8165, 70.9085], 'کینٹ' => [31.8165, 70.9085],
        'tank adda' => [31.8345, 70.8920], 'ٹانک اڈہ' => [31.8345, 70.8920],
        'bannu adda' => [31.8425, 70.8980], 'بنوں اڈہ' => [31.8425, 70.8980],
        'qureshi more' => [31.8195, 70.8875], 'qureshi mor' => [31.8195, 70.8875], 'قریشی موڑ' => [31.8195, 70.8875],
        'gomal university' => [31.7206, 70.8220], 'گومل یونیورسٹی' => [31.7206, 70.8220],
        'dhq' => [31.8255, 70.9050],
        'kachehri' => [31.8240, 70.9095], 'kacheri' => [31.8240, 70.9095], 'کچہری' => [31.8240, 70.9095],
        'commissionery' => [31.8260, 70.9110], 'کمشنری' => [31.8260, 70.9110],
    ];
    $norm = assistant_normalize($terms);
    if ($norm === '') return null;
    foreach ($landmarks as $k => [$lat, $lng]) {
        if (assistant_has($norm, $k)) return ['lat' => $lat, 'lng' => $lng];
    }
    // Fuzzy typo fallback for ASCII landmarks (e.g. "sadarr", "fawra", "topnwala", "kacheri")
    foreach (explode(' ', $norm) as $tok) {
        if (!preg_match('/^[a-z]{5,}$/', $tok)) continue;
        $maxDist = strlen($tok) >= 7 ? 2 : 1;
        foreach ($landmarks as $k => [$lat, $lng]) {
            if (preg_match('/^[a-z]{5,}$/', $k) && levenshtein($tok, $k) <= $maxDist) {
                return ['lat' => $lat, 'lng' => $lng];
            }
        }
    }
    // Dynamic fallback: look up any approved listing with coordinates mentioning this place
    $generic = ['market', 'bazar', 'bazaar', 'road', 'chowk', 'gate', 'plaza', 'colony', 'town', 'city', 'center', 'centre'];
    $words = array_values(array_filter(explode(' ', $norm), function ($w) use ($generic) {
        return mb_strlen($w) >= 3 && !in_array($w, $generic, true);
    }));
    if (!$words) return null;
    $like = '%' . addcslashes($words[0], '\\%_') . '%';
    $st = db()->prepare("SELECT lat, lng FROM businesses WHERE status = 'approved' AND lat IS NOT NULL AND lng IS NOT NULL
        AND (area LIKE ? OR address LIKE ? OR name LIKE ?) LIMIT 5");
    $st->execute([$like, $like, $like]);
    $rows = $st->fetchAll();
    if (!$rows) return null;
    $lat = array_sum(array_column($rows, 'lat')) / count($rows);
    $lng = array_sum(array_column($rows, 'lng')) / count($rows);
    return ['lat' => round($lat, 6), 'lng' => round($lng, 6)];
}

function assistant_more(string $href, string $label): string
{
    return '<p class="a-more"><a href="' . e($href) . '">' . e($label) . '</a></p>';
}

/** Splits a compound question on "and / also / aur / اور / ، / ? / ;" into up to 6 clauses. */
function assistant_split_clauses(string $q): array
{
    $parts = preg_split('/\s+(?:and|also|plus|aur|اور)\s+|[,،;?؟\r\n]+/u', trim($q));
    $out = [];
    foreach ($parts ?: [] as $p) {
        $p = trim($p);
        if (mb_strlen($p) >= 3) $out[] = $p;
    }
    return array_slice($out, 0, 6);
}

/**
 * Pure: checks whether a listing's hours string (e.g. "24/7", "8am-9pm", "09:00-21:00") is open at $nowTs.
 * Returns true (open), false (closed), or null (unknown/unparseable).
 */
function assistant_is_open_now(?string $hours, ?int $nowTs = null): ?bool
{
    $h = strtolower(trim((string)$hours));
    if ($h === '') return null;
    $ts = $nowTs ?? time();
    if ($parts = hours_parse($h)) {
        $now = (int)date('G', $ts) * 60 + (int)date('i', $ts);
        $today = (int)date('N', $ts) - 1;
        foreach ($parts as [$from, $to, $open, $close]) {
            $on = function (int $day) use ($from, $to): bool { return $from <= $to ? $day >= $from && $day <= $to : $day >= $from || $day <= $to; };
            if ($open < $close ? $on($today) && $now >= $open && $now <= $close
                : ($on($today) && $now >= $open) || ($on(($today + 6) % 7) && $now <= $close)) return true; // past midnight belongs to the day before
        }
        return false;
    }
    if (preg_match('/\b24\s*\/\s*7\b|\b24\s*hours?\b|\bopen\s*24\b/i', $h)) return true;
    if (!preg_match('/(\d{1,2})(?::(\d{2}))?\s*(am|pm)?\s*(?:-|to|–|—)\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)?/i', $h, $m)) {
        return null;
    }
    $toMin = function (int $hr, int $min, ?string $ampm): int {
        if ($ampm === 'pm' && $hr < 12) $hr += 12;
        if ($ampm === 'am' && $hr === 12) $hr = 0;
        return $hr * 60 + $min;
    };
    $start = $toMin((int)$m[1], (int)($m[2] ?: 0), $m[3] !== '' ? strtolower($m[3]) : null);
    $end = $toMin((int)$m[4], (int)($m[5] ?: 0), ($m[6] ?? '') !== '' ? strtolower($m[6]) : null);
    $cur = (int)date('G', $ts) * 60 + (int)date('i', $ts);
    if ($end >= $start) return $cur >= $start && $cur <= $end;
    return $cur >= $start || $cur <= $end; // crosses midnight
}

/**
 * Pure: detects a known D.I. Khan area/landmark label mentioned in $q (for contextual follow-up chips).
 */
function assistant_detect_area(string $q, string $lang = 'en'): ?string
{
    $norm = assistant_normalize($q);
    static $areas = [
        'saddar' => ['en' => 'Saddar', 'ur' => 'صدر', 'keys' => ['saddar', 'sadar', 'صدر']],
        'circular' => ['en' => 'Circular Road', 'ur' => 'سرکلر روڈ', 'keys' => ['circular road', 'circular', 'sarkular', 'سرکلر روڈ']],
        'cantt' => ['en' => 'Cantt', 'ur' => 'کینٹ', 'keys' => ['cantt', 'cantonment', 'کینٹ']],
        'topanwala' => ['en' => 'Topanwala', 'ur' => 'توپانوالہ', 'keys' => ['topanwala', 'توپانوالہ']],
        'chota' => ['en' => 'Chota Bazar', 'ur' => 'چھوٹا بازار', 'keys' => ['chota bazar', 'chota bazaar', 'چھوٹا بازار']],
        'fowara' => ['en' => 'Fowara Chowk', 'ur' => 'فوارہ چوک', 'keys' => ['fowara', 'fawara', 'فوارہ']],
        'kachehri' => ['en' => 'Kachehri', 'ur' => 'کچہری', 'keys' => ['kachehri', 'kacheri', 'کچہری']],
        'qureshi' => ['en' => 'Qureshi More', 'ur' => 'قریشی موڑ', 'keys' => ['qureshi more', 'qureshi mor', 'قریشی موڑ']],
    ];
    foreach ($areas as $a) {
        foreach ($a['keys'] as $k) {
            if (assistant_has($norm, $k)) return $lang === 'ur' ? $a['ur'] : $a['en'];
        }
    }
    return null;
}

/**
 * Pure: 3 topic- and area-aware follow-up chip suggestions based on the user's question, intent, category,
 * matched business cards, and detected language.
 */
function assistant_followups(string $intent, ?string $category = null, string $lang = 'en', string $q = '', array $cards = []): array
{
    $norm = assistant_normalize($q);
    $area = assistant_detect_area($q, $lang);
    if ($category === null && !empty($cards[0]['category'])) $category = $cards[0]['category'];
    if ($category === null && $q !== '') $category = assistant_parse($q)['category'];

    // 1. Food & dining queries (e.g. "should i go to saddar for buying food")
    if ($category === 'restaurant' || preg_match('/\b(food|khana|eat|dinner|lunch|breakfast|biryani|fast food|cafe|restaurant|dhaba)\b|کھانا|ریسٹورنٹ/iu', $norm)) {
        if ($lang === 'ur') {
            return $area
                ? ["$area میں ریسٹورنٹ", "$area میں کریانہ", 'کھلے ریسٹورنٹ']
                : ['سرکلر روڈ پر ریسٹورنٹ', 'صدر میں ریسٹورنٹ', 'قریبی کریانہ'];
        }
        if ($lang === 'roman_ur') {
            return $area
                ? ["$area mein restaurant", "$area mein grocery", 'restaurants open now']
                : ['Circular Road par restaurant', 'Saddar mein restaurant', 'grocery store near me'];
        }
        return $area
            ? ["Restaurants in $area", "Grocery stores in $area", 'Restaurants open now']
            : ['Restaurants on Circular Road', 'Restaurants in Saddar', 'Restaurants open now'];
    }

    // 2. Shopping / grocery / clothing / mobile / electronics
    if (in_array($category, ['grocery', 'clothing', 'mobile', 'electronics', 'hardware', 'beauty'], true)) {
        if ($lang === 'ur') {
            return $area
                ? ["$area میں کریانہ", "$area میں کپڑے", "$area میں بینک"]
                : ['صدر میں کریانہ', 'چھوٹا بازار میں کپڑے', 'قریبی بینک'];
        }
        return $area
            ? ["Grocery stores in $area", "Clothing shops in $area", "Banks in $area"]
            : ['Grocery stores in Saddar', 'Clothing shops in Chota Bazar', 'Mobile shops in DI Khan'];
    }

    // 3. Health / medical / donors
    if ($intent === 'donors' || in_array($category, ['pharmacy', 'doctor', 'hospital'], true)) {
        if ($lang === 'ur') {
            return $area ? ["$area میں ہسپتال", "$area میں فارمیسی", 'ایمرجنسی نمبرز'] : ['قریبی ہسپتال', 'O+ خون', 'ایمرجنسی نمبرز'];
        }
        if ($lang === 'roman_ur') {
            return $area ? ["$area mein hospital", "$area mein pharmacy", 'emergency numbers in DI Khan'] : ['sadar mein hospital', 'O+ khoon donor', 'emergency numbers in DI Khan'];
        }
        return $area ? ["Hospital in $area", "Pharmacy in $area", 'Emergency numbers in DI Khan'] : ['Hospital in Saddar', 'O+ blood donor', 'Emergency numbers in DI Khan'];
    }

    // 4. Civic / government procedures (domicile, CNIC, passport, license, birth certificate)
    if (preg_match('/\b(domicile|cnic|nadra|passport|license|birth|pesco|bill|office)\b|ڈومیسائل|شناختی|پاسپورٹ|لائسنس/iu', $norm)) {
        if ($lang === 'ur') return ['ڈی آئی خان میں ڈومیسائل کیسے بنوائیں؟', 'شناختی کارڈ کی تجدید کیسے کروائیں؟', 'ڈرائیونگ لائسنس کیسے بنوائیں؟'];
        if ($lang === 'roman_ur') return ['domicile banwane ka tarika', 'CNIC renew karwane ka tarika', 'passport banwane ka tarika'];
        return ['How to apply for domicile in DI Khan?', 'How to renew CNIC in DI Khan?', 'How to get a driving license in DI Khan?'];
    }

    // 5. Tourism / landmarks / nearby districts (Bhakkar, places to visit)
    if (preg_match('/\b(visit|tourist|landmark|fort|barrage|bhakkar|hotel|travel)\b|سیر|مقامات/iu', $norm) || $category === 'hotel') {
        if ($lang === 'ur') return ['ڈی آئی خان کے مشہور مقامات', 'ہوٹل ڈی آئی خان', 'موسم کیسا ہے'];
        return ['Best places to visit in DI Khan', 'Hotels in DI Khan', 'Restaurants in Saddar'];
    }

    // 5b. Roads, traffic, closures, and utility alerts
    if (preg_match('/\b(road|roads|traffic|closed|blocked|block|route|bridge|highway|diversion|load shedding|loadshedding|bijli)\b|سڑک|راستہ|ٹریفک|پل|بند/iu', $norm)) {
        if ($lang === 'ur') return ['تازہ اعلانات', 'موسم کیسا ہے', 'ایمرجنسی نمبرز'];
        if ($lang === 'roman_ur') return ['latest notices', 'mausam kaisa hai', 'emergency numbers in DI Khan'];
        return ['Latest notices', 'Weather today', 'Emergency numbers in DI Khan'];
    }

    // 6. Mandi, prayer, calendar, weather, jobs, notices
    if ($intent === 'mandi') {
        return $lang === 'ur' ? ['ٹماٹر کی قیمت', 'آٹا کا ریٹ', 'چینی کی قیمت']
            : ($lang === 'roman_ur' ? ['tamatar ka rate', 'aata ka rate', 'cheeni ki qeemat'] : ['Tomato price', 'Onion price', 'Wheat flour price']);
    }
    if ($intent === 'prayer') {
        return $lang === 'ur' ? ['اسلامی تاریخ', 'عید کب ہے', 'موسم کیسا ہے']
            : ($lang === 'roman_ur' ? ['islami tareekh', 'eid kab hai', 'mausam kaisa hai'] : ['Islamic date', 'When is Eid', 'Weather today']);
    }
    if ($intent === 'calendar') return $lang === 'ur' ? ['نماز کا وقت', 'موسم کیسا ہے', 'تازہ اعلانات'] : ['Next prayer', 'Weather today', 'Latest notices'];
    if ($intent === 'weather') return $lang === 'ur' ? ['نماز کا وقت', 'صدر میں ریسٹورنٹ', 'تازہ اعلانات'] : ['Next prayer', 'Best restaurant in Saddar', 'Latest notices'];
    if ($intent === 'jobs' || $intent === 'notices') return ['Latest jobs', 'Latest notices', 'Next prayer'];

    // 7. Area-aware fallback if a landmark/area was mentioned
    if ($area) {
        return $lang === 'ur'
            ? ["$area میں ریسٹورنٹ", "$area میں فارمیسی", "$area میں ہسپتال"]
            : ["Restaurants in $area", "Pharmacy in $area", "Hospital in $area"];
    }
    return $lang === 'ur'
        ? ['صدر میں فارمیسی', 'نماز کا وقت', 'موسم کیسا ہے']
        : ($lang === 'roman_ur' ? ['sadar mein pharmacy', 'namaz ka waqt', 'domicile banwane ka tarika'] : ['Best places to visit in DI Khan', 'Pharmacy in Saddar', 'Next prayer']);
}

/**
 * Answers a question (or a multi-part question combining several intents) from our own data.
 * Returns ['intent', 'category', 'understood' => bool, 'html', 'unanswered' => string[] (optional)].
 * html is built only from escaped values; $user decides whether donor phones are shown.
 * Optional $lat/$lng enable live GPS "near me" distance sorting.
 */
/** True when $q contains the full name of a listing: "Quetta Chai Cafe" is a cafe here, not a question about Quetta. */
function assistant_names_listing(string $q): bool
{
    $norm = assistant_normalize($q);
    foreach (db()->query("SELECT name FROM businesses WHERE status = 'approved'")->fetchAll(PDO::FETCH_COLUMN) as $name) {
        $name = assistant_normalize($name);
        if (strpos($name, ' ') !== false && assistant_has($norm, $name)) return true;
    }
    return false;
}

function assistant_answer(string $q, ?array $user, bool $allowMulti = true, ?float $lat = null, ?float $lng = null): array
{
    $town = town_questions($q);
    if ($allowMulti && ($urgent = urgent_kind($q)) !== null) {
        $html = urgent_html($urgent, ai_detect_lang($q));
        if ($urgent === 'medical' && $lat !== null && $lng !== null) { // only with a real location: a far hospital wastes time
            $html .= '<ul class="list">' . implode('', array_map(function ($b) { return assistant_card($b, 'hospital'); }, listing_search(null, 'hospital', 1, 3, $lat, $lng)['items'])) . '</ul>';
        }
        return ['intent' => 'urgent', 'category' => null, 'understood' => true, 'html' => $html];
    }
    if ($allowMulti && !$town && function_exists('ai_scope_refusal') && ($refusal = ai_scope_refusal($q)) !== null && !assistant_names_listing($q)) {
        return ['intent' => 'out_of_scope', 'category' => null, 'understood' => true, 'html' => '<p dir="auto">' . e($refusal) . '</p>'];
    }
    if ($allowMulti) {
        $pinSt = db()->prepare('SELECT answer FROM ai_answers WHERE q_hash = ? AND pinned = 1');
        $pinSt->execute([hash('sha256', assistant_normalize(ai_scrub($q)))]);
        if (($pinAns = $pinSt->fetchColumn()) !== false) {
            ai_count('reused');
            return ['intent' => 'faq', 'category' => null, 'understood' => true, 'html' => '<p dir="auto">' . nl2br(e($pinAns)) . '</p>'];
        }
    }
    if ($town) {
        $answers = array_map('town_answer', $town);
        return ['html' => implode('', array_column($answers, 'html'))] + $answers[0];
    }
    if ($allowMulti && ($intro = shop_intro($q, $lat, $lng)) !== null) return $intro;
    // before the listing search, which would answer "hi" with 50 places
    if ($allowMulti && ($small = ai_small_talk($q)) !== null) {
        return ['intent' => 'greeting', 'category' => null, 'understood' => true, 'html' => '<p dir="auto">' . e($small) . '</p>'];
    }
    if ($allowMulti) {
        $clauses = assistant_split_clauses($q);
        // "pharmacy, bank and passport": leave it to the multi-part answer below
        $others = count($clauses) < 2 ? [] : array_filter($clauses, function ($c) {
            $cp = assistant_parse($c);
            return faq_answer($c) === null && ($cp['category'] !== null || in_array($cp['intent'], ['donors', 'mandi', 'prayer', 'weather', 'jobs'], true));
        });
        if (!$others && ($faq = faq_answer($q)) !== null) {
            return ['intent' => 'faq', 'category' => null, 'understood' => true, 'html' => '<p dir="auto">' . nl2br(e($faq)) . '</p>'];
        }
        if (count($clauses) >= 2) {
            $parts = [];
            $seenIntents = [];
            $leftover = [];
            $area = assistant_detect_area($q);
            foreach ($clauses as $c) {
                $cp = assistant_parse($c);
                if ($cp['intent'] === 'unknown') {
                    if (function_exists('ai_content_words') && ai_content_words($c)) $leftover[] = $c;
                    continue;
                }
                $sig = $cp['intent'] . ':' . ($cp['category'] ?? '') . ':' . ($cp['item'] ?? '') . ':' . ($cp['blood_group'] ?? '');
                if (isset($seenIntents[$sig])) continue;
                // "pharmacy and doctor in saddar": the area counts for both
                $withArea = $area !== null && $cp['intent'] === 'listings' && $cp['terms'] === '' ? "$c $area" : $c;
                $sub = assistant_answer($withArea, $user, false, $lat, $lng);
                if ($sub['understood']) {
                    $seenIntents[$sig] = true;
                    $parts[] = $sub;
                } elseif (function_exists('ai_content_words') && ai_content_words($c)) {
                    $leftover[] = $c;
                }
            }
            if (count($parts) >= 2 || (count($parts) === 1 && count($leftover) >= 1)) {
                $html = implode('<hr class="a-sep">', array_column($parts, 'html'));
                return ['intent' => 'multi', 'category' => $parts[0]['category'] ?? null, 'understood' => true, 'html' => $html, 'unanswered' => $leftover];
            }
        }
    }
    $p = assistant_parse($q);
    $say = function (string $text): string { return '<p>' . e($text) . '</p>'; };
    $html = '';
    $understood = true;
    $see = null; // the app's list with the same places: see see_all()

    switch ($p['intent']) {
        case 'listings':
            $cat = $p['category'];
            $normQ = assistant_normalize($q);
            $wantsOpen = (bool)preg_match('/(?<![\p{L}\p{N}])(?:open\s+now|open\s+right\s+now|khula|khuli|کھلا|کھلی)(?![\p{L}\p{N}])/iu', $normQ);
            $hasGps = $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180;
            $useGps = $hasGps && $p['terms'] === '' && $cat !== null;
            $spec = $p['specialty'];
            $kind = assistant_kind($q, $cat);
            $trip = '/(?<!\p{L})(?:fares?|tickets?|kiraya|route|lahore|karachi|islamabad|rawalpindi|pindi|peshawar|multan|quetta|faisalabad|bannu|کرایہ|ٹکٹ|لاہور|کراچی|اسلام آباد|راولپنڈی|پشاور|ملتان|کوئٹہ|فیصل آباد|بنوں)(?!\p{L}| road| روڈ| adda| اڈہ)/u';
            if ($cat === 'transport' && $p['terms'] !== '' && preg_match($trip, $p['terms'])) { // "bus to Lahore": a destination, not a place here
                $p['terms'] = trim(preg_replace('/\s+/u', ' ', preg_replace($trip, ' ', $p['terms'])));
                $html .= $say(t('We do not have bus routes, times or fares. Please ask at one of these:'));
            }
            // "girls school with van", "home delivery pharmacy": by the checked details, when some business has them
            $unsure = [];
            $filters = $spec === null ? assistant_detail_filters($normQ, $cat) : [];
            $rest = $filters ? assistant_detail_strip($p['terms'], $filters, $cat) : $p['terms'];
            $useFilterGps = $hasGps && $rest === '';
            $filterNames = implode(lang() === 'ur' ? '، ' : ', ', array_map(function ($f) use ($cat) { return details_fields($cat)[$f[0]]['options'][$f[1]]; }, $filters));
            if ($spec !== null) {
                $useGps = $hasGps;
                $per = $wantsOpen ? 20 : 5;
                $r = listing_search($q, null, 1, $per, $useGps ? $lat : null, $useGps ? $lng : null);
                if ($r['total'] === 0 && $p['terms'] !== '') { // none in that area: all in the city
                    $r = listing_search(specialty_label($spec), null, 1, $per, $useGps ? $lat : null, $useGps ? $lng : null);
                    $area = assistant_detect_area($q, lang());
                    if ($r['total'] > 0 && $area !== null) $html .= $say(t('None found in {area}. These are elsewhere in D.I. Khan:', ['area' => $area]));
                }
                if ($r['total'] === 0) {
                    $html .= $say(t('{specialty}: none listed yet.', ['specialty' => specialty_label($spec)]));
                    if ($hospitals = specialty_fallback_hospitals()) {
                        $html .= $say(t('You can ask at one of these hospitals:'))
                            . '<ul class="list">' . implode('', array_map(function ($b) { return assistant_card($b, 'hospital'); }, assistant_attach_distances($hospitals, $p['terms'], $lat, $lng))) . '</ul>';
                    }
                    $html .= assistant_more('add.php', t('Know a place? Add it to the directory'));
                    break;
                }
            } elseif ($filters && ($r = listing_search($rest, $cat, 1, $wantsOpen ? 20 : 5, $useFilterGps ? $lat : null, $useFilterGps ? $lng : null, $kind, false, array_map(function ($f) use ($cat) { return [$f[0], $f[1], $cat]; }, $filters)))['total'] > 0) {
                $sure = listing_search($rest, $cat, 1, 1, null, null, $kind, false, $filters)['total'];
                if ($sure === $r['total']) $html .= $say(t('We know that these have: {what}.', ['what' => $filterNames]));
                else $filters = []; // some only by their name: the directory's filter would leave those out, so link to the search
            } else {
                $unsure = $filters;
                $filters = [];
                $r = $useGps
                    ? listing_search(null, $cat, 1, $wantsOpen ? 20 : 5, $lat, $lng, $kind)
                    : listing_search($p['terms'], $cat, 1, $wantsOpen ? 20 : 5, null, null, $kind);
            }
            if ($wantsOpen && $r['items']) {
                $openItems = array_values(array_filter($r['items'], function ($x) { return assistant_is_open_now($x['hours'] ?? null) === true; }));
                if ($openItems) {
                    $r = ['items' => array_slice($openItems, 0, 5), 'total' => count($openItems)];
                    $html .= $say(t('Open right now ({n}):', ['n' => $r['total']]));
                } else {
                    $r['items'] = array_slice($r['items'], 0, 5);
                    $html .= $say(t('We could not confirm any of these as open now. Please call before you go.'));
                }
            }
            $see = module_see($cat, $spec, $p['terms'], $rest, $unsure ? [] : assistant_detail_filters($normQ, $cat), $wantsOpen);
            $query = array_filter(($spec !== null ? ['q' => specialty_label($spec)] : ['q' => $filters ? $rest : $p['terms'], 'category' => $cat] + details_filters_query($filters)) + ($useGps ? ['lat' => $lat, 'lng' => $lng] : []));
            $firstQuery = $query;
            // Procedural questions (e.g. "how to apply for domicile at dc office") with no exact listing match should go to the AI
            // rather than dumping unrelated places from a generic category fallback.
            $isProcedural = (bool)preg_match('/(?<![\p{L}\p{N}])(?:how\s+to|apply|renew|renewal|procedure|process|tarika|tareeqa|kaise|banwana|banwane|کیسے|طریقہ)(?![\p{L}\p{N}])/iu', assistant_normalize($q));
            if ($r['total'] === 0 && $isProcedural && $p['terms'] !== '') {
                $understood = false;
                $html .= $say(t('I could not find anything for “{q}”.', ['q' => $p['terms']]));
                break;
            }
            $termCount = $p['terms'] !== '' ? count(array_filter(explode(' ', $p['terms']))) : 0;
            // 3+ unmatched words with 0 exact hits is a conversational sentence or general question, not a directory search.
            // Skip per-word substring fallback (e.g. "add" matching "Saddar") and "Here are all of them" — let the AI answer.
            if ($r['total'] === 0 && $cat !== null && $termCount >= 3) {
                $understood = false;
                $html .= $say(t('I could not find anything for “{q}”.', ['q' => $p['terms']]));
                break;
            }
            // "cheap pharmacy saddar": drop words that match nothing. Only with a category: without one, single
            // words of a general question ("i", "city") match random places and keep the question from the AI.
            if ($r['total'] === 0 && $p['terms'] !== '' && $cat !== null) {
                foreach (explode(' ', $p['terms']) as $word) {
                    if (mb_strlen($word) < 3) continue; // "i" or "di" matches almost every name
                    $try = listing_search($word, $cat, 1, 5, null, null, $kind);
                    if ($try['total'] > 0) {
                        $r = $try;
                        $query = array_filter(['q' => $word, 'category' => $cat]);
                        break;
                    }
                }
            }
            $named = (bool)preg_match('/(?<!\p{L})(?:phone|number|address|contact|timings?|نمبر|فون|پتہ)(?!\p{L})/u', $normQ); // asks about one place, not an area
            if ($r['total'] === 0 && $cat !== null && $p['terms'] !== '' && !$named) {
                $geo = assistant_resolve_place($p['terms']);
                if ($geo !== null) {
                    $near = listing_search(null, $cat, 1, 5, $geo['lat'], $geo['lng'], $kind);
                    $withDist = array_values(array_filter($near['items'], function ($x) { return isset($x['distance_km']) && $x['distance_km'] !== null; }));
                    if ($withDist) {
                        $within5 = array_values(array_filter($withDist, function ($x) { return (float)$x['distance_km'] <= 5.0; }));
                        $r = ['items' => $within5 ?: $withDist, 'total' => $near['total']];
                        $html .= $say(t('Closest {category} near “{q}”:', ['category' => category_label($cat), 'q' => $p['terms']]));
                        $query = ['category' => $cat, 'lat' => $geo['lat'], 'lng' => $geo['lng']];
                    }
                }
            }
            if ($r['total'] === 0 && $cat !== null && $p['terms'] !== '') {
                $all = listing_search(null, $cat, 1, 5, null, null, $kind);
                if ($all['total'] > 0) {
                    $html .= $say(t('No {category} found for “{q}”. Here are all of them:', ['category' => category_label($cat), 'q' => $p['terms']]));
                    $r = $all;
                    $query = ['category' => $cat];
                }
            }
            if ($r['total'] === 0) {
                // a known category we have no places for is still understood: the AI could only say "use the search"
                $understood = $cat !== null;
                $html .= $say($cat ? t('No {category} are listed yet.', ['category' => category_label($cat)]) : t('I could not find anything for “{q}”.', ['q' => $p['terms']]))
                    . assistant_more('add.php', t('Know a place? Add it to the directory'))
                    . ($cat ? assistant_more('directory.php', t('Browse all categories')) : '');
                break;
            }
            if ($query !== $firstQuery) $see = module_see($cat, null, $query['q'] ?? '', '', [], $wantsOpen); // another list than the one asked for
            if ($kind[0] !== null) $see = null; // only some of this type, which the list cannot show
            if ($html === '') $html .= $say(t($r['total'] === 1 ? 'I found {n} place:' : 'I found {n} places:', ['n' => $r['total']]));
            if (preg_match('/(?<![\p{L}])(?:best|top|rent|kiraya|کرایہ|rated|ratings?|reviews?|prices?|qeemat|keemat|fees?|بہترین|قیمت|فیس|cheap|cheapest|sast[aie]|rupees|rs|ریٹڈ|ریٹنگ|سست[ایے]|روپے)(?![\p{L}])/u', $normQ)) {
                $html .= $say(t('We do not have ratings or prices yet, so these are in no special order.'));
            }
            if ($unsure) { // a name that says it ("Girls High School") is answer enough
                $say1 = array_filter($unsure, function ($f) use ($r) { return !array_filter($r['items'], function ($b) use ($f) { return assistant_find(assistant_normalize($b['name']), DETAIL_WORDS["{$f[0]}-{$f[1]}"]) !== null; }); });
                if ($say1) $html .= $say(t('We do not know yet which of these have: {what}. Please call to ask.', ['what' => implode(lang() === 'ur' ? '، ' : ', ', array_map(function ($f) use ($cat) { return details_fields($cat)[$f[0]]['options'][$f[1]]; }, $say1))]));
            }
            if (!$wantsOpen && preg_match('/(?<!\p{L})(?:clos(?:e|es|ing)|what time|timings?|sunday|اتوار|ٹائمنگ|اوقات)(?!\p{L})/u', $normQ) && !array_filter(array_column($r['items'], 'hours'))) {
                $html .= $say(t('We do not have their opening hours yet. Please call before you go.'));
            }
            // a specialty word is no place: "cancer hospital" must not be measured from the cancer hospital
            $r['items'] = assistant_attach_distances($r['items'], $spec !== null ? $p['terms'] : $q, $lat, $lng);
            $html .= '<ul class="list">' . implode('', array_map(function ($b) use ($query) { return assistant_card($b, $query['category'] ?? null); }, $r['items'])) . '</ul>';
            $html .= assistant_more('directory.php?' . http_build_query($query), $r['total'] > 5 && $kind === [null, null] ? t('See all {n}', ['n' => $r['total']]) : t('Open in directory'));
            if ($p['alt_category']) {
                $html .= assistant_more('directory.php?category=' . $p['alt_category'], t('Looking for {category} instead?', ['category' => category_label($p['alt_category'])]));
            }
            break;

        case 'donors':
            $group = $p['blood_group'];
            $asks = blood_active(3);
            if (!preg_match('/(?<!\p{L})(?:who (?:needs?|wants?)|(?:kis|kise|kisko|kis ko) .*(?:chahiye|zaroorat|zarurat)|blood requests?|کس کو|کسے|کن کو|درخواستیں)(?!\p{L})/iu', $q)) {
                $donors = donors_search($group, $p['terms'], 1, 5);
                if (!$donors) $html .= $say($group ? t('No donors for {group} are available right now.', ['group' => "\u{2066}$group\u{2069}"]) : t('No donors are available right now.'));
                else {
                    $html .= $say($group ? t('Donors who can usually give to {group}:', ['group' => "\u{2066}$group\u{2069}"]) : t('Available blood donors:')) . '<ul class="list">';
                    foreach ($donors as $d) {
                        $html .= '<li class="row"><span class="main"><span><strong dir="ltr" class="blood">' . e($d['blood_group']) . '</strong>' . e($d['name']) . ' · ' . e($d['area'])
                            . ($group ? ' · ' . e($d['blood_group'] === $group ? t('Same group') : t('Can usually give')) : '') . '</span></span></li>';
                    }
                    $html .= '</ul>';
                }
                $html .= $say(t('The hospital always tests and decides.')) . assistant_more('donors.php' . ($group ? '?' . http_build_query(['group' => $group]) : ''), $donors ? t('Open the list to see a number') : t('Open the blood donors page'));
            } elseif (!$asks) $html .= $say(t('Nobody is asking for blood right now.')) . assistant_more('post_blood.php', t('Ask for blood'));
            if ($asks) {
                $html .= $say(t('Blood needed now')) . '<ul class="list">';
                foreach ($asks as $r) $html .= '<li class="row"><span class="main"><strong><a href="blood.php?id=' . (int)$r['id'] . '"><span dir="ltr" class="blood">' . e($r['blood_group']) . '</span>' . e(blood_title($r)) . '</a></strong><span class="meta">' . e(blood_when($r) . ' · ' . $r['area']) . '</span></span></li>';
                $html .= '</ul>' . assistant_more('blood.php', t('See all'));
            }
            break;

        case 'mandi':
            if ($p['item'] === null && preg_match('/(?<!\p{L})(?:petrol|diesel|cng|gold|sona|silver|chandi|dollar|tickets?|head|room|پٹرول|پیٹرول|ڈیزل|سونا|سونے|چاندی|ڈالر|ٹکٹ|کمرہ)(?!\p{L})/u', assistant_normalize($q))) {
                $html .= $say(t('We do not have this price. We only list mandi rates.')) . assistant_more('mandi.php', t('See all rates'));
                break;
            }
            // "tomato rate in mandi" is the wholesale price, but "mandi rate" alone is what everybody calls the daily list
            $list = $p['whole'] && ($p['item'] !== null || preg_match('/(?<!\p{L})(?:whole ?sale|thoke?|sabzi mandi|تھوک|ہول سیل|سبزی منڈی)(?!\p{L})/u', assistant_normalize($q))) ? 'whole' : 'shop';
            $other = $list === 'shop' ? 'whole' : 'shop';
            $find = function (string $list) use ($p): array {
                return array_values(array_filter(mandi_newest($list), function ($r) use ($p) { return $p['item'] === null || $r['name_en'] === $p['item']; }));
            };
            $fresh = function (array $rows): array { return array_values(array_filter($rows, function ($r) { return $r['age'] <= MANDI_MAX_DAYS; })); };
            $any = $find($list);
            $rows = $fresh($any);
            if (!$rows && ($rows = $fresh($more = $find($other)))) $list = $other; // only on the other list: say so by its name
            $any = array_merge($any, $more ?? []);
            $link = 'mandi.php' . ($list === 'whole' ? '?list=whole' : '');
            if (!$any && $p['item'] === null) {
                $html .= $say(t('Mandi rates have not been added yet.'));
                break;
            }
            if (!$rows) {
                $item = array_values(array_filter(mandi_items(), function ($i) use ($p) { return $i['name_en'] === $p['item']; }))[0] ?? null;
                $name = $item ? mandi_name($item) : t((string)$p['item']);
                $html .= $say(!$any ? t('We do not have a rate for {item}.', ['item' => $name])
                    : ($p['item'] === null ? t('There are no new rates since {date}.', ['date' => fmt_date(max(array_column($any, 'rate_date')))])
                        : t('There is no new rate for {item} since {date}.', ['item' => $name, 'date' => fmt_date(max(array_column($any, 'rate_date')))]))) . assistant_more('mandi.php', t('See all rates'));
                break;
            }
            $date = max(array_column($rows, 'rate_date'));
            $html .= $say(mandi_list_name($list) . ', ' . fmt_date($date) . ' (' . t('Rs') . '):') . '<ul class="a-rates">';
            foreach (array_slice($rows, 0, 6) as $r) {
                $html .= '<li><span>' . e(mandi_name($r)) . ' <small>/ ' . e(mandi_unit($r, $list)) . ($r['rate_date'] === $date ? '' : ' · ' . e(mandi_when($r['rate_date']))) . '</small></span><b dir="ltr">' . e(mandi_range($r['price_min'], $r['price_max'])) . '</b></li>';
            }
            $html .= '</ul>' . ($date === date('Y-m-d') ? '' : $say(t('Prices may have changed since then.'))) . assistant_more($link, t('See all rates'))
                . ($p['item'] === null && $list === 'shop' && $fresh($find('whole')) ? assistant_more('mandi.php?list=whole', mandi_list_name('whole')) : '');
            break;

        case 'prayer':
            $all = $p['fiqh'] ? [$p['fiqh'] => prayer_today($p['fiqh'])] : prayer_all();
            if (!array_filter($all)) {
                $html .= $say(t('Prayer times are not available right now.'));
                break;
            }
            // one table, a column per fiqh: 6 rows instead of a list per fiqh
            $all = array_filter($all);
            $next = [];
            foreach ($all as $fiqh => $times) $next[$fiqh] = next_prayer($times, date('H:i'));
            $first = array_key_first($all);
            foreach (['Fajr' => 'fajr|فجر', 'Dhuhr' => 'zuhr|zohar|dhuhr|ظہر', 'Asr' => 'asr|عصر', 'Maghrib' => 'maghrib|مغرب', 'Isha' => 'isha|عشاء?'] as $n => $re) {
                if (!preg_match('/(?<!\p{L})(?:' . $re . ')(?!\p{L})/u', assistant_normalize($q))) continue;
                $html .= $say(t('{name} today: {times}.', ['name' => t($n), 'times' => implode(lang() === 'ur' ? '، ' : ', ', array_map(function ($f, $x) use ($n) { return $x[$n] . ' (' . fiqh_label($f) . ')'; }, array_keys($all), $all))]));
            }
            $html .= $say(t('Next prayer: {name} at {time} ({fiqh}).', ['name' => t($next[$first]), 'time' => $all[$first][$next[$first]], 'fiqh' => fiqh_label($first)]))
                . '<table class="a-table"><thead><tr><td></td>';
            foreach ($all as $fiqh => $times) $html .= '<th scope="col">' . e(fiqh_label($fiqh)) . '</th>';
            $html .= '</tr></thead><tbody>';
            foreach (PRAYERS as $n) {
                $html .= '<tr><th scope="row">' . e(t($n)) . '</th>';
                foreach ($all as $fiqh => $times) $html .= '<td dir="ltr"' . ($n === $next[$fiqh] ? ' class="next"' : '') . '>' . e($times[$n]) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            if ($p['fiqh'] === 'jafaria' || !$p['fiqh']) $html .= $say(t('Jafaria times are calculated; check your local imambargah.'));
            if (!empty($p['also_calendar'])) {
                $today = date('Y-m-d');
                $html .= '<hr class="a-sep">' . $say(t('Today is {date}.', ['date' => hijri_format(hijri_from_date($today))]));
                $asked = $p['days'] ?: [hijri_upcoming($today)['key']];
                foreach ($asked as $key) $html .= $say(islamic_day_say($key, $today));
                $html .= assistant_more('calendar.php', t('Open the calendar'));
            }
            break;

        case 'calendar':
            $today = date('Y-m-d');
            $html .= $say(t('Today is {date}.', ['date' => hijri_format(hijri_from_date($today))]));
            $asked = $p['days'] ?: [hijri_upcoming($today)['key']];
            foreach ($asked as $key) $html .= $say(islamic_day_say($key, $today));
            $html .= $say(t('Islamic dates depend on moon sighting and can differ by a day.')) . assistant_more('calendar.php', t('Open the calendar'));
            break;

        case 'weather':
            $w = weather_now();
            $html .= $w ? $say(t('It is {temp}°C in D.I. Khan now, {label}.', ['temp' => number_format($w['temp'], 0), 'label' => t($w['label'])]))
                : $say(t('Weather is not available right now.'));
            if (preg_match('/(?<!\p{L})(?:' . FORECAST_WORDS . ')(?!\p{L})/u', assistant_normalize($q))) $html .= $say(t('We only have the weather right now, not a forecast.'));
            break;

        case 'jobs':
        case 'notices':
            $isJobs = $p['intent'] === 'jobs';
            [$list, $match, $same] = $isJobs ? jobs_for_question($q, $p['terms']) : notices_for_question($q);
            if ($same !== null) $see = $same + ['module' => $p['intent'], 'q' => '', 'sub' => '', 'filters' => []];
            if (!$list) {
                $html .= $say($isJobs ? t('No jobs posted right now.') : t('No notices right now.')) . assistant_more($isJobs ? 'post_job.php' : 'post_notice.php', $isJobs ? t('Post a job') : t('Post a notice'));
                break;
            }
            if ($match === false) $html .= $say($isJobs ? t('No live job matches that right now.') : t('We have no such notice right now. That does not mean nothing is planned.'));
            $html .= $say($isJobs ? ($match ? t('Jobs that match:') : t('Latest jobs:')) : ($match ? t('Notices that match:') : t('Latest notices'))) . '<ul class="list">';
            foreach ($list as $x) {
                $html .= '<li class="row"><span class="main"><strong><a href="' . ($isJobs ? 'job' : 'notice') . '.php?id=' . (int)$x['id'] . '">' . e($x['title']) . '</a></strong><span class="meta">'
                    . e(implode(' · ', array_filter($isJobs ? [$x['employer'], $x['area'], count($x['posts']) === 1 ? $x['posts'][0]['pay'] : null, job_left($x)[0]] : [notice_when($x), $x['area'], $x['official'] ? t('Official') : t('Shared by a member')]))) . '</span></span></li>';
            }
            $html .= '</ul>' . assistant_more($isJobs ? 'jobs.php' : 'notices.php', t('See all'));
            break;

        default:
            $understood = false;
            $html .= $say(t('Sorry, I did not understand. Try asking like this:'))
                . '<div class="a-examples">' . implode('', array_map(function ($x) { return '<button type="button" class="chip">' . e($x) . '</button>'; },
                    ['pharmacy in Saddar', 'O+ blood', 'ٹماٹر کی قیمت', 'namaz ka waqt'])) . '</div>';
    }
    return ['intent' => $p['intent'], 'category' => $p['category'], 'understood' => $understood, 'html' => $html, 'see' => $see];
}

/** null if OK, else a user-facing message. */
function assistant_question_error(string $q): ?string
{
    $q = trim($q);
    if ($q === '') return t('Please type a question.');
    if (mb_strlen($q) > 300) return t('Please keep your question under 300 characters.');
    return null;
}

/** Per-visitor limits: 30 questions/hour per session and 100/hour per IP. */
function assistant_rate_ok(string $sessionKey, string $ip): bool
{
    return rate_ok('ask', $sessionKey, $ip, 30, 100);
}

/** Keeps questions (no IP, no user, phones and emails removed) for 30 days so the admin can teach the assistant new words. */
function assistant_log(string $q, string $intent, bool $understood, bool $ai = false): void
{
    db()->exec('DELETE FROM assistant_log WHERE created_at < NOW() - INTERVAL 30 DAY');
    db()->prepare('INSERT INTO assistant_log (question, intent, understood, ai) VALUES (?,?,?,?)')
        ->execute([mb_substr(ai_scrub($q), 0, 300), $intent, $understood ? 1 : 0, $ai ? 1 : 0]);
}

/** Questions the assistant could not answer in the last 30 days, most frequent first (case-insensitive). */
function assistant_unanswered(int $limit = 50): array
{
    $rows = db()->query('SELECT MIN(question) AS question, COUNT(*) AS n, MAX(created_at) AS last_at, MAX(ai) AS ai FROM assistant_log
        WHERE understood = 0 GROUP BY LOWER(question) ORDER BY n DESC, last_at DESC LIMIT ' . max(1, $limit))->fetchAll();
    foreach ($rows as &$r) {
        $r['n'] = (int)$r['n'];
        $r['ai'] = (int)$r['ai'];
    }
    return $rows;
}
