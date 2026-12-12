<?php
require __DIR__ . '/../src/app.php';
$weather = weather_now();
$prayer = prayer_today();
$notices = notices_active(5);
$mandi = mandi_latest();
layout_header(t('Home'));
?>
<h1 class="sr-only"><?= e(t('D.I. Khan Directory')) ?></h1>
<div class="widgets">
  <?php if ($weather): ?>
  <section class="widget" aria-labelledby="w-weather">
    <h2 id="w-weather"><?= e(t('Weather in D.I. Khan')) ?></h2>
    <p class="big"><span dir="ltr"><?= e(number_format($weather['temp'], 0)) ?>°C</span></p>
    <p class="muted"><?= e(t($weather['label'])) ?></p>
  </section>
  <?php endif; ?>
  <?php if ($prayer): ?>
  <section class="widget" aria-labelledby="w-prayer">
    <h2 id="w-prayer"><?= e(t('Prayer times today')) ?> <span class="muted">(<?= e(t('Hanafi')) ?>)</span></h2>
    <table><?php foreach ($prayer as $name => $time): ?><tr><td><?= e(t($name)) ?></td><td><span dir="ltr"><?= e($time) ?></span></td></tr><?php endforeach; ?></table>
  </section>
  <?php endif; ?>
</div>

<?php if ($mandi): ?><p><a href="mandi.php"><?= e(t('Mandi rates for {date}', ['date' => fmt_date($mandi['date'])])) ?></a></p><?php endif; ?>

<form class="search" method="get" action="directory.php" role="search">
  <input type="search" name="q" placeholder="<?= e(t('Search doctors, shops, schools…')) ?>" aria-label="<?= e(t('Search the directory')) ?>">
  <button><?= e(t('Search')) ?></button>
</form>

<h2><?= e(t('Browse by category')) ?></h2>
<ul class="grid">
  <?php foreach (CATEGORIES as $k => $label): ?><li><a href="directory.php?category=<?= e($k) ?>"><?= e(category_label($k)) ?></a></li><?php endforeach; ?>
</ul>

<h2><?= e(t('Latest notices')) ?></h2>
<?php if (!$notices): ?><p class="muted"><?= e(t('No notices yet.')) ?> <a href="notices.php"><?= e(t('Post one')) ?></a></p><?php endif; ?>
<ul class="cards">
  <?php foreach ($notices as $n): ?><li class="card"><strong><?= e($n['title']) ?></strong><div><?= nl2br(e($n['body'])) ?></div></li><?php endforeach; ?>
</ul>
<?php layout_footer();
