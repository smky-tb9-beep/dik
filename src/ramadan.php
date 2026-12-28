<?php
// Sehri and iftar: Fajr and Maghrib from the source of the daily prayer times (src/widgets.php), a whole month at a time.

/** 'Y-m-d' => [sehri, iftar] for one normal month with the admin's minute changes, or null when the times cannot be had. */
function prayer_month(string $ym, string $fiqh, ?callable $fetch = null): ?array
{
    [$y, $m] = array_map('intval', explode('-', $ym));
    // the Asr school changes neither time, so Hanafi and Ahl-e-Hadith share one download
    $url = "https://api.aladhan.com/v1/calendar/$y/$m?latitude=" . DIK_LAT . '&longitude=' . DIK_LNG . '&method=' . PRAYER_FIQH[$fiqh][0];
    $whole = function ($j) use ($ym): bool { return is_array($j['data'] ?? null) && count($j['data']) === (int)date('t', strtotime("$ym-01")); };
    $rows = cached_json($url, 30 * 86400, function (string $url) use ($fetch, $whole): ?string {
        $body = ($fetch ?? 'http_get')($url);
        return $whole(json_decode((string)$body, true)) ? $body : null; // a broken answer must not be kept for a month
    });
    if (!$whole($rows)) return null;
    $rows = $rows['data'];
    $out = [];
    foreach ($rows as $i => $r) {
        $t = [];
        foreach (['sehri' => 'Fajr', 'iftar' => 'Maghrib'] as $k => $p) {
            $hm = substr((string)($r['timings'][$p] ?? ''), 0, 5);
            if (!preg_match('/^\d\d:\d\d$/', $hm)) return null;
            $t[$k] = prayer_shift($hm, prayer_adjustment($fiqh, $p));
        }
        $out[sprintf('%s-%02d', $ym, $i + 1)] = $t;
    }
    return $out;
}

/** @return array{sehri: string, iftar: string}|null for one day of any month */
function fast_times(string $ymd, string $fiqh, ?callable $fetch = null): ?array
{
    return prayer_month(substr($ymd, 0, 7), $fiqh, $fetch)[$ymd] ?? null;
}

/** What comes next at $now ('HH:MM') and in how many minutes. */
function fast_next(array $today, ?array $tomorrow, string $now): ?array
{
    $min = function (string $hm): int { return (int)substr($hm, 0, 2) * 60 + (int)substr($hm, 3, 2); };
    foreach (['sehri', 'iftar'] as $k) if ($min($today[$k]) > $min($now)) return ['what' => $k, 'minutes' => $min($today[$k]) - $min($now)];
    return $tomorrow ? ['what' => 'sehri', 'minutes' => $min($tomorrow['sehri']) + 1440 - $min($now)] : null;
}

/** This Ramadan or the next one. 'open' from 30 days before it until the day of Eid ul-Fitr. */
function ramadan_window(string $today): array
{
    $hy = hijri_from_date($today)[2];
    if ($today > hijri_month_start($hy, 10)['date']) $hy++;
    $s = hijri_month_start($hy, 9);
    return ['hy' => $hy, 'starts' => $s['date'], 'ends' => hijri_month_start($hy, 10)['date'], 'confirmed' => $s['confirmed'],
        'open' => day_number($today) >= day_number($s['date']) - 30];
}

/** One row a day; 30 rows until Eid is confirmed. null when any day is missing: half a table would mislead. */
function ramadan_table(int $hy, string $fiqh, ?callable $fetch = null): ?array
{
    $first = day_number(hijri_month_start($hy, 9)['date']);
    $eid = hijri_month_start($hy, 10);
    $days = $eid['confirmed'] ? day_number($eid['date']) - $first : 30;
    $out = $months = [];
    for ($i = 0; $i < $days; $i++) {
        $ymd = day_date($first + $i);
        $ym = substr($ymd, 0, 7);
        $months[$ym] = $months[$ym] ?? prayer_month($ym, $fiqh, $fetch);
        if ($months[$ym] === null) return null;
        $out[] = ['day' => $i + 1, 'date' => $ymd] + $months[$ym][$ymd];
    }
    return $out;
}

/** '18:07' -> "6:07pm", kept in order inside Urdu text. */
function fast_clock(string $hm): string
{
    return "\u{2066}" . hours_time((int)substr($hm, 0, 2) * 60 + (int)substr($hm, 3, 2)) . "\u{2069}";
}
