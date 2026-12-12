<?php
require __DIR__ . '/../src/app.php';
$q = trim($_GET['q'] ?? '');
$cat = ($_GET['category'] ?? '') !== '' ? $_GET['category'] : null;
$page = max(1, (int)($_GET['page'] ?? 1));
$r = listing_search($q, $cat, $page);
$pages = (int)ceil($r['total'] / 20);
layout_header(t('Directory'));
?>
<h1><?= e($cat && isset(CATEGORIES[$cat]) ? category_label($cat) : t('Directory')) ?></h1>
<form class="search" method="get" role="search">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search name or area')) ?>" aria-label="<?= e(t('Search')) ?>">
  <select name="category" aria-label="<?= e(t('Category')) ?>">
    <option value=""><?= e(t('All categories')) ?></option>
    <?php foreach (CATEGORIES as $k => $label): ?>
      <option value="<?= e($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= e(category_label($k)) ?></option>
    <?php endforeach; ?>
  </select>
  <button><?= e(t('Search')) ?></button>
</form>
<p class="muted" role="status"><?= e(t($r['total'] === 1 ? '{n} result' : '{n} results', ['n' => $r['total']])) ?></p>
<?php if (!$r['items']): ?><p><?= e(t('Nothing found. Try another word or category.')) ?> <a href="add.php"><?= e(t('Add a business')) ?></a></p><?php endif; ?>
<ul class="cards">
<?php foreach ($r['items'] as $b): ?>
  <li class="card">
    <a href="business.php?id=<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a>
    <span class="tag"><?= e(category_label($b['category'])) ?></span>
    <?php if ($b['area'] || $b['address']): ?><div class="muted"><?= e($b['area'] ?: $b['address']) ?></div><?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page - 1])) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page + 1])) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
<?php layout_footer();
