<?php
// Hijri dates. Pakistan follows moon sighting, so the admin confirms each month as Ruet-e-Hilal announces it
// (hijri_months); the months in between and after follow the tabular (arithmetic) Islamic calendar.

const HIJRI_MONTHS = ['Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Thani', 'Jumada al-Ula', 'Jumada al-Akhirah',
    'Rajab', 'Shaban', 'Ramadan', 'Shawwal', 'Dhul Qadah', 'Dhul Hijjah'];

/** "month-day" => name, in Hijri year order. */
const ISLAMIC_DAYS = ['1-1' => 'Islamic New Year', '1-9' => '9 Muharram', '1-10' => 'Ashura', '2-20' => 'Chehlum',
    '3-12' => 'Eid Milad-un-Nabi', '7-27' => 'Shab-e-Miraj', '8-15' => 'Shab-e-Barat', '9-1' => 'Ramadan begins',
    '9-21' => 'Youm-e-Ali', '9-27' => 'Shab-e-Qadr', '10-1' => 'Eid ul-Fitr', '12-9' => 'Day of Arafah', '12-10' => 'Eid ul-Adha'];

/** The old "days to add" setting. Only used until the first month is confirmed. */
function hijri_offset(): int
{
    $v = setting_get('hijri_offset', '0');
    return preg_match('/^-?\d+$/', $v) ? max(-2, min(2, (int)$v)) : 0;
}

/** Days since 1970 and back, in UTC so that every day has 24 hours. */
function day_number(string $ymd): int
{
    return (int)(strtotime("$ymd UTC") / 86400);
}

function day_date(int $n): string
{
    return gmdate('Y-m-d', $n * 86400);
}

/** Confirmed months: year * 12 + month - 1 => day number of the 1st, in order. Read once per request. */
function hijri_rows(bool $forget = false): array
{
    static $rows = null;
    if ($forget) $rows = null;
    if ($rows === null) {
        $rows = [];
        foreach (db()->query('SELECT hy, hm, starts_on FROM hijri_months ORDER BY hy, hm') as $r) $rows[$r['hy'] * 12 + $r['hm'] - 1] = day_number($r['starts_on']);
    }
    return $rows;
}

/** Day number of the 1st of month $i by the plain calculation. */
function hijri_calculated(int $i): int
{
    [$y, $m] = [intdiv($i, 12), $i % 12];
    return intdiv(59 * $m + 1, 2) + ($y - 1) * 354 + intdiv(3 + 11 * $y, 30) + 1948440 - 2440588;
}

/** Day number of the 1st of month $i: confirmed, or fitted to the confirmed months around it so that every month has 29 or 30 days. */
function hijri_start(int $i): int
{
    $rows = hijri_rows();
    if (isset($rows[$i])) return $rows[$i];
    $calc = hijri_calculated($i);
    if (!$rows) return $calc - hijri_offset();
    $before = $after = null;
    foreach ($rows as $k => $n) {
        if ($k < $i) $before = $k;
        elseif ($after === null) $after = $k;
    }
    if ($before === null) return $calc + $rows[$after] - hijri_calculated($after);
    $start = $calc + $rows[$before] - hijri_calculated($before);
    if ($after === null) return $start;
    $left = $after - $i;
    return max($rows[$after] - 30 * $left, min($rows[$after] - 29 * $left, $start));
}

/** @return array{date: string, confirmed: bool} */
function hijri_month_start(int $hy, int $hm): array
{
    $i = $hy * 12 + $hm - 1;
    return ['date' => day_date(hijri_start($i)), 'confirmed' => isset(hijri_rows()[$i])];
}

/** Is this date certain? A 30th day is not until the next month is confirmed. */
function hijri_confirmed(string $ymd): bool
{
    [$d, $m, $y] = hijri_from_date($ymd);
    $i = $y * 12 + $m - 1;
    return isset(hijri_rows()[$i]) && ($d < 30 || isset(hijri_rows()[$i + 1]));
}

/** Can month $i start on day $n? Within 2 days of the calculation, and 29 or 30 days for every month between it and its confirmed neighbours. */
function hijri_possible(int $i, int $n): bool
{
    if (abs($n - hijri_calculated($i)) > 2) return false;
    foreach (hijri_rows() as $k => $start) {
        $months = abs($k - $i);
        $days = $k < $i ? $n - $start : $start - $n;
        if ($days < 29 * $months || $days > 30 * $months) return false;
    }
    return true;
}

/** The month the admin should confirm now, with the dates it can start on; null when there is nothing to ask. */
function hijri_question(string $today): ?array
{
    [$d, $m, $y] = hijri_from_date($today);
    $i = $y * 12 + $m - 1;
    if (isset(hijri_rows()[$i])) {
        if ($d < 29 || isset(hijri_rows()[++$i])) return null;
    }
    $n = hijri_start($i);
    $dates = array_filter([$n - 1, $n, $n + 1], function (int $n) use ($i): bool { return hijri_possible($i, $n); });
    return ['hy' => intdiv($i, 12), 'hm' => $i % 12 + 1, 'dates' => array_map('day_date', array_values($dates))];
}

function hijri_confirm(int $hy, int $hm, string $ymd): void
{
    $i = $hy * 12 + $hm - 1;
    $real = preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $ymd, $p) && checkdate((int)$p[2], (int)$p[3], (int)$p[1]);
    if (!$real || $hm < 1 || $hm > 12 || isset(hijri_rows()[$i]) || !hijri_possible($i, day_number($ymd))) {
        throw new FieldException('starts_on', t('This month cannot start on that date. Please choose one of the dates shown.'));
    }
    db()->prepare('INSERT INTO hijri_months (hy, hm, starts_on) VALUES (?, ?, ?)')->execute([$hy, $hm, $ymd]);
    hijri_rows(true);
}

/** Takes back the newest answer. */
function hijri_undo(): void
{
    db()->exec('DELETE FROM hijri_months ORDER BY hy DESC, hm DESC LIMIT 1');
    hijri_rows(true);
}

/** Today for the app. */
function hijri_today(): array
{
    $today = date('Y-m-d');
    $h = hijri_from_date($today);
    return ['day' => $h[0], 'month' => $h[1], 'year' => $h[2], 'label' => hijri_format($h), 'confirmed' => hijri_confirmed($today)];
}

/**
 * 'Y-m-d' -> [day, month, year], by the confirmed months. With $offset it is the plain calculation, that many days on:
 * integer Julian Day maths, so no calendar or intl extension is needed.
 */
function hijri_from_date(string $ymd, ?int $offset = null): array
{
    if ($offset === null) {
        $n = day_number($ymd);
        [, $m, $y] = hijri_from_date($ymd, 0);
        $i = $y * 12 + $m - 1;
        while (hijri_start($i) > $n) $i--;
        while (hijri_start($i + 1) <= $n) $i++;
        return [$n - hijri_start($i) + 1, $i % 12 + 1, intdiv($i, 12)];
    }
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
    if (!isset(ISLAMIC_DAYS[$key])) throw new InvalidArgumentException("Unknown Islamic day $key");
    [$m, $d] = array_map('intval', explode('-', $key));
    $from = day_number($fromYmd);
    $y = hijri_from_date($fromYmd)[2];
    do $n = hijri_start($y++ * 12 + $m - 1) + $d - 1; while ($n < $from);
    return ['date' => day_date($n), 'days' => $n - $from];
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
    if ($ym === null || !preg_match('/^(19|20)\d\d-(0[1-9]|1[0-2])$/D', $ym)) $ym = substr($today, 0, 7); // 1900-2099 only
    $first = strtotime("$ym-01");
    $days = (int)date('t', $first);
    $cells = array_fill(0, (int)date('N', $first) - 1, null);
    for ($d = 1; $d <= $days; $d++) {
        $ymd = sprintf('%s-%02d', $ym, $d);
        $h = hijri_from_date($ymd);
        $key = $h[1] . '-' . $h[0];
        $cells[] = ['ymd' => $ymd, 'g' => $d, 'h' => $h, 'today' => $ymd === $today, 'day' => isset(ISLAMIC_DAYS[$key]) ? $key : null];
    }
    while (count($cells) % 7) $cells[] = null;
    return ['ym' => $ym, 'prev' => date('Y-m', strtotime("$ym-01 -1 month")), 'next' => date('Y-m', strtotime("$ym-01 +1 month")),
        'weeks' => array_chunk($cells, 7)];
}
