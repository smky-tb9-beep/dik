<?php
/** Opening hours are always saved one way: "Mon-Thu 9am-5:30pm, Fri 9am-1pm", "Mon-Fri 24 hours" or "24/7". Two parts for one day mean a break. */
const HOURS_DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const HOURS_ROWS = 7;

function hours_time(int $min): string
{
    $h = intdiv($min, 60) % 24;
    return ($h % 12 ?: 12) . ($min % 60 ? sprintf(':%02d', $min % 60) : '') . ($h < 12 ? 'am' : 'pm');
}

/** Every part of the text as hours_part(), or null when any part is unclear or two parts overlap. */
function hours_parse(?string $text): ?array
{
    $parts = array_map('hours_part', preg_split('/[;,]\s*(?=[a-z])/i', trim((string)$text)));
    return in_array(null, $parts, true) || count($parts) > HOURS_ROWS || hours_overlap($parts) ? null : $parts;
}

function hours_overlap(array $parts): bool
{
    $week = 7 * 1440;
    $taken = [];
    foreach ($parts as [$from, $to, $open, $close]) {
        for ($i = 0; $i <= ($to - $from + 7) % 7; $i++) {
            $start = ($from + $i) % 7 * 1440 + $open;
            $end = $start + ($close > $open ? $close - $open : $close + 1440 - $open); // past midnight
            foreach ($taken as [$s, $e]) foreach ([-$week, 0, $week] as $shift) if ($start + $shift < $e && $end + $shift > $s) return true;
            $taken[] = [$start, $end];
        }
    }
    return false;
}

/** [first day 0-6, last day 0-6, opens, closes] in minutes (0 and 1440 = all day), or null when the text does not say all of it. */
function hours_part(string $text): ?array
{
    $text = strtolower(trim($text));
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

function hours_format(array $parts): string
{
    return implode(', ', array_map(function (array $p): string {
        [$from, $to, $open, $close] = $p;
        if ($close === 1440 && ($to + 1) % 7 === $from) return '24/7';
        return HOURS_DAYS[$from] . ($from === $to ? '' : '-' . HOURS_DAYS[$to]) . ' ' . ($close === 1440 ? '24 hours' : hours_time($open) . '-' . hours_time($close));
    }, $parts));
}

/** One line per part, for showing. */
function hours_lines(string $text): array
{
    return hours_parse($text) ? explode(', ', $text) : [$text];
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

/** The posted dropdown rows as lists of [first day, last day, opens, closes]; the first row's names have no number. */
function hours_rows(array $d): array
{
    $rows = [];
    for ($i = 1; $i <= HOURS_ROWS; $i++) {
        $n = $i === 1 ? '' : $i;
        $rows[] = array_map(function (string $k) use ($d, $n): string { return (string)($d["hours_$k$n"] ?? ''); }, ['from', 'to', 'open', 'close']);
    }
    return $rows;
}

/** Turns the dropdowns of hours_fields() into $d['hours']; with "keep" there is no 'hours' key, so nothing changes. */
function hours_post(array $d): array
{
    if (!isset($d['hours_from'])) return $d;
    unset($d['hours']);
    $rows = array_values(array_filter(hours_rows($d), function (array $r): bool { return implode('', $r) !== ''; }));
    if ($rows === [['keep', '', '', '']]) return $d;
    $in = function (string $x, int $max): bool { return ctype_digit($x) && (int)$x <= $max; };
    $parts = [];
    foreach ($rows as [$from, $to, $open, $close]) {
        $all = $open === '24h';
        if (!$in($from, 6) || !$in($to, 6) || (!$all && (!$in($open, 1439) || !$in($close, 1439)))) throw new InvalidArgumentException(t('Opening hours: choose the first day, last day, opening time and closing time.'));
        if (!$all && $open === $close) throw new InvalidArgumentException(t('Opening and closing time cannot be the same.'));
        $parts[] = [(int)$from, (int)$to, $all ? 0 : (int)$open, $all ? 1440 : (int)$close];
    }
    if (hours_overlap($parts)) throw new InvalidArgumentException(t('Opening hours: two rows cover the same day and time.'));
    return ['hours' => hours_format($parts)] + $d;
}

/** Dropdown rows for opening hours. $post refills them after an error; an old text we cannot read may stay as it is. */
function hours_fields(?string $value, array $post = []): string
{
    static $script = false;
    $value = trim((string)$value);
    $parts = hours_parse($value);
    $old = $value !== '' && !$parts;
    $rows = isset($post['hours_from']) ? hours_rows($post) : array_map(function (array $p): array {
        return [(string)$p[0], (string)$p[1], $p[3] === 1440 ? '24h' : (string)$p[2], $p[3] === 1440 ? '' : (string)$p[3]];
    }, $parts ?: []);
    if ($old && !$rows) $rows = [['keep', '', '', '']];
    $rows = array_pad($rows, HOURS_ROWS, ['', '', '', '']);
    $days = array_map('t', HOURS_DAYS);
    $times = [];
    for ($m = 0; $m < 1440; $m += 30) $times[$m] = hours_time($m);
    foreach ($rows as $r) foreach ([2, 3] as $i) if (ctype_digit($r[$i]) && $r[$i] < 1440) $times[(int)$r[$i]] = hours_time((int)$r[$i]); // 9:15am from an import
    ksort($times);
    $select = function (string $name, string $label, array $options, string $chosen): string {
        $html = '<select name="' . $name . '" aria-label="' . e(t('Opening hours') . ': ' . $label) . '"><option value="">' . e($label) . '</option>';
        foreach ($options as $k => $text) $html .= '<option value="' . $k . '"' . ((string)$k === $chosen ? ' selected' : '') . '>' . e($text) . '</option>';
        return $html . '</select>';
    };
    $html = '';
    foreach ($rows as $i => $r) {
        $n = $i ? $i + 1 : '';
        $html .= '<div class="hours-row"' . ($i && implode('', $r) === '' ? ' hidden' : '') . '>'
            . $select("hours_from$n", t('First day'), ($old && !$i ? ['keep' => t('Keep: {text}', ['text' => $value])] : []) + $days, $r[0])
            . $select("hours_to$n", t('Last day'), $days, $r[1])
            . $select("hours_open$n", t('Opens'), ['24h' => t('Open 24 hours')] + $times, $r[2])
            . $select("hours_close$n", t('Closes'), $times, $r[3])
            . '<button type="button" class="secondary sm" data-hours-clear aria-label="' . e(t('Remove these hours')) . '" title="' . e(t('Remove these hours')) . '">' . icon('x') . '</button></div>';
    }
    $html = '<fieldset class="hours full"><legend>' . e(t('Opening hours')) . '</legend>' . $html
        . '<div><button type="button" class="secondary sm" data-hours-add>' . icon('plus') . e(t('Add other days or a break')) . '</button></div>'
        . '<p class="muted">' . e(t('Example: Mon to Thu, then a second row for Friday. Two rows for the same day make a break. Days you leave out are closed.')) . '</p></fieldset>';
    if ($script) return $html;
    $script = true;
    return $html . <<<'HTML'
<script>
document.addEventListener('click', function (e) {
  var add = e.target.closest('[data-hours-add]'), clear = e.target.closest('[data-hours-clear]');
  if (!add && !clear) return;
  var box = e.target.closest('.hours'), rows = [].slice.call(box.querySelectorAll('.hours-row'));
  if (add) {
    var next = rows.filter(function (r) { return r.hidden; })[0];
    if (next) { next.hidden = false; next.querySelector('select').focus(); }
  } else {
    var row = clear.closest('.hours-row');
    row.querySelectorAll('select').forEach(function (s) { s.value = ''; s.dispatchEvent(new Event('input', { bubbles: true })); });
    if (row !== rows[0]) { row.hidden = true; box.querySelector('[data-hours-add]').focus(); }
  }
  box.querySelector('[data-hours-add]').disabled = !rows.some(function (r) { return r.hidden; });
});
</script>
HTML;
}
