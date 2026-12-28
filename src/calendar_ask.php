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
    'roza', 'rozay', 'roze', 'kholne', 'rakhne', 'band', 'karne', 'ہوگی', 'ہوگا', 'ہو', 'گی', 'گا', 'رہی', 'رہا', 'ختم', 'شروع', 'اگلی', 'اگلا', 'آنے', 'والی', 'سرکاری', 'عام', 'تاریخ', 'کتنے', 'کتنی', 'بجے', 'سے', 'روزہ', 'روزے', 'کھولنے', 'بند', 'کرنے', 'شہر', 'ہوتی', 'ہوتا', 'اس', 'is'];

/**
 * Is this a calendar question, and which? null when it is about anything else ("iftar ke liye restaurant").
 * kind: fast | holiday | events | date. from/to: the days asked about, null when none were named. one: a single day.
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
    foreach (TOWN_WORDS as $k => $words) if ($take($words)) $kind = $kind ?? $k;
    if ($kind === null && $named === null) return null;
    if ($named !== null) {
        for ($y = (int)date('Y'); !checkdate((int)substr($named, 0, 2), (int)substr($named, 3), $y) || day_number("$y-$named") < $today; $y++);
        $range = [day_number("$y-$named"), day_number("$y-$named")];
    } elseif ($take(['day after tomorrow', 'parson', 'parso', 'پرسوں'])) $range = [$today + 2, $today + 2];
    elseif ($take(['tomorrow', 'kal', 'کل'])) $range = [$today + 1, $today + 1];
    elseif ($take(['next week', 'agle hafte', 'agle hafta', 'اگلے ہفتے'])) $range = [$today + 7, $today + 13];
    elseif ($take(['this week', 'is hafte', 'is hafta', 'اس ہفتے'])) $range = [$today, $today + 6];
    elseif ($take(['this month', 'is mahine', 'is maheene', 'اس مہینے', 'اس ماہ'])) $range = [$today, day_number(date('Y-m-t'))];
    elseif ($take(['today', 'tonight', 'aaj', 'آج'])) $range = [$today, $today];
    else foreach (TOWN_WEEKDAYS as $i => $names) if ($take($names)) {
        $n = $today + ($i + 8 - (int)date('N')) % 7;
        $range = [$n, $n];
        break;
    }
    $days = [];
    foreach ($lex['calendar_days'] as $keys => $syn) if ($take($syn)) $days = array_merge($days, explode(',', $keys));
    $fiqh = null;
    foreach ($lex['fiqh'] as $f => $syn) if ($take($syn)) $fiqh = $fiqh ?? $f;
    $left = array_diff(explode(' ', $text), $lex['stop'], TOWN_FILLER, ['']);
    if ($left) return null;
    return ['kind' => $kind ?? 'date', 'from' => $range ? day_date($range[0]) : null, 'to' => $range ? day_date($range[1]) : null, 'one' => $range && $range[0] === $range[1],
        'days' => array_values(array_unique($days)), 'fiqh' => $fiqh];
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
        return ['intent' => 'prayer', 'category' => null, 'understood' => true, 'html' => $html];
    }

    if ($p['kind'] === 'events') {
        $events = events_between($from, $p['to'] ?? day_date(day_number($today) + 60));
        $html = $events ? $say(t('Events in town:')) . '<ul class="list">' : $say(t('No events listed for those days.'));
        foreach ($events as $x) $html .= '<li class="row"><span class="main"><strong><a href="notice.php?id=' . $x['id'] . '">' . e($x['title']) . '</a></strong><span class="meta">' . e(implode(' · ', array_filter([$x['when'], $x['place']]))) . '</span></span></li>';
        $html .= $events ? '</ul>' : '';
        return ['intent' => 'calendar', 'category' => null, 'understood' => true, 'html' => $html . assistant_more(...$more)];
    }

    foreach ($p['days'] as $key) $html .= $say(islamic_day_say($key, $today));
    if ($p['days'] && $p['from'] === null) { // "eid ki chutti": the days around it
        $n = day_number(hijri_next($p['days'][0], $today)['date']);
        [$p['from'], $p['to']] = [day_date(max(day_number($today), $n - 3)), day_date($n + 5)];
    }
    $line = function (array $h): string {
        return holiday_name($h) . ': ' . fmt_date($h['starts_on']) . ($h['ends_on'] === $h['starts_on'] ? '' : ' – ' . fmt_date($h['ends_on']));
    };
    $list = $p['from'] === null ? array_slice(holidays_between($today, day_date(day_number($today) + 400)), 0, 3) : holidays_between($p['from'], $p['to']);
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
    if (!$list && ($p['kind'] === 'holiday' || !empty($usual))) $html .= $say($p['from'] === null ? t('I have no holidays listed yet.') : ($p['one'] ? t('I have no holiday listed for that day.') : t('I have no holiday listed for those days.')));
    if ($p['one']) foreach ($day['events'] as $x) $html .= '<p dir="auto">' . e(t('Event in town')) . $comma . '<a href="notice.php?id=' . $x['id'] . '">' . e($x['title']) . '</a></p>';
    return ['intent' => 'calendar', 'category' => null, 'understood' => true, 'html' => $html . assistant_more(...$more)];
}
