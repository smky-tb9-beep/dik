<?php
// Lehar's calendar questions: sehri and iftar, holidays, a date, events. Answered from our own data, never by the AI.

const TOWN_WORDS = [
    'fast' => ['sehri', 'sehr', 'sahri', 'sehree', 'suhoor', 'iftar', 'iftari', 'aftar', 'aftari', 'سحری', 'سحر', 'افطار', 'افطاری'],
    'holiday' => ['chutti', 'chuti', 'chhutti', 'chuttiyan', 'chutiyan', 'chhuttiyan', 'chuttian', 'holiday', 'holidays', 'day off', 'tateel', 'taateel', 'tatil', 'چھٹی', 'چھٹیاں', 'چھٹیوں', 'تعطیل', 'تعطیلات'],
    'events' => ['event', 'events', 'program', 'programs', 'programme', 'mela', 'jalsa', 'taqreeb', 'تقریب', 'تقریبات', 'پروگرام', 'میلہ', 'میلا', 'جلسہ'],
];
/** Names of the fixed days, keys of USUAL_HOLIDAYS. */
const TOWN_DAYS = ['02-05' => ['kashmir day', 'youm e kashmir', 'یوم کشمیر'], '03-23' => ['pakistan day', 'youm e pakistan', 'یوم پاکستان'], '05-01' => ['labour day', 'labor day', 'یوم مزدور'],
    '05-28' => ['youm e takbeer', 'youm e takbir', 'یوم تکبیر'], '08-14' => ['independence day', 'youm e azadi', 'jashn e azadi', 'یوم آزادی', 'جشن آزادی'],
    '11-09' => ['iqbal day', 'youm e iqbal', 'یوم اقبال'], '12-25' => ['quaid e azam day', 'quaid day', 'یوم قائداعظم', 'یوم قائد اعظم']];
const TOWN_MONTHS = [['january', 'jan', 'جنوری'], ['february', 'feb', 'فروری'], ['march', 'مارچ'], ['april', 'اپریل'], ['may', 'مئی'], ['june', 'جون'], ['july', 'جولائی'], ['august', 'aug', 'اگست'],
    ['september', 'sep', 'sept', 'ستمبر'], ['october', 'oct', 'اکتوبر'], ['november', 'nov', 'نومبر'], ['december', 'dec', 'دسمبر']];
const TOWN_WEEKDAYS = [['monday', 'peer', 'somwar', 'پیر', 'سوموار'], ['tuesday', 'mangal', 'منگل'], ['wednesday', 'budh', 'بدھ'], ['thursday', 'jumerat', 'جمعرات'], ['friday', 'juma', 'jumma', 'جمعہ'], ['saturday', 'hafta', 'ہفتہ'], ['sunday', 'itwar', 'اتوار']];
/** Words that add nothing; anything else left over means the question is about something else. */
const TOWN_FILLER = ['hogi', 'hoga', 'hote', 'hota', 'hoti', 'ho', 'rahi', 'raha', 'rahe', 'khatam', 'shuru', 'end', 'ends', 'start', 'starts', 'does', 'do', 'will', 'be', 'it', 'there', 'we', 'have', 'on', 'off', 'happening', 'going', 'whats', 's', 'how', 'many', 'long', 'left',
    'timings', 'times', 'timetable', 'schedule', 'calendar', 'next', 'agli', 'agla', 'agle', 'aane', 'wali', 'wale', 'upcoming', 'public', 'sarkari', 'national', 'official', 'aam', 'day', 'days', 'din', 'date', 'tareekh', 'kitne', 'kitni', 'baje', 'se', 'pakistan', 'city', 'town', 'local', 'this',
    'roza', 'rozay', 'roze', 'kholne', 'rakhne', 'band', 'karne', 'ہوگی', 'ہوگا', 'ہو', 'گی', 'گا', 'رہی', 'رہا', 'ختم', 'شروع', 'اگلی', 'اگلا', 'آنے', 'والی', 'سرکاری', 'عام', 'تاریخ', 'کتنے', 'کتنی', 'بجے', 'سے', 'روزہ', 'روزے', 'کھولنے', 'بند', 'کرنے', 'pehli', 'pehla', 'first', 'پہلی', 'پہلا', 'kitna', 'baqi', 'baaki', 'remaining', 'tak', 'کتنا', 'باقی', 'تک', 'ya', 'nahi', 'nahin', 'یا', 'نہیں', 'شہر', 'ہوتی', 'ہوتا', 'اس', 'is'];

/**
 * Is this a calendar question, and which? null when it is about anything else ("iftar ke liye restaurant").
 * kinds: how many of them it names. kind: fast | holiday | events | date. from/to: the days asked about, null when none were named. one: a single day.
 */
function town_question(string $q): ?array
{
    $text = assistant_normalize($q);
    $lex = assistant_lexicon();
    $take = function (array $words) use (&$text): bool {
        $found = false;
        while (($w = assistant_find($text, $words)) !== null) [$text, $found] = [assistant_remove($text, $w), true];
        return $found;
    };
    $today = day_number(date('Y-m-d'));
    $range = null;
    $named = null;
    foreach (TOWN_DAYS as $md => $words) if ($take($words)) $named = $md;
    foreach (TOWN_MONTHS as $i => $names) {
        $m = implode('|', $names);
        if (preg_match("/(?<![\\p{L}\\p{N}])(?:(\\d{1,2})(?:st|nd|rd|th)? (?:$m)|(?:$m) (\\d{1,2})(?:st|nd|rd|th)?)(?: 20\\d\\d)?(?![\\p{L}\\p{N}])/u", $text, $x)) {
            $d = (int)($x[1] !== '' ? $x[1] : $x[2]);
            if (!checkdate($i + 1, $d, 2028)) return null;
            $named = sprintf('%02d-%02d', $i + 1, $d);
            $text = assistant_remove($text, $x[0]);
            break;
        }
    }
    $kind = null;
    $kinds = 0;
    foreach (TOWN_WORDS as $k => $words) if ($take($words)) {
        $kind = $kind ?? $k;
        $kinds++;
    }
    if ($kind === null && $named === null) return null;
    if ($named !== null) {
        for ($y = (int)date('Y'); !checkdate((int)substr($named, 0, 2), (int)substr($named, 3), $y) || day_number("$y-$named") < $today; $y++);
        $range = [day_number("$y-$named"), day_number("$y-$named")];
    } else {
        $when = []; // "aaj aur kal": from the first to the last
        foreach ([[['day after tomorrow', 'parson', 'parso', 'پرسوں'], 2, 2], [['tomorrow', 'kal', 'کل'], 1, 1], [['next week', 'agle hafte', 'agle hafta', 'اگلے ہفتے'], 7, 13], [['this week', 'is hafte', 'is hafta', 'اس ہفتے'], 0, 6],
            [['this month', 'is mahine', 'is maheene', 'اس مہینے', 'اس ماہ'], 0, day_number(date('Y-m-t')) - $today], [['today', 'tonight', 'aaj', 'آج'], 0, 0]] as [$words, $a, $b]) if ($take($words)) $when[] = [$today + $a, $today + $b];
        if ($when) $range = [min(array_column($when, 0)), max(array_column($when, 1))];
        if (!$range || $range[1] - $range[0] >= 6) foreach (TOWN_WEEKDAYS as $i => $names) if ($take($names)) { // also "is hafte sunday ko"
            $a = $range[0] ?? $today;
            $n = $a + ($i + 8 - (int)date('N', strtotime(day_date($a)))) % 7;
            $range = [$n, $n];
            break;
        }
    }
    $days = [];
    foreach ($lex['calendar_days'] as $keys => $syn) if ($take($syn)) $days = array_merge($days, explode(',', $keys));
    if (!$days && !$range && $kind === 'fast' && preg_match('/(?<!\p{L})(?:pehl[ia]|first|پہل[یا])(?!\p{L})/u', $text)) $days = ['9-1']; // "pehli sehri"
    $fiqh = null;
    foreach ($lex['fiqh'] as $f => $syn) if ($take($syn)) $fiqh = $fiqh ?? $f;
    $left = array_diff(explode(' ', $text), $lex['stop'], TOWN_FILLER, ['']);
    if ($left) return null;
    return ['kinds' => $kinds, 'kind' => $kind ?? 'date', 'from' => $range ? day_date($range[0]) : null, 'to' => $range ? day_date($range[1]) : null, 'one' => $range && $range[0] === $range[1],
        'days' => array_values(array_unique($days)), 'fiqh' => $fiqh];
}

/** The calendar questions in $q: none, one, or one for each part of "kal chutti hai aur aaj iftar kab hai". */
function town_questions(string $q): array
{
    $whole = town_question($q);
    if (!$whole || $whole['kinds'] < 2) return $whole ? [$whole] : [];
    $parts = array_map('town_question', assistant_split_clauses($q));
    return count($parts) > 1 && !in_array(null, $parts, true) ? $parts : [$whole];
}

/** "Eid ul-Fitr is expected in 73 days (10 Mar 2027)." */
function islamic_day_say(string $key, string $today): string
{
    $n = hijri_next($key, $today);
    $v = ['name' => $key === '9-1' ? t('Ramadan') : t(ISLAMIC_DAYS[$key]), 'n' => $n['days'], 'date' => fmt_date($n['date'])];
    if ($n['days'] === 0) return t('{name} is today.', $v);
    return hijri_confirmed($n['date']) ? t('{name} is in {n} days ({date}).', $v) : t('{name} is expected in {n} days ({date}).', $v);
}

function town_answer(array $p): array
{
    $say = function (string $s): string { return '<p dir="auto">' . e($s) . '</p>'; };
    $today = date('Y-m-d');
    if ($p['kind'] === 'fast' && $p['from'] !== null && $p['from'] !== $p['to'] && day_number($p['to']) - day_number($p['from']) <= 2) { // "aaj aur kal iftar"
        $html = '';
        for ($n = day_number($p['from']); $n <= day_number($p['to']); $n++) $html .= town_answer(['from' => day_date($n), 'to' => day_date($n), 'one' => true] + $p)['html'];
        return ['intent' => 'prayer', 'category' => null, 'understood' => true, 'html' => $html];
    }
    $about = '';
    if ($p['kind'] === 'fast' && $p['from'] === null && $p['days'] && !($p['days'][0] === '9-1' && hijri_from_date($today)[1] === 9)) { // "eid ke din iftar"
        $about = $say(islamic_day_say($p['days'][0], $today));
        $p['from'] = $p['to'] = hijri_next($p['days'][0], $today)['date'];
    }
    $from = $p['from'] ?? $today;
    $label = $from === $today ? t('Today') : ($from === day_date(day_number($today) + 1) ? t('Tomorrow') : fmt_date($from));
    $comma = lang() === 'ur' ? '، ' : ', ';
    $html = '';
    $more = ['calendar.php' . ($p['one'] ? '?m=' . substr($from, 0, 7) . '&d=' . (int)substr($from, 8) : ''), t('Open the calendar')];

    if ($p['kind'] === 'fast') {
        $groups = []; // fiqhs with the same times share a line
        $all = [];
        $down = false;
        foreach ($p['fiqh'] ? [$p['fiqh']] : array_keys(PRAYER_FIQH) as $f) {
            $x = $down ? null : fast_times($from, $f);
            $down = $x === null;
            if ($x) $all[$f] = $x;
        }
        // "iftar time" asked in the evening means tomorrow
        if ($p['from'] === null && $all && max(array_column($all, 'iftar')) < date('H:i')) return town_answer(['from' => $t = day_date(day_number($today) + 1), 'to' => $t, 'one' => true] + $p);
        foreach ($all as $f => $x) $groups[$x['sehri'] . ' ' . $x['iftar']][] = fiqh_label($f);
        $lines = '';
        foreach ($groups as $times => $names) {
            [$sehri, $iftar] = explode(' ', $times);
            $lines .= '<li>' . e(t('{fiqh}: sehri ends {sehri}, iftar {iftar}', ['fiqh' => implode($comma, $names), 'sehri' => fast_clock($sehri), 'iftar' => fast_clock($iftar)])) . '</li>';
        }
        $html = $lines === '' ? $say(t('Prayer times are not available right now.'))
            : $say($label . ':') . '<ul>' . $lines . '</ul>' . $say(t('Calculated times. Please follow your local mosque or imambargah if it differs.'));
        if (ramadan_window($today)['open']) $html .= assistant_more('ramadan.php', t('Ramadan times'));
        return ['intent' => 'prayer', 'category' => null, 'understood' => true, 'html' => $about . $html];
    }

    if ($p['kind'] === 'events') {
        $events = events_between($from, $p['to'] ?? day_date(day_number($today) + 60));
        $html = $events ? $say(t('Events in town:')) . '<ul class="list">' : $say(t('No events listed for those days.'));
        foreach ($events as $x) $html .= '<li class="row"><span class="main"><strong><a href="notice.php?id=' . $x['id'] . '">' . e($x['title']) . '</a></strong><span class="meta">' . e(implode(' · ', array_filter([$x['when'], $x['place']]))) . '</span></span></li>';
        $html .= $events ? '</ul>' : '';
        return ['intent' => 'calendar', 'category' => null, 'understood' => true, 'html' => $html . assistant_more(...$more)];
    }

    $next = [];
    foreach ($p['days'] as $key) $next[$key] = day_number(hijri_next($key, $today)['date']);
    asort($next);
    foreach (array_keys($next) as $key) $html .= $say(islamic_day_say($key, $today));
    $line = function (array $h): string {
        return holiday_name($h) . ': ' . fmt_date($h['starts_on']) . ($h['ends_on'] === $h['starts_on'] ? '' : ' – ' . fmt_date($h['ends_on']));
    };
    if ($next && $p['from'] === null) { // "eid ki chutti": one running now, and the days around each Eid
        $list = holidays_between($today, $today);
        foreach ($next as $n) $list = array_merge($list, holidays_between(day_date(max(day_number($today), $n - 3)), day_date($n + 5)));
        $list = array_values(array_column($list, null, 'id'));
    } else $list = $p['from'] === null ? array_slice(holidays_between($today, day_date(day_number($today) + 400)), 0, 3) : holidays_between($p['from'], $p['to']);
    if ($p['one']) {
        $day = calendar_days($from, $from)[$from];
        $away = day_number($from) - day_number($today);
        $html .= $say(($away > 1 ? $label . $comma . t('{n} days', ['n' => $away]) : $label . $comma . fmt_date($from)) . $comma . hijri_format($day['h']) . ($day['confirmed'] ? '' : ' (' . t('Expected') . ')'));
        $usual = USUAL_HOLIDAYS[substr($from, 5)] ?? null;
        if ($usual && !$list) $html .= $say($usual[lang() === 'ur' ? 1 : 0]);
        if ($day['islamic']) $html .= $say($day['islamic']);
        if (date('N', strtotime($from)) === '7') $html .= $say(t('{day} is a Sunday.', ['day' => $label]));
    }
    foreach ($list as $h) $html .= $say(t('Public holiday') . $comma . $line($h));
    if (!$list && ($p['kind'] === 'holiday' || !empty($usual))) $html .= $say($p['from'] === null && !$next ? t('I have no holidays listed yet.') : ($p['one'] ? t('I have no holiday listed for that day.') : t('I have no holiday listed for those days.')));
    if ($p['one']) foreach ($day['events'] as $x) $html .= '<p dir="auto">' . e(t('Event in town')) . $comma . '<a href="notice.php?id=' . $x['id'] . '">' . e($x['title']) . '</a></p>';
    return ['intent' => 'calendar', 'category' => null, 'understood' => true, 'html' => $html . assistant_more(...$more)];
}
