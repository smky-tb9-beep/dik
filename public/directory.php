<?php
require __DIR__ . '/../src/app.php';
$q = trim($_GET['q'] ?? '');
$cat = ($_GET['category'] ?? '') !== '' ? $_GET['category'] : null;
$cat = $cat !== null && isset(CATEGORIES[$cat]) ? $cat : null;
$page = max(1, (int)($_GET['page'] ?? 1));
$r = listing_search($q, $cat, $page);
$pages = (int)ceil($r['total'] / 20);
$counts = listing_category_counts();
$chev = function (string $dir) { return icon(text_dir() === 'rtl' ? ($dir === 'next' ? 'chevron-left' : 'chevron-right') : ($dir === 'next' ? 'chevron-right' : 'chevron-left')); };
layout_header($cat ? category_label($cat) : t('Directory'));
?>
<div class="page-head" data-live="head">
  <h1><?= e($cat ? category_label($cat) : t('Directory')) ?></h1>
  <p role="status"><?= e(t($r['total'] === 1 ? '{n} result' : '{n} results', ['n' => $r['total']])) ?><?= $q !== '' ? ' · ' . e(t('for “{q}”', ['q' => $q])) : '' ?></p>
</div>
<form class="search" method="get" role="search" data-live-search>
  <?php if ($cat): ?><input type="hidden" name="category" value="<?= e($cat) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search name or area')) ?>" aria-label="<?= e(t('Search')) ?>">
  <button><?= icon('search') ?><?= e(t('Search')) ?></button>
</form>
<div data-live="body">
<nav class="catbar" aria-label="<?= e(t('Category')) ?>">
  <a href="?<?= e(http_build_query(['q' => $q])) ?>"<?= $cat === null ? ' aria-current="true"' : '' ?>><?= e(t('All categories')) ?></a>
  <?php foreach (CATEGORIES as $k => $label): if (empty($counts[$k]) && $cat !== $k) continue; ?>
    <a class="<?= category_class($k) ?>" href="?<?= e(http_build_query(['q' => $q, 'category' => $k])) ?>"<?= $cat === $k ? ' aria-current="true"' : '' ?>><?= category_icon($k) ?><?= e(category_label($k)) ?></a>
  <?php endforeach; ?>
</nav>
<?php if (!$r['items']): ?>
  <div class="empty"><?= icon('search') ?><p><?= e(t('Nothing found. Try another word or category.')) ?></p><a class="btn secondary" href="add.php"><?= icon('plus') ?><?= e(t('Add a business')) ?></a></div>
<?php else: ?>
<ul class="list">
<?php foreach ($r['items'] as $b): ?>
  <li class="row">
    <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
    <span class="main">
      <a href="business.php?id=<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a>
      <span class="meta"><span><?= e(category_label($b['category'])) ?></span><?php if ($b['area'] || $b['address']): ?><span><?= icon('map-pin') ?> <?= e($b['area'] ?: $b['address']) ?></span><?php endif; ?></span>
    </span>
    <?php if ($b['phone']): ?><span class="end"><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $b['phone'])) ?>" aria-label="<?= e(t('Call {name}', ['name' => $b['name']])) ?>"><?= icon('phone') ?><span class="label"><?= e(t('Call')) ?></span></a></span><?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page - 1])) ?>"><?= $chev('prev') ?><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['q' => $q, 'category' => $cat, 'page' => $page + 1])) ?>"><?= e(t('Next')) ?><?= $chev('next') ?></a><?php endif; ?>
</nav>
<?php endif; ?>
</div>
<script src="<?= e(asset('search.js')) ?>" defer></script>
<?php layout_footer();
