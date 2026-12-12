<?php
require __DIR__ . '/../src/app.php';
$weather = weather_now();
$prayer = prayer_today();
$notices = function_exists('notices_active') ? notices_active(5) : [];
layout_header('Home');
?>
<div class="widgets">
  <?php if ($weather): ?>
  <section class="widget" aria-label="Weather">
    <h2>Weather in D.I. Khan</h2>
    <p><strong><?= e(number_format($weather['temp'], 1)) ?>°C</strong> · <?= e($weather['label']) ?></p>
  </section>
  <?php endif; ?>
  <?php if ($prayer): ?>
  <section class="widget" aria-label="Prayer times">
    <h2>Prayer times today <span class="muted">(Hanafi)</span></h2>
    <table><?php foreach ($prayer as $name => $time): ?><tr><td><?= e($name) ?></td><td><?= e($time) ?></td></tr><?php endforeach; ?></table>
  </section>
  <?php endif; ?>
</div>

<form class="search" method="get" action="directory.php">
  <input type="search" name="q" placeholder="Search doctors, shops, schools…" aria-label="Search the directory">
  <button>Search</button>
</form>

<h2>Browse by category</h2>
<ul class="grid">
  <?php foreach (CATEGORIES as $k => $label): ?><li><a href="directory.php?category=<?= e($k) ?>"><?= e($label) ?></a></li><?php endforeach; ?>
</ul>

<h2>Latest notices</h2>
<?php if (!$notices): ?><p class="muted">No notices yet. <a href="notices.php">Post one</a></p><?php endif; ?>
<ul class="cards">
  <?php foreach ($notices as $n): ?><li class="card"><strong><?= e($n['title']) ?></strong><div><?= nl2br(e($n['body'])) ?></div></li><?php endforeach; ?>
</ul>
<?php layout_footer();
