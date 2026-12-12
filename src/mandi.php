<?php
function mandi_items(): array
{
    return db()->query('SELECT * FROM mandi_items ORDER BY sort, id')->fetchAll();
}

function mandi_price(string $v): ?string
{
    $v = trim($v);
    if ($v === '') return null;
    if (!is_numeric($v) || (float)$v < 0 || (float)$v > 999999) throw new InvalidArgumentException(t('Prices must be positive numbers.'));
    return number_format((float)$v, 2, '.', '');
}

/** Saves one day's rates: [item_id => ['min' => '', 'max' => '']]. Empty = not traded; both empty removes the row. */
function mandi_save_day(string $date, array $prices): void
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d', strtotime('+1 day'))) throw new InvalidArgumentException(t('Please choose a valid date.'));
    $valid = array_column(mandi_items(), 'id');
    $db = db();
    $db->beginTransaction();
    try {
        foreach ($prices as $itemId => $p) {
            if (!in_array((int)$itemId, array_map('intval', $valid), true)) continue;
            $min = mandi_price((string)($p['min'] ?? ''));
            $max = mandi_price((string)($p['max'] ?? ''));
            if ($min !== null && $max !== null && (float)$min > (float)$max) throw new InvalidArgumentException(t('Lowest price cannot be more than highest price.'));
            if ($min === null && $max === null) {
                $db->prepare('DELETE FROM mandi_rates WHERE item_id = ? AND rate_date = ?')->execute([(int)$itemId, $date]);
                continue;
            }
            $db->prepare('INSERT INTO mandi_rates (item_id, rate_date, price_min, price_max) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE price_min = VALUES(price_min), price_max = VALUES(price_max)')
                ->execute([(int)$itemId, $date, $min, $max]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

/** ['date' => 'Y-m-d', 'rows' => [...]] for the newest date with any rates, or null. */
function mandi_latest(): ?array
{
    $date = db()->query('SELECT MAX(rate_date) FROM mandi_rates')->fetchColumn();
    if (!$date) return null;
    return ['date' => $date, 'rows' => mandi_day($date)];
}

function mandi_day(string $date): array
{
    $q = db()->prepare('SELECT i.*, r.price_min, r.price_max FROM mandi_rates r JOIN mandi_items i ON i.id = r.item_id
        WHERE r.rate_date = ? ORDER BY i.sort, i.id');
    $q->execute([$date]);
    return $q->fetchAll();
}

function mandi_name(array $item): string
{
    return lang() === 'ur' ? $item['name_ur'] : $item['name_en'];
}

function mandi_unit(array $item): string
{
    return lang() === 'ur' ? $item['unit_ur'] : $item['unit_en'];
}

function mandi_range(?string $min, ?string $max): string
{
    $f = function ($v) { return $v === null ? null : rtrim(rtrim(number_format((float)$v, 2, '.', ','), '0'), '.'); };
    if ($min !== null && $max !== null && $min !== $max) return $f($min) . ' – ' . $f($max);
    return (string)($f($min) ?? $f($max));
}
