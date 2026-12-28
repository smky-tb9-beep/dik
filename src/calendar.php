<?php
// The town calendar: Islamic dates (src/hijri.php), public holidays kept by the admin, and events from the notice board.

/** Fixed-date holidays the admin can pick from a list: month-day => [English, Urdu]. */
const USUAL_HOLIDAYS = ['02-05' => ['Kashmir Day', 'یوم کشمیر'], '03-23' => ['Pakistan Day', 'یوم پاکستان'], '05-01' => ['Labour Day', 'یوم مزدور'],
    '05-28' => ['Youm-e-Takbeer', 'یوم تکبیر'], '08-14' => ['Independence Day', 'یوم آزادی'], '11-09' => ['Iqbal Day', 'یوم اقبال'], '12-25' => ['Quaid-e-Azam Day', 'یوم قائداعظم']];

function calendar_date_ok(string $ymd): bool
{
    return (bool)preg_match('/^((?:19|20)\d\d)-(\d\d)-(\d\d)$/', $ymd, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function holiday_save(?int $id, array $d): int
{
    $v = [];
    foreach (['name_en' => t('Please write the name in English.'), 'name_ur' => t('Please write the name in Urdu.')] as $k => $msg) {
        $v[$k] = trim((string)($d[$k] ?? ''));
        if ($v[$k] === '') throw new FieldException($k, $msg);
        if (mb_strlen($v[$k]) > 80) throw new FieldException($k, t('Please keep the name under 80 characters.'));
    }
    $v['starts_on'] = trim((string)($d['starts_on'] ?? ''));
    if (!calendar_date_ok($v['starts_on'])) throw new FieldException('starts_on', t('Please choose a date.'));
    $v['ends_on'] = trim((string)($d['ends_on'] ?? '')) ?: $v['starts_on'];
    if (!calendar_date_ok($v['ends_on']) || $v['ends_on'] < $v['starts_on']) throw new FieldException('ends_on', t('The last day must be the first day or later.'));
    if (day_number($v['ends_on']) - day_number($v['starts_on']) >= 15) throw new FieldException('ends_on', t('A holiday can last 15 days at most.'));
    if ($id === null) {
        db()->prepare('INSERT INTO public_holidays (name_en, name_ur, starts_on, ends_on) VALUES (?, ?, ?, ?)')->execute(array_values($v));
        return (int)db()->lastInsertId();
    }
    db()->prepare('UPDATE public_holidays SET name_en = ?, name_ur = ?, starts_on = ?, ends_on = ? WHERE id = ?')->execute(array_merge(array_values($v), [$id]));
    return $id;
}

function holiday_delete(int $id): void
{
    db()->prepare('DELETE FROM public_holidays WHERE id = ?')->execute([$id]);
}

function holidays_between(string $from, string $to): array
{
    $q = db()->prepare('SELECT * FROM public_holidays WHERE starts_on <= ? AND ends_on >= ? ORDER BY starts_on, id');
    $q->execute([$to, $from]);
    return $q->fetchAll();
}

function holiday_name(array $h): string
{
    return $h[lang() === 'ur' ? 'name_ur' : 'name_en'];
}

/** The usual fixed dates of a year; 'have' is true when that date is already in the list. */
function holidays_usual(int $year): array
{
    $out = [];
    foreach (USUAL_HOLIDAYS as $md => [$en, $ur]) $out[] = ['name_en' => $en, 'name_ur' => $ur, 'starts_on' => "$year-$md", 'have' => (bool)holidays_between("$year-$md", "$year-$md")];
    return $out;
}

/** Live notices of the type Event that touch these days. */
function events_between(string $from, string $to): array
{
    [$where, $args] = notice_live_sql();
    $q = db()->prepare("SELECT n.* FROM notices n WHERE $where AND n.type = 'event' AND DATE(n.starts_at) <= ? AND DATE(COALESCE(n.ends_at, n.starts_at)) >= ? ORDER BY n.starts_at, n.id");
    $q->execute(array_merge($args, [$to, $from]));
    return array_map(function (array $n): array {
        return ['id' => (int)$n['id'], 'title' => $n['title'], 'when' => notice_when($n), 'place' => $n['place'],
            'from' => substr($n['starts_at'], 0, 10), 'to' => substr($n['ends_at'] ?? $n['starts_at'], 0, 10)];
    }, $q->fetchAll());
}

/** Everything about each day: 'Y-m-d' => [ymd, h, confirmed, islamic, holidays, events]. */
function calendar_days(string $from, string $to): array
{
    $holidays = holidays_between($from, $to);
    $events = events_between($from, $to);
    $out = [];
    for ($n = day_number($from); $n <= day_number($to); $n++) {
        $ymd = day_date($n);
        $h = hijri_from_date($ymd);
        $day = ISLAMIC_DAYS[$h[1] . '-' . $h[0]] ?? null;
        $out[$ymd] = ['ymd' => $ymd, 'h' => $h, 'confirmed' => hijri_confirmed($ymd), 'islamic' => $day === null ? null : t($day),
            'holidays' => array_values(array_map('holiday_name', array_filter($holidays, function (array $x) use ($ymd): bool { return $x['starts_on'] <= $ymd && $x['ends_on'] >= $ymd; }))),
            'events' => array_values(array_filter($events, function (array $x) use ($ymd): bool { return $x['from'] <= $ymd && $x['to'] >= $ymd; }))];
    }
    return $out;
}

/** The next 5 Islamic days and holidays, and always Ramadan and both Eids. 'confirmed' is null for holidays. */
function calendar_coming(string $today): array
{
    $all = [];
    foreach (ISLAMIC_DAYS as $key => $name) {
        $n = hijri_next($key, $today);
        $all[] = ['name' => t($name), 'date' => $n['date'], 'days' => $n['days'], 'confirmed' => hijri_confirmed($n['date']), 'keep' => in_array($key, ['9-1', '10-1', '12-10'], true)];
    }
    foreach (holidays_between($today, day_date(day_number($today) + 400)) as $h) {
        $date = max($today, $h['starts_on']);
        $all[] = ['name' => holiday_name($h), 'date' => $date, 'days' => day_number($date) - day_number($today), 'confirmed' => null, 'keep' => false];
    }
    usort($all, function (array $a, array $b): int { return $a['days'] <=> $b['days']; });
    $out = [];
    foreach ($all as $i => $x) {
        if ($i >= 5 && !$x['keep']) continue;
        unset($x['keep']);
        $out[] = $x;
    }
    return $out;
}

/** "February 2027" */
function calendar_title(string $ym): string
{
    return lang() === 'ur' ? preg_replace('/^1 /', '', fmt_date("$ym-01")) : date('F Y', strtotime("$ym-01"));
}

/** "Shaban – Ramadan 1448": the Islamic months a normal month touches. */
function calendar_hijri_span(string $ym): string
{
    [, $m1, $y1] = hijri_from_date("$ym-01");
    [, $m2, $y2] = hijri_from_date(date('Y-m-t', strtotime("$ym-01")));
    if ($m1 === $m2) return hijri_month_name($m1) . ' ' . $y1;
    return hijri_month_name($m1) . ($y1 !== $y2 ? ' ' . $y1 : '') . ' – ' . hijri_month_name($m2) . ' ' . $y2;
}

/** "Confirmed", or "Expected" for days still to come; a past date that nobody confirmed gets no label. */
function hijri_tag(string $ymd, bool $confirmed): string
{
    if ($confirmed) return ' <span class="tag on">' . e(t('Confirmed')) . '</span>';
    return $ymd < date('Y-m-d') ? '' : ' <span class="tag exp">' . e(t('Expected')) . '</span>';
}

function calendar_in_days(int $n): string
{
    return $n === 0 ? t('Today') : ($n === 1 ? t('Tomorrow') : t('{n} days', ['n' => $n]));
}

/** The fiqh chosen in the address or remembered on this device. */
function fiqh_chosen(): string
{
    foreach ([$_GET['f'] ?? '', $_COOKIE['fiqh'] ?? ''] as $f) if (is_string($f) && isset(PRAYER_FIQH[$f])) return $f;
    return 'hanafi';
}

/** One post of public/admin_prayer.php. Returns the message to show; a refusal throws a FieldException. */
function calendar_admin(array $post): string
{
    switch ($post['action'] ?? '') {
        case 'month':
            $q = hijri_question(date('Y-m-d'));
            if (!$q || (int)($post['hy'] ?? 0) !== $q['hy'] || (int)($post['hm'] ?? 0) !== $q['hm']) throw new FieldException('starts_on', t('This month was already answered.'));
            hijri_confirm($q['hy'], $q['hm'], (string)($post['starts_on'] ?? ''));
            return t('Confirmed. The calendar, the app and Lehar use it now.');
        case 'undo':
            hijri_undo();
            return t('The last answer was taken back.');
        case 'holiday':
            holiday_save(($post['id'] ?? '') === 'new' ? null : (int)($post['id'] ?? 0), $post);
            return t('Saved.');
        case 'holiday_delete':
            holiday_delete((int)($post['id'] ?? 0));
            return t('Deleted.');
        case 'usual':
            $n = 0;
            $year = (int)($post['year'] ?? 0);
            if ($year >= 2020 && $year <= 2099) foreach (holidays_usual($year) as $h) {
                if ($h['have'] || empty($post['u_' . substr($h['starts_on'], 5)])) continue;
                holiday_save(null, $h);
                $n++;
            }
            return t('Holidays added: {n}', ['n' => $n]);
        case 'reset':
            prayer_settings_reset();
            return t('Prayer times are back to the calculated ones.');
    }
    prayer_settings_save($post);
    return t('Settings saved.');
}
