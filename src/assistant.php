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
 * Pure: question -> ['intent', 'category', 'blood_group', 'item', 'terms'].
 * intent: listings | donors | mandi | prayer | calendar | weather | jobs | notices | unknown.
 * fiqh: hanafi | jafaria | ahle_hadith | null. days: Islamic day keys ("month-day") asked about.
 */
function assistant_parse(string $q, bool $calendar = true): array
{
    $lex = assistant_lexicon();
    $text = assistant_normalize($q);
    $out = ['intent' => 'unknown', 'category' => null, 'alt_category' => null, 'blood_group' => null, 'item' => null, 'terms' => '', 'fiqh' => null, 'days' => []];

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
    $priceWord = $hit('mandi');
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
    if ($best) {
        $out['category'] = $best[0];
        $text = assistant_remove($text, $best[1]);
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
    elseif ($prayer) $out['intent'] = 'prayer';
    elseif ($weather) $out['intent'] = $out['terms'] === '' ? 'weather' : 'unknown'; // "weather in UK": we only know ours
    elseif ($jobs) $out['intent'] = 'jobs';
    elseif ($notices) $out['intent'] = 'notices';
    elseif (($days || $calWord) && $out['category'] === null && $out['terms'] === '') $out['intent'] = 'calendar';
    elseif ($out['category'] !== null || $out['terms'] !== '') $out['intent'] = 'listings';
    $out['item'] = $item;
    // not a calendar question after all: parse again keeping those words, so "chand medical store" still searches "chand"
    if ($calendar && $out['intent'] !== 'calendar' && ($days || $calWord)) return assistant_parse($q, false);
    return $out;
}

/** One listing row inside an answer bubble. The category is left out when it is the one asked for. */
function assistant_card(array $b, ?string $asked = null): string
{
    $tel = $b['phone'] ? preg_replace('/[^\d+]/', '', $b['phone']) : null;
    return '<li class="row">'
        . '<span class="ic ' . category_class($b['category']) . '">' . category_icon($b['category']) . '</span>'
        . '<span class="main"><a href="business.php?id=' . (int)$b['id'] . '">' . e($b['name']) . '</a>'
        . '<span class="meta">' . ($b['category'] !== $asked ? '<span>' . e(category_label($b['category'])) . '</span>' : '')
        . (($b['area'] || $b['address']) ? '<span>' . e($b['area'] ?: $b['address']) . '</span>' : '') . '</span></span>'
        . ($tel ? '<span class="end"><a class="btn secondary sm" href="tel:' . e($tel) . '" aria-label="' . e(t('Call {name}', ['name' => $b['name']])) . '">' . icon('phone') . '</a></span>' : '')
        . '</li>';
}

function assistant_more(string $href, string $label): string
{
    return '<p class="a-more"><a href="' . e($href) . '">' . e($label) . '</a></p>';
}

/**
 * Answers a question from our own data. Returns ['intent', 'understood' => bool, 'html'].
 * html is built only from escaped values; $user decides whether donor phones are shown.
 */
function assistant_answer(string $q, ?array $user): array
{
    $p = assistant_parse($q);
    $say = function (string $text): string { return '<p>' . e($text) . '</p>'; };
    $html = '';
    $understood = true;

    switch ($p['intent']) {
        case 'listings':
            $cat = $p['category'];
            $r = listing_search($p['terms'], $cat, 1, 5);
            $query = array_filter(['q' => $p['terms'], 'category' => $cat]);
            // "cheap pharmacy saddar": drop words that match nothing. Only with a category: without one, single
            // words of a general question ("i", "city") match random places and keep the question from the AI.
            if ($r['total'] === 0 && $p['terms'] !== '' && $cat !== null) {
                foreach (explode(' ', $p['terms']) as $word) {
                    if (mb_strlen($word) < 3) continue; // "i" or "di" matches almost every name
                    $try = listing_search($word, $cat, 1, 5);
                    if ($try['total'] > 0) {
                        $r = $try;
                        $query = array_filter(['q' => $word, 'category' => $cat]);
                        break;
                    }
                }
            }
            if ($r['total'] === 0 && $cat !== null && $p['terms'] !== '') {
                $all = listing_search(null, $cat, 1, 5);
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
            if ($html === '') $html .= $say(t($r['total'] === 1 ? 'I found {n} place:' : 'I found {n} places:', ['n' => $r['total']]));
            $html .= '<ul class="list">' . implode('', array_map(function ($b) use ($query) { return assistant_card($b, $query['category'] ?? null); }, $r['items'])) . '</ul>';
            $html .= assistant_more('directory.php?' . http_build_query($query), $r['total'] > 5 ? t('See all {n}', ['n' => $r['total']]) : t('Open in directory'));
            if ($p['alt_category']) {
                $html .= assistant_more('directory.php?category=' . $p['alt_category'], t('Looking for {category} instead?', ['category' => category_label($p['alt_category'])]));
            }
            break;

        case 'donors':
            $donors = array_slice(donors_search($p['blood_group'], $p['terms']), 0, 5);
            if (!$donors) {
                $html .= $say($p['blood_group'] ? t('No {group} donors are available right now.', ['group' => $p['blood_group']]) : t('No donors are available right now.'))
                    . assistant_more('donors.php', t('Open the blood donors page'));
                break;
            }
            $html .= $say($p['blood_group'] ? t('Available {group} donors:', ['group' => $p['blood_group']]) : t('Available blood donors:'));
            $html .= '<ul class="list">';
            foreach ($donors as $d) {
                $html .= '<li class="row"><span class="main"><span><strong dir="ltr" class="blood">' . e($d['blood_group']) . '</strong>' . e($d['name']) . ' · ' . e($d['area']) . '</span></span>'
                    . ($user ? '<span class="end"><a class="btn secondary sm" href="tel:' . e(preg_replace('/[^\d+]/', '', $d['phone'])) . '">' . icon('phone') . '<span dir="ltr">' . e($d['phone']) . '</span></a></span>' : '')
                    . '</li>';
            }
            $html .= '</ul>';
            $html .= $user ? assistant_more('donors.php?' . http_build_query(array_filter(['group' => $p['blood_group']])), t('See all donors'))
                : '<p class="a-more"><a href="login.php?next=donors.php">' . e(t('Log in')) . '</a> ' . e(t('to see phone numbers.')) . '</p>';
            break;

        case 'mandi':
            $latest = mandi_latest();
            if (!$latest) {
                $html .= $say(t('Mandi rates have not been added yet.'));
                break;
            }
            $rows = $latest['rows'];
            if ($p['item'] !== null) {
                $rows = array_values(array_filter($rows, function ($r) use ($p) { return $r['name_en'] === $p['item']; }));
                if (!$rows) {
                    $html .= $say(t('There is no rate for {item} on {date}.', ['item' => t($p['item']), 'date' => fmt_date($latest['date'])])) . assistant_more('mandi.php', t('See all rates'));
                    break;
                }
            }
            $html .= $say(t('Mandi rates for {date} (Rs):', ['date' => fmt_date($latest['date'])])) . '<ul class="a-rates">';
            foreach (array_slice($rows, 0, 6) as $r) {
                $html .= '<li><span>' . e(mandi_name($r)) . ' <small>/ ' . e(mandi_unit($r)) . '</small></span><b dir="ltr">' . e(mandi_range($r['price_min'], $r['price_max'])) . '</b></li>';
            }
            $html .= '</ul>' . assistant_more('mandi.php', t('See all rates'));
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
            break;

        case 'calendar':
            $today = date('Y-m-d');
            $html .= $say(t('Today is {date}.', ['date' => hijri_format(hijri_from_date($today))]));
            $asked = $p['days'] ?: [hijri_upcoming($today)['key']];
            foreach ($asked as $key) {
                $n = hijri_next($key, $today);
                $name = t(ISLAMIC_DAYS[$key]);
                $html .= $say($n['days'] === 0 ? t('{name} is today.', ['name' => $name])
                    : t('{name} is in {n} days ({date}).', ['name' => $name, 'n' => $n['days'], 'date' => fmt_date($n['date'])]));
            }
            $html .= $say(t('Islamic dates depend on moon sighting and can differ by a day.')) . assistant_more('calendar.php', t('Open the calendar'));
            break;

        case 'weather':
            $w = weather_now();
            $html .= $w ? $say(t('It is {temp}°C in D.I. Khan now, {label}.', ['temp' => number_format($w['temp'], 0), 'label' => t($w['label'])]))
                : $say(t('Weather is not available right now.'));
            break;

        case 'jobs':
        case 'notices':
            $isJobs = $p['intent'] === 'jobs';
            $list = $isJobs ? array_slice(jobs_active(), 0, 5) : notices_active(5);
            if (!$list) {
                $html .= $say($isJobs ? t('No jobs posted right now.') : t('No notices right now.')) . assistant_more($isJobs ? 'jobs.php' : 'notices.php', $isJobs ? t('Post a job') : t('Post a notice'));
                break;
            }
            $html .= $say($isJobs ? t('Latest jobs:') : t('Latest notices')) . '<ul class="list">';
            foreach ($list as $x) {
                $html .= '<li class="row"><span class="main"><strong>' . e($x['title']) . '</strong><span class="meta">'
                    . e($isJobs ? $x['employer'] . ' · ' . $x['area'] : mb_substr($x['body'], 0, 120)) . '</span></span></li>';
            }
            $html .= '</ul>' . assistant_more($isJobs ? 'jobs.php' : 'notices.php', t('See all'));
            break;

        default:
            $understood = false;
            $html .= $say(t('Sorry, I did not understand. Try asking like this:'))
                . '<div class="a-examples">' . implode('', array_map(function ($x) { return '<button type="button" class="chip">' . e($x) . '</button>'; },
                    ['pharmacy in Saddar', 'O+ blood', 'ٹماٹر کی قیمت', 'namaz ka waqt'])) . '</div>';
    }
    return ['intent' => $p['intent'], 'understood' => $understood, 'html' => $html];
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

/** Keeps questions (no IP, no user) for 30 days so the admin can teach the assistant new words. */
function assistant_log(string $q, string $intent, bool $understood, bool $ai = false): void
{
    db()->exec('DELETE FROM assistant_log WHERE created_at < NOW() - INTERVAL 30 DAY');
    db()->prepare('INSERT INTO assistant_log (question, intent, understood, ai) VALUES (?,?,?,?)')
        ->execute([mb_substr(trim($q), 0, 300), $intent, $understood ? 1 : 0, $ai ? 1 : 0]);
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
