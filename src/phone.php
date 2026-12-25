<?php
/** Pakistani numbers to a comparable form: mobiles as 03XXXXXXXXX, landlines digits-only. */
function normalize_phone(?string $raw): ?string
{
    $d = preg_replace('/\D/', '', (string)$raw);
    if (strpos($d, '0092') === 0) $d = substr($d, 4);
    elseif (strpos($d, '92') === 0 && strlen($d) >= 11) $d = substr($d, 2);
    if ($d !== '' && $d[0] !== '0') $d = '0' . $d;
    return strlen($d) >= 7 ? substr($d, 0, 15) : null;
}

/** WhatsApp click-to-chat URL for Pakistani mobile numbers (03XX-XXXXXXX), or null for landlines/invalid. */
function whatsapp_url(?string $raw): ?string
{
    $norm = normalize_phone($raw);
    if ($norm === null || !preg_match('/^03\d{9}$/', $norm)) return null;
    return 'https://wa.me/92' . substr($norm, 1);
}

/** Google Maps turn-by-turn directions URL for coordinates, or null. */
function directions_url($lat, $lng): ?string
{
    if ($lat === null || $lng === null || !is_numeric($lat) || !is_numeric($lng)) return null;
    return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode((string)$lat . ',' . (string)$lng);
}
