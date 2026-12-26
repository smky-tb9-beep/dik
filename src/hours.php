<?php
/** Opening hours are always saved one way: "Mon-Sat 9am-5:30pm", "Fri 9am-1pm", "Mon-Fri 24 hours" or "24/7". */
const HOURS_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

function hours_time(int $min): string
{
    $h = intdiv($min, 60) % 24;
    return ($h % 12 ?: 12) . ($min % 60 ? sprintf(':%02d', $min % 60) : '') . ($h < 12 ? 'am' : 'pm');
}

/** [first day 0-6, last day 0-6, opens, closes] in minutes (0 and 1440 = all day), or null when the text does not say all of it. */
function hours_parse(?string $text): ?array
{
    $text = strtolower(trim((string)$text));
    if ($text === '24/7') return [0, 6, 0, 1440];
    $time = '(\d{1,2})(?::(\d{2}))?\s*(am|pm)?';
    if (!preg_match('~^([a-z]{2,9})(?:\s*(?:-|–|to)\s*([a-z]{2,9}))?,?\s+(?:(24 hours)|' . $time . '\s*(?:-|–|to)\s*' . $time . ')$~u', $text, $m)) return null;
    $day = function (string $d): ?int {
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $full) if (strpos($full, $d) === 0) return $i;
        return null;
    };
    $from = $day($m[1]);
    $to = ($m[2] ?? '') === '' ? $from : $day($m[2]);
    if ($from === null || $to === null) return null;
    if (($m[3] ?? '') !== '') return [$from, $to, 0, 1440];
    $minutes = function (string $h, string $i, string $ap): ?int {
        if ($ap === '' && $i === '') return null; // "9-5": morning or evening?
        if ((int)$i > 59 || (int)$h > ($ap === '' ? 24 : 12) || ($ap !== '' && (int)$h === 0)) return null;
        return (($ap === '' ? (int)$h : (int)$h % 12 + ($ap === 'pm' ? 12 : 0)) * 60 + (int)$i) % 1440;
    };
    $open = $minutes($m[4], $m[5], $m[6]);
    $close = $minutes($m[7], $m[8] ?? '', $m[9] ?? '');
    if (($m[6] === '') !== (($m[9] ?? '') === '')) return null; // "9:00-5pm"
    return $open === null || $close === null || $open === $close ? null : [$from, $to, $open, $close];
}

function hours_format(array $p): string
{
    [$from, $to, $open, $close] = $p;
    if ($close === 1440) $time = '24 hours';
    else $time = hours_time($open) . '-' . hours_time($close);
    if ($close === 1440 && ($to + 1) % 7 === $from) return '24/7';
    return HOURS_DAYS[$from] . ($from === $to ? '' : '-' . HOURS_DAYS[$to]) . " $time";
}

/** Imported text in our pattern when it can be read, else as it came. */
function hours_tidy(?string $text): ?string
{
    $p = hours_parse($text);
    return $p ? hours_format($p) : $text;
}

/** '' => null, else our pattern, or an error. */
function hours_clean(string $text): ?string
{
    if (trim($text) === '') return null;
    $p = hours_parse($text);
    if (!$p) throw new InvalidArgumentException(t('Write opening hours like Mon-Sat 9am-9pm, or 24/7.'));
    return hours_format($p);
}

/** Turns the four dropdowns of hours_fields() into $d['hours']; with "keep" there is no 'hours' key, so nothing changes. */
function hours_post(array $d): array
{
    if (!isset($d['hours_from'])) return $d;
    $v = [];
    foreach (['hours_from', 'hours_to', 'hours_open', 'hours_close'] as $k) $v[] = (string)($d[$k] ?? '');
    unset($d['hours']);
    if ($v === ['keep', '', '', '']) return $d;
    if ($v === ['', '', '', '']) return ['hours' => ''] + $d;
    $all = $v[2] === '24h';
    $in = function (string $x, int $max): bool { return ctype_digit($x) && (int)$x <= $max; };
    if (!$in($v[0], 6) || !$in($v[1], 6) || (!$all && (!$in($v[2], 1439) || !$in($v[3], 1439)))) throw new InvalidArgumentException(t('Opening hours: choose the first day, last day, opening time and closing time.'));
    if (!$all && $v[2] === $v[3]) throw new InvalidArgumentException(t('Opening and closing time cannot be the same.'));
    return ['hours' => hours_format([(int)$v[0], (int)$v[1], $all ? 0 : (int)$v[2], $all ? 1440 : (int)$v[3]])] + $d;
}

/** Dropdowns for opening hours. $post refills them after an error; $keep: an old text we cannot read may stay as it is. */
function hours_fields(?string $value, array $post = [], bool $keep = true): string
{
    $value = trim((string)$value);
    $p = hours_parse($value);
    $sel = $p ? [(string)$p[0], (string)$p[1], $p[3] === 1440 ? '24h' : (string)$p[2], $p[3] === 1440 ? '' : (string)$p[3]] : [$keep && $value !== '' ? 'keep' : '', '', '', ''];
    if (isset($post['hours_from'])) foreach (['hours_from', 'hours_to', 'hours_open', 'hours_close'] as $i => $k) $sel[$i] = (string)($post[$k] ?? '');
    $days = array_map('t', HOURS_DAYS);
    $times = [];
    for ($m = 0; $m < 1440; $m += 30) $times[$m] = hours_time($m);
    foreach ([2, 3] as $i) if (ctype_digit($sel[$i]) && $sel[$i] < 1440) $times[(int)$sel[$i]] = hours_time((int)$sel[$i]); // 9:15am from an import
    ksort($times);
    $select = function (string $name, string $label, array $options, string $chosen): string {
        $html = '<select name="' . $name . '" aria-label="' . e(t('Opening hours') . ': ' . $label) . '"><option value="">' . e($label) . '</option>';
        foreach ($options as $k => $text) $html .= '<option value="' . $k . '"' . ((string)$k === $chosen ? ' selected' : '') . '>' . e($text) . '</option>';
        return $html . '</select>';
    };
    return '<fieldset class="hours full"><legend>' . e(t('Opening hours')) . '</legend>'
        . $select('hours_from', t('First day'), ($keep && $value !== '' && !$p ? ['keep' => t('Keep: {text}', ['text' => $value])] : []) + $days, $sel[0])
        . $select('hours_to', t('Last day'), $days, $sel[1])
        . $select('hours_open', t('Opens'), ['24h' => t('Open 24 hours')] + $times, $sel[2])
        . $select('hours_close', t('Closes'), $times, $sel[3]) . '</fieldset>';
}
