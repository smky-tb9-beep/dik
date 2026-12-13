<?php
// Hijri dates by the tabular (arithmetic) Islamic calendar. Pakistan follows moon sighting, so the admin's
// hijri_offset setting (-2..2 days) lines it up with Ruet-e-Hilal.

const HIJRI_MONTHS = ['Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Thani', 'Jumada al-Ula', 'Jumada al-Akhirah',
    'Rajab', 'Shaban', 'Ramadan', 'Shawwal', 'Dhul Qadah', 'Dhul Hijjah'];

/** "month-day" => name, in Hijri year order. */
const ISLAMIC_DAYS = ['1-1' => 'Islamic New Year', '1-9' => '9 Muharram', '1-10' => 'Ashura', '2-20' => 'Chehlum',
    '3-12' => 'Eid Milad-un-Nabi', '7-27' => 'Shab-e-Miraj', '8-15' => 'Shab-e-Barat', '9-1' => 'Ramadan begins',
    '9-21' => 'Youm-e-Ali', '9-27' => 'Shab-e-Qadr', '10-1' => 'Eid ul-Fitr', '12-9' => 'Day of Arafah', '12-10' => 'Eid ul-Adha'];

function hijri_offset(): int
{
    $v = setting_get('hijri_offset', '0');
    return preg_match('/^-?\d+$/', $v) ? max(-2, min(2, (int)$v)) : 0;
}

/** 'Y-m-d' -> [day, month, year]. Integer Julian Day maths, so no calendar or intl extension is needed. */
function hijri_from_date(string $ymd, ?int $offset = null): array
{
    $offset = $offset ?? hijri_offset();
    [$Y, $M, $D] = array_map('intval', explode('-', date('Y-m-d', strtotime("$ymd $offset day"))));
    $a = intdiv(14 - $M, 12);
    $y = $Y + 4800 - $a;
    $m = $M + 12 * $a - 3;
    $jd = $D + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    $l = $jd - 1948440 + 10632;
    $n = intdiv($l - 1, 10631);
    $l = $l - 10631 * $n + 354;
    $j = intdiv(10985 - $l, 5316) * intdiv(50 * $l, 17719) + intdiv($l, 5670) * intdiv(43 * $l, 15238);
    $l = $l - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
    $month = intdiv(24 * $l, 709);
    return [$l - intdiv(709 * $month, 24), $month, 30 * $n + $j - 30];
}

function hijri_month_name(int $m): string
{
    return t(HIJRI_MONTHS[$m - 1]);
}

/** [3, 7, 1448] -> "3 Rajab 1448" / "3 رجب 1448". */
function hijri_format(array $h): string
{
    return $h[0] . ' ' . hijri_month_name($h[1]) . ' ' . $h[2];
}

/** Next Gregorian date of an Islamic day ("m-d"); today counts as 0 days. */
function hijri_next(string $key, string $fromYmd): array
{
    $offset = hijri_offset();
    for ($i = 0; $i <= 400; $i++) {
        $ymd = date('Y-m-d', strtotime("$fromYmd +$i day"));
        $h = hijri_from_date($ymd, $offset);
        if ($h[1] . '-' . $h[0] === $key) return ['date' => $ymd, 'days' => $i];
    }
    throw new InvalidArgumentException("Unknown Islamic day $key");
}

/** The soonest of ISLAMIC_DAYS from $fromYmd. */
function hijri_upcoming(string $fromYmd): array
{
    $best = null;
    foreach (array_keys(ISLAMIC_DAYS) as $key) {
        $n = hijri_next($key, $fromYmd);
        if ($best === null || $n['days'] < $best['days']) $best = ['key' => $key] + $n;
    }
    return $best;
}

/**
 * One Gregorian month as Monday-first weeks for public/calendar.php. Cells: null (padding) or
 * ['ymd', 'g' => day, 'h' => [d, m, y], 'today' => bool, 'day' => ISLAMIC_DAYS key or null]. A bad $ym means $today's month.
 */
function calendar_month(?string $ym, string $today): array
{
    if ($ym === null || !preg_match('/^(19|20)\d\d-(0[1-9]|1[0-2])$/', $ym)) $ym = substr($today, 0, 7); // 1900-2099 only
    $first = strtotime("$ym-01");
    $days = (int)date('t', $first);
    $offset = hijri_offset();
    $cells = array_fill(0, (int)date('N', $first) - 1, null);
    for ($d = 1; $d <= $days; $d++) {
        $ymd = sprintf('%s-%02d', $ym, $d);
        $h = hijri_from_date($ymd, $offset);
        $key = $h[1] . '-' . $h[0];
        $cells[] = ['ymd' => $ymd, 'g' => $d, 'h' => $h, 'today' => $ymd === $today, 'day' => isset(ISLAMIC_DAYS[$key]) ? $key : null];
    }
    while (count($cells) % 7) $cells[] = null;
    return ['ym' => $ym, 'prev' => date('Y-m', strtotime("$ym-01 -1 month")), 'next' => date('Y-m', strtotime("$ym-01 +1 month")),
        'weeks' => array_chunk($cells, 7)];
}
