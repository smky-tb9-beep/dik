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

function prayer_url(string $dmy): string
{
    return 'https://api.aladhan.com/v1/timings/' . $dmy . '?latitude=' . DIK_LAT . '&longitude=' . DIK_LNG . '&method=1&school=1';
}

/** Hanafi times (Karachi method, Hanafi Asr) for today; if the API is down, yesterday's (about a minute off). */
function prayer_today(?callable $fetch = null): ?array
{
    $j = cached_json(prayer_url(date('d-m-Y')), 86400, $fetch);
    if (!isset($j['data']['timings'])) {
        $j = cached_json(prayer_url(date('d-m-Y', strtotime('-1 day'))), 2 * 86400, function () { return null; });
    }
    $t = $j['data']['timings'] ?? null;
    if (!is_array($t)) return null;
    $out = [];
    foreach (['Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $k) {
        if (!isset($t[$k])) return null;
        $out[$k] = substr($t[$k], 0, 5);
    }
    return $out;
}

/** Name of the next prayer after $now ('HH:MM'); after Isha it is tomorrow's Fajr. Sunrise is not a prayer. */
function next_prayer(array $times, string $now): string
{
    foreach (['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'] as $p) {
        if (isset($times[$p]) && $times[$p] > $now) return $p;
    }
    return 'Fajr';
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
