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
