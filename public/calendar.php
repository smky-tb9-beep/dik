<?php
require __DIR__ . '/../src/app.php';
$today = date('Y-m-d');
$cal = calendar_month($_GET['m'] ?? null, $today);
$ym = $cal['ym'];
$d = $_GET['d'] ?? null;
// a wrong month or day opens today
if ((isset($_GET['m']) && $_GET['m'] !== $ym) || ($d !== null && (!preg_match('/^\d{1,2}$/', $d) || !calendar_date_ok(sprintf('%s-%02d', $ym, $d))))) {
    $cal = calendar_month(null, $today);
    [$ym, $d] = [$cal['ym'], null];
}
$first = "$ym-01";
$days = calendar_days($first, date('Y-m-t', strtotime($first)));
if ($d !== null) $chosen = sprintf('%s-%02d', $ym, $d);
elseif (isset($days[$today])) $chosen = $today;
else $chosen = key(array_filter($days, function (array $x): bool { return $x['islamic'] || $x['holidays'] || $x['events']; })) ?? $first;
$day = $days[$chosen];

$title = calendar_title($ym);
$hijriSpan = calendar_hijri_span($ym);
$weekdays = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')];
$long = [t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday'), t('Sunday')];
$marks = function (array $x): array { // [colour, text] of everything on a day
    $m = $x['islamic'] ? [['isl', $x['islamic']]] : [];
    foreach ($x['holidays'] as $n) $m[] = ['hol', $n];
    foreach ($x['events'] as $n) $m[] = ['evt', $n['title']];
    return $m;
};
$ramadan = ramadan_window($today);
$fiqh = fiqh_chosen();
$fast = $ramadan['open'] && $day['h'][1] === 9 && $day['h'][2] === $ramadan['hy'] ? fast_times($chosen, $fiqh) : null;
$comma = lang() === 'ur' ? '، ' : ', ';
layout_header(t('Calendar'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Calendar')) ?></h1><p><?= e(t('Islamic dates, holidays and events in D.I. Khan')) ?></p></div><?php if ($ramadan['open']): ?><a class="btn" href="ramadan.php"><?= icon('moon-star') ?><?= e(t('Ramadan times')) ?></a><?php endif; ?></header>
<div class="cal-two">
<section class="panel cal-box" id="month">
  <div class="cal-head">
    <h2><?= e($title) ?><small><?= e($hijriSpan) ?></small></h2>
    <a class="btn secondary sm" href="calendar.php?m=<?= e($cal['prev']) ?>" aria-label="<?= e(t('Previous month')) ?>"><?= icon(text_dir() === 'rtl' ? 'chevron-right' : 'chevron-left') ?></a>
    <a class="btn secondary sm" href="calendar.php"><?= e(t('Today')) ?></a>
    <a class="btn secondary sm" href="calendar.php?m=<?= e($cal['next']) ?>" aria-label="<?= e(t('Next month')) ?>"><?= icon(text_dir() === 'rtl' ? 'chevron-left' : 'chevron-right') ?></a>
  </div>
  <table class="cal">
    <caption class="sr-only"><?= e($title . ' · ' . $hijriSpan) ?></caption>
    <thead><tr><?php foreach ($weekdays as $wd): ?><th scope="col"><?= e($wd) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($cal['weeks'] as $week): ?>
      <tr>
      <?php foreach ($week as $c): ?>
        <?php if (!$c): ?><td></td><?php continue; endif; $x = $days[$c['ymd']]; $m = $marks($x); ?>
        <td<?= $c['today'] ? ' class="is-today" aria-current="date"' : '' ?>><a href="calendar.php?m=<?= e($ym) ?>&amp;d=<?= (int)$c['g'] ?>"<?= $c['ymd'] === $chosen ? ' aria-current="true"' : '' ?> aria-label="<?= e(implode($comma, array_merge([fmt_date($c['ymd']), hijri_format($x['h'])], array_column($m, 1)))) ?>">
          <span class="g"><?= (int)$c['g'] ?></span><small class="h"><?= (int)$x['h'][0] ?><?php if ($x['h'][0] === 1): ?> <span><?= e(hijri_month_name($x['h'][1])) ?></span><?php endif; ?></small>
          <?php if ($m): ?><span class="cal-marks"><?php foreach (array_slice($m, 0, 3) as [$k, $text]): ?><span class="cal-mk <?= $k ?>" dir="auto"><?= e($text) ?></span><?php endforeach; ?></span><?php endif; ?></a></td>
      <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="cal-key"><span class="isl"><?= e(t('Islamic day')) ?></span><span class="hol"><?= e(t('Public holiday')) ?></span><span class="evt"><?= e(t('Event in town')) ?></span></p>
</section>
<div>
  <section class="panel cal-day" aria-label="<?= e(t('Chosen day')) ?>">
    <h2><?= e($long[(int)date('N', strtotime($chosen)) - 1] . $comma . fmt_date($chosen)) ?></h2>
    <p class="muted"><?= e(hijri_format($day['h'])) ?><?= hijri_tag($chosen, $day['confirmed']) ?></p>
    <?php if ($day['islamic']): ?><div><small><?= e(t('Islamic day')) ?></small><b><?= e($day['islamic']) ?></b></div><?php endif; ?>
    <?php foreach ($day['holidays'] as $n): ?><div><small><?= e(t('Public holiday')) ?></small><b><?= e($n) ?></b></div><?php endforeach; ?>
    <?php foreach ($day['events'] as $n): ?><div><small><?= e(t('Event in town')) ?></small><b dir="auto"><a href="notice.php?id=<?= $n['id'] ?>"><?= e($n['title']) ?></a></b><small><?= e($n['when']) ?><?php if ($n['place']): ?> · <bdi><?= e($n['place']) ?></bdi><?php endif; ?></small></div><?php endforeach; ?>
    <?php if ($fast): ?><div><small><?= e(t('Ramadan') . $comma . fiqh_label($fiqh)) ?></small><b><?= e(t('Sehri ends {time}', ['time' => fast_clock($fast['sehri'])])) ?></b><b><?= e(t('Iftar {time}', ['time' => fast_clock($fast['iftar'])])) ?></b></div><?php endif; ?>
    <?php if (!$marks($day) && !$fast): ?><p class="muted"><?= e(t('Nothing listed for this day.')) ?></p><?php endif; ?>
  </section>
  <section class="panel cal-next">
    <h2><?= e(t('Coming up')) ?></h2>
    <ul>
      <?php foreach (calendar_coming($today) as $x): ?>
      <li><a href="calendar.php?m=<?= e(substr($x['date'], 0, 7)) ?>&amp;d=<?= (int)substr($x['date'], 8) ?>"><b><?= e($x['name']) ?></b></a><span><?= e(calendar_in_days($x['days'])) ?></span><small><?= e(fmt_date($x['date'])) ?><?= $x['confirmed'] === null ? '' : hijri_tag($x['date'], $x['confirmed']) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
</div>
<p class="muted"><?= e(t('Expected Islamic dates can change by a day with the moon. They are confirmed after the Ruet-e-Hilal announcement.')) ?></p>
<?php layout_footer();
