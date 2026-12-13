<?php
require __DIR__ . '/../src/app.php';
$today = date('Y-m-d');
$cal = calendar_month($_GET['m'] ?? null, $today);
$first = $cal['ym'] . '-01';
$title = lang() === 'ur' ? preg_replace('/^1 /', '', fmt_date($first)) : date('F Y', strtotime($first));

$cells = array_values(array_filter(array_merge(...$cal['weeks'])));
[$h1, $h2] = [$cells[0]['h'], end($cells)['h']];
$hijriSpan = $h1[1] === $h2[1] ? hijri_month_name($h1[1]) . ' ' . $h1[2]
    : hijri_month_name($h1[1]) . ($h1[2] !== $h2[2] ? ' ' . $h1[2] : '') . ' – ' . hijri_month_name($h2[1]) . ' ' . $h2[2];
$events = array_filter($cells, function ($c) { return $c['day'] !== null; });

$countdowns = [];
foreach (['9-1' => t('Ramadan'), '10-1' => t('Eid ul-Fitr'), '12-10' => t('Eid ul-Adha')] as $key => $name) {
    $n = hijri_next($key, $today)['days'];
    $countdowns[] = $n === 0 ? t('{name} is today', ['name' => $name])
        : ($n === 1 ? t('{name} is tomorrow', ['name' => $name]) : t('{name} in {n} days', ['name' => $name, 'n' => $n]));
}
$weekdays = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')];
layout_header(t('Calendar'), 'narrow');
?>
<div class="page-head"><h1><?= e(t('Calendar')) ?></h1><p><?= e(t('Islamic and Gregorian dates for D.I. Khan')) ?></p></div>

<div class="cal-head">
  <a class="btn secondary sm" href="calendar.php?m=<?= e($cal['prev']) ?>" aria-label="<?= e(t('Previous month')) ?>"><?= icon(text_dir() === 'rtl' ? 'chevron-right' : 'chevron-left') ?></a>
  <h2><?= e($title) ?><small><?= e($hijriSpan) ?></small></h2>
  <a class="btn secondary sm" href="calendar.php?m=<?= e($cal['next']) ?>" aria-label="<?= e(t('Next month')) ?>"><?= icon(text_dir() === 'rtl' ? 'chevron-left' : 'chevron-right') ?></a>
</div>

<table class="cal">
  <caption class="sr-only"><?= e($title . ' · ' . $hijriSpan) ?></caption>
  <thead><tr><?php foreach ($weekdays as $wd): ?><th scope="col"><?= e($wd) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach ($cal['weeks'] as $week): ?>
    <tr>
    <?php foreach ($week as $c): ?>
      <?php if (!$c): ?><td></td><?php continue; endif; ?>
      <td<?= $c['today'] ? ' class="is-today" aria-current="date"' : '' ?>>
        <span class="g"><?= (int)$c['g'] ?></span>
        <small class="h"><?= (int)$c['h'][0] ?><?php if ($c['h'][0] === 1): ?> <?= e(hijri_month_name($c['h'][1])) ?><?php endif; ?></small>
        <?php if ($c['day']): ?><span class="dot" aria-hidden="true"></span><span class="sr-only"><?= e(t(ISLAMIC_DAYS[$c['day']])) ?></span><?php endif; ?>
      </td>
    <?php endforeach; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<?php if ($events): ?>
  <h2 class="cal-sub"><?= e(t('Islamic days this month')) ?></h2>
  <ul class="cal-events">
    <?php foreach ($events as $c): ?>
      <li><span class="dot" aria-hidden="true"></span><b><?= e(t(ISLAMIC_DAYS[$c['day']])) ?></b>
        <span class="muted"><?= e(fmt_date($c['ymd'])) ?> · <?= e(hijri_format($c['h'])) ?></span></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<p class="cal-countdown"><?= e(implode(' · ', $countdowns)) ?></p>
<p class="muted"><?= e(t('Islamic dates depend on moon sighting and can differ by a day.')) ?></p>
<?php layout_footer();
