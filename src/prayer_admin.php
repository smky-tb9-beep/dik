<?php
/** Field name on admin_prayer.php for one adjustment (flat: request_strings_only() drops arrays). */
function prayer_adj_field(string $fiqh, string $prayer): string
{
    return "adj_{$fiqh}_$prayer";
}

/** Validates every field first and writes nothing unless all are whole numbers in range. Blank or missing = 0. */
function prayer_settings_save(array $post): void
{
    $msg = t('Adjustments must be whole minutes from -30 to 30.');
    $int = function ($v) use ($msg): string {
        $v = trim((string)($v ?? ''));
        if ($v === '') return '0';
        if (!preg_match('/^[+-]?\d{1,3}$/', $v) || abs((int)$v) > 30) throw new InvalidArgumentException($msg);
        return (string)(int)$v;
    };
    $kv = [];
    foreach (array_keys(PRAYER_FIQH) as $f) {
        foreach (PRAYERS as $p) $kv["prayer_adj.$f.$p"] = $int($post[prayer_adj_field($f, $p)] ?? null);
    }
    setting_set_many($kv);
}

function prayer_settings_reset(): void
{
    prayer_settings_save([]);
}
