<?php
require __DIR__ . '/../src/app.php';
$q = trim($_GET['q'] ?? '');
$cat = ($_GET['category'] ?? '') !== '' ? $_GET['category'] : null;
$page = max(1, (int)($_GET['page'] ?? 1));
$r = listing_search($q, $cat, $page);
$pages = (int)ceil($r['total'] / 20);
layout_header('Directory');
?>
<h1>Directory</h1>
<form class="search" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or area" aria-label="Search">
  <select name="category" aria-label="Category">
    <option value="">All categories</option>
    <?php foreach (CATEGORIES as $k => $label): ?>
      <option value="<?= e($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <button>Search</button>
</form>
<p class="muted"><?= $r['total'] ?> result<?= $r['total'] === 1 ? '' : 's' ?></p>
<ul class="cards">
<?php foreach ($r['items'] as $b): ?>
  <li class="card">
    <a href="business.php?id=<?= (int)$b['id'] ?>"><strong><?= e($b['name']) ?></strong></a>
    <span class="tag"><?= e(CATEGORIES[$b['category']] ?? $b['category']) ?></span>
    <?php if ($b['area'] || $b['address']): ?><div class="muted"><?= e($b['area'] ?: $b['address']) ?></div><?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<?php if ($pages > 1): ?>
<nav class="pager">
  <?php if ($page > 1): ?><a href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page - 1])) ?>">← Prev</a><?php endif; ?>
  <span>Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php layout_footer();
