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

/** "0300-1234567", "0966-123456" and other real Pakistani numbers in one pattern, or null when it is not one. */
function phone_format(?string $raw): ?string
{
    $n = (string)normalize_phone($raw);
    if (preg_match('/^0111\d{6}$/', $n)) return '111-' . substr($n, 4); // UAN
    if (!preg_match('/^(?:03\d{9}|0[24-9]\d{8,9}|0\d{2,3}111\d{6}|0800\d{5})$/', $n)) return null;
    return preg_match('/^0(?:3|800|9[2-9])/', $n) ? substr($n, 0, 4) . '-' . substr($n, 4) : $n;
}

function phone_clean(string $raw): string
{
    $phone = phone_format($raw);
    if ($phone === null) throw new InvalidArgumentException(t('Please enter a valid phone number, like 0300-1234567 or 0966-123456.'));
    return $phone;
}

/** Saved or imported numbers: only mobiles and D.I. Khan landlines are certain enough to rewrite. */
function phone_tidy(?string $raw): ?string
{
    return preg_match('/^(?:03\d{9}|0966\d{6})$/', (string)normalize_phone($raw)) ? phone_format($raw) : $raw;
}

/** The phone box of every form. An old saved number we cannot read is not blocked in the browser; the server checks changes. */
function phone_input(?string $value, bool $required = true, string $placeholder = '0300-1234567'): string
{
    $value = (string)$value;
    $pattern = $value !== '' && phone_format($value) === null && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ? ''
        : ' pattern="(\+?92|0092|0)?[ \-]?3\d{2}[ \-]?\d{7}|\(?(\+?92|0092|0)?[ \-]?[124-9][\d \(\)\-]{6,14}"';
    return '<input type="tel" dir="ltr" name="phone" maxlength="20"' . $pattern . ' title="' . e(t('Like 0300-1234567 or 0966-123456'))
        . '" placeholder="' . e($placeholder) . '" value="' . e($value) . '"' . ($required ? ' required' : '') . '>';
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
