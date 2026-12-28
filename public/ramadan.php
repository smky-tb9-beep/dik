<?php
// Sehri and iftar for D.I. Khan: today with a countdown, and the whole month. ?f= chooses the fiqh, remembered in a cookie.
require __DIR__ . '/../src/app.php';
$today = date('Y-m-d');
$w = ramadan_window($today);
$fiqh = fiqh_chosen();
if (($_GET['f'] ?? '') === $fiqh && !headers_sent()) setcookie('fiqh', $fiqh, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax']);
$rows = $w['open'] ? ramadan_table($w['hy'], $fiqh) : null;
$byDate = $rows ? array_column($rows, null, 'date') : [];
$now = $byDate[$today] ?? null;
$tomorrow = $byDate[day_date(day_number($today) + 1)] ?? null;
$next = $now ? fast_next($now, $tomorrow, date('H:i')) : null;
$left = day_number($w['starts']) - day_number($today);
$text = ['sehri' => [t('Sehri ends in {h} h {m} min'), t('Sehri ends in {m} min')], 'iftar' => [t('Iftar in {h} h {m} min'), t('Iftar in {m} min')]];
$year = hijri_month_name(9) . ' ' . $w['hy'];
layout_header(t('Ramadan times'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Ramadan times')) ?></h1><p><?= e(t('Sehri and iftar in Dera Ismail Khan')) ?></p></div><a class="btn secondary" href="calendar.php"><?= icon('calendar') ?><?= e(t('Calendar')) ?></a></header>
<?php if (!$w['open']): ?>
<div class="empty"><?= icon('moon-star') ?><p><?= e(t('Ramadan is expected around {date}. The times appear here 30 days before.', ['date' => fmt_date($w['starts'])])) ?></p></div>
<?php else: ?>
<nav class="seg" aria-label="<?= e(t('Fiqh')) ?>"><?php foreach (array_keys(PRAYER_FIQH) as $f): ?><a href="ramadan.php?f=<?= e($f) ?>"<?= $f === $fiqh ? ' aria-current="true"' : '' ?>><?= e(fiqh_label($f)) ?></a><?php endforeach; ?></nav>
<div class="cal-two">
<section class="panel fast-month">
  <h2><?= e($year . ' · ' . fiqh_label($fiqh)) ?><?= hijri_tag($w['starts'], $w['confirmed']) ?></h2>
  <?php if (!$rows): ?><p class="warn"><?= e(t('The times are not available right now. Please try again later.')) ?></p>
  <?php else: ?>
  <table class="fast">
    <thead><tr><th scope="col"><?= e(t('Ramadan')) ?></th><th scope="col"><?= e(t('Date')) ?></th><th scope="col"><?= e(t('Sehri ends')) ?></th><th scope="col"><?= e(t('Iftar')) ?></th></tr></thead>
    <tbody>
    <?php $wd = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')]; foreach ($rows as $r): ?>
      <tr<?= $r['date'] === $today ? ' class="now" aria-current="date"' : '' ?>><th scope="row"><?= $r['day'] ?></th><td><?= e($wd[(int)date('N', strtotime($r['date'])) - 1] . ' ' . preg_replace('/ \d{4}$/', '', fmt_date($r['date']))) ?></td><td><?= e(fast_clock($r['sehri'])) ?></td><td><?= e(fast_clock($r['iftar'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <p class="muted"><?= e(t('Calculated times. Please follow your local mosque or imambargah if it differs.')) ?></p>
</section>
<section class="panel fast-now">
  <?php if ($now): ?>
  <h2><?= e(t('Today, {date}', ['date' => $now['day'] . ' ' . hijri_month_name(9)])) ?></h2>
  <div class="fast-big"><div><small><?= e(t('Sehri ends')) ?></small><b><?= e(fast_clock($now['sehri'])) ?></b></div><div><small><?= e(t('Iftar')) ?></small><b><?= e(fast_clock($now['iftar'])) ?></b></div></div>
  <?php if ($next): ?><p class="fast-left" data-fast="<?= e(json_encode(['today' => $now, 'tomorrow' => $tomorrow, 'text' => $text])) ?>"><?= e(strtr($text[$next['what']][$next['minutes'] >= 60 ? 0 : 1], ['{h}' => intdiv($next['minutes'], 60), '{m}' => $next['minutes'] % 60])) ?></p><?php endif; ?>
  <?php elseif ($left > 0): ?>
  <h2><?= e(t($left === 1 ? 'Ramadan begins tomorrow' : 'Ramadan begins in {n} days', ['n' => $left])) ?></h2>
  <p class="muted"><?= e(fmt_date($w['starts'])) ?><?= hijri_tag($w['starts'], $w['confirmed']) ?></p>
  <?php elseif ($today === $w['ends']): ?><h2><?= e(t('Eid Mubarak')) ?></h2>
  <?php endif; ?>
  <?php if ($rows): ?><button type="button" class="secondary" data-print hidden><?= e(t('Print this month')) ?></button><?php endif; ?>
</section>
</div>
<script src="<?= e(asset('ramadan.js')) ?>" defer></script>
<?php endif;
layout_footer();
