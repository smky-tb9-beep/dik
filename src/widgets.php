<?php
function http_get(string $url): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'DIS-directory/1.0']);
    $body = curl_exec($ch);
    $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    curl_close($ch);
    return $ok && is_string($body) ? $body : null;
}

/** Fresh cache -> fetch -> stale cache -> null. A slow or dead API never breaks the page. */
function cached_json(string $url, int $ttlSeconds, ?callable $fetch = null): ?array
{
    $file = CACHE_DIR . '/' . sha1($url) . '.json';
    clearstatcache(true, $file);
    $cached = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    if (is_array($cached) && filemtime($file) > time() - $ttlSeconds) return $cached;

    $body = ($fetch ?? 'http_get')($url);
    $data = is_string($body) ? json_decode($body, true) : null;
    if (is_array($data)) {
        if (!is_dir(CACHE_DIR)) mkdir(CACHE_DIR, 0775, true);
        file_put_contents($file, $body, LOCK_EX);
        return $data;
    }
    if (is_array($cached)) {
        touch($file, time() - $ttlSeconds + 300); // back off 5 min so a dead API doesn't slow every page view
        return $cached;
    }
    return null;
}

function weather_label(int $code): string
{
    if ($code === 0) return 'Clear';
    if ($code >= 1 && $code <= 3) return 'Partly cloudy';
    if ($code === 45 || $code === 48) return 'Fog';
    if ($code >= 51 && $code <= 67) return 'Rain';
    if ($code >= 71 && $code <= 77) return 'Snow';
    if ($code >= 80 && $code <= 82) return 'Showers';
    if ($code >= 95 && $code <= 99) return 'Thunderstorm';
    return '—';
}

function weather_now(): ?array
{
    $j = cached_json('https://api.open-meteo.com/v1/forecast?latitude=' . DIK_LAT . '&longitude=' . DIK_LNG
        . '&current=temperature_2m,weather_code&timezone=Asia/Karachi', 1800);
    if (!isset($j['current']['temperature_2m'], $j['current']['weather_code'])) return null;
    $code = (int)$j['current']['weather_code'];
    return ['temp' => (float)$j['current']['temperature_2m'], 'code' => $code, 'label' => weather_label($code)];
}

/** fiqh => [Aladhan method, Asr school]. Display order. Jafaria is Aladhan's Shia Ithna-Ashari method. */
const PRAYER_FIQH = ['hanafi' => [1, 1], 'jafaria' => [0, 0], 'ahle_hadith' => [1, 0]];
const PRAYERS = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];

function fiqh_label(string $fiqh): string
{
    return ['hanafi' => t('Hanafi'), 'jafaria' => t('Jafaria'), 'ahle_hadith' => t('Ahl-e-Hadith')][$fiqh] ?? $fiqh;
}

function prayer_url(string $dmy, string $fiqh = 'hanafi'): string
{
    [$method, $school] = PRAYER_FIQH[$fiqh] ?? PRAYER_FIQH['hanafi'];
    return 'https://api.aladhan.com/v1/timings/' . $dmy . '?latitude=' . DIK_LAT . '&longitude=' . DIK_LNG . "&method=$method&school=$school";
}

/** 'HH:MM' moved by $min minutes, wrapping within the day. */
function prayer_shift(string $hm, int $min): string
{
    $t = ((int)substr($hm, 0, 2) * 60 + (int)substr($hm, 3, 2) + $min) % 1440;
    if ($t < 0) $t += 1440;
    return sprintf('%02d:%02d', intdiv($t, 60), $t % 60);
}

/** Admin minute adjustment for one prayer: -30..30, anything else counts as 0 or is clamped. */
function prayer_adjustment(string $fiqh, string $prayer): int
{
    $v = setting_get("prayer_adj.$fiqh.$prayer", '0');
    return preg_match('/^-?\d+$/', $v) ? max(-30, min(30, (int)$v)) : 0;
}

/** Times for today (Hanafi by default) plus the admin's adjustments; if the API is down, yesterday's (about a minute off). */
function prayer_today(string $fiqh = 'hanafi', ?callable $fetch = null): ?array
{
    $j = cached_json(prayer_url(date('d-m-Y'), $fiqh), 86400, $fetch);
    if (!isset($j['data']['timings'])) {
        $j = cached_json(prayer_url(date('d-m-Y', strtotime('-1 day')), $fiqh), 2 * 86400, function () { return null; });
    }
    $t = $j['data']['timings'] ?? null;
    if (!is_array($t)) return null;
    $out = [];
    foreach (['Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $k) {
        if (!isset($t[$k])) return null;
        $out[$k] = substr($t[$k], 0, 5);
        if ($k !== 'Sunrise') $out[$k] = prayer_shift($out[$k], prayer_adjustment($fiqh, $k));
    }
    return $out;
}

/** fiqh => times or null, in display order. */
function prayer_all(?callable $fetch = null): array
{
    // once one lookup fails, skip the network for the rest of this request: one timeout, not three
    $down = false;
    $once = function (string $url) use (&$down, $fetch): ?string {
        if ($down) return null;
        $body = ($fetch ?? 'http_get')($url);
        $down = $body === null;
        return $body;
    };
    $all = [];
    foreach (array_keys(PRAYER_FIQH) as $f) $all[$f] = prayer_today($f, $once);
    return $all;
}

/** Name of the next prayer after $now ('HH:MM'); after Isha it is tomorrow's Fajr. Sunrise is not a prayer. */
function next_prayer(array $times, string $now): string
{
    foreach (['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $p) {
        if (isset($times[$p]) && $times[$p] > $now) return $p;
    }
    return 'Fajr';
}

/** Soonest upcoming prayer across the fiqh that have times; minutes count across midnight. null if none have times. */
function prayer_soonest(array $all, string $now): ?array
{
    $nowMin = (int)substr($now, 0, 2) * 60 + (int)substr($now, 3, 2);
    $best = null;
    foreach ($all as $fiqh => $times) {
        if (!$times) continue;
        $p = next_prayer($times, $now);
        $min = ((int)substr($times[$p], 0, 2) * 60 + (int)substr($times[$p], 3, 2) - $nowMin + 1440) % 1440;
        if ($best === null || $min < $best['minutes']) $best = ['fiqh' => $fiqh, 'prayer' => $p, 'minutes' => $min];
    }
    return $best;
}

function prayer_countdown_text(array $s): string
{
    $vars = ['prayer' => t($s['prayer']), 'fiqh' => fiqh_label($s['fiqh']), 'h' => intdiv($s['minutes'], 60), 'm' => $s['minutes'] % 60];
    return $s['minutes'] >= 60 ? t('Next: {prayer} in {h} h {m} min ({fiqh})', $vars) : t('Next: {prayer} in {m} min ({fiqh})', $vars);
}

/** What public/prayer.js needs to keep the countdown and highlights current without a reload. */
function prayer_countdown_data(array $all): array
{
    $d = ['times' => array_filter($all), 'labels' => [], 'names' => [],
        'h' => t('Next: {prayer} in {h} h {m} min ({fiqh})'), 'm' => t('Next: {prayer} in {m} min ({fiqh})')];
    foreach (array_keys($all) as $f) $d['labels'][$f] = fiqh_label($f);
    foreach (PRAYERS as $p) $d['names'][$p] = t($p);
    return $d;
}

function weather_icon(int $code): string
{
    if ($code === 0) return 'sun';
    if ($code <= 3) return 'cloud-sun';
    if ($code === 45 || $code === 48) return 'cloud-fog';
    if ($code >= 71 && $code <= 77) return 'cloud-snow';
    if ($code >= 95) return 'cloud-lightning';
    if ($code >= 51) return 'cloud-rain';
    return 'cloud';
}
