<?php
require __DIR__ . '/../src/app.php';
$q = trim($_GET['q'] ?? '');
$cat = ($_GET['category'] ?? '') !== '' ? $_GET['category'] : null;
$cat = $cat !== null && category_exists($cat) ? $cat : null;
$page = max(1, (int)($_GET['page'] ?? 1));
$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
$lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;
[$lat, $lng, $farKm] = visitor_location($lat, $lng);
$near = $lat !== null;
$filters = details_filters_from($cat, $_GET);
$fq = details_filters_query($filters);
$r = listing_search($q, $cat, $page, 20, $near ? $lat : null, $near ? $lng : null, [null, null], true, $filters);
$details = details_for(array_column($r['items'], 'id'));
$fields = details_fields($cat);
$offer = details_filters_available($cat);
foreach ($filters as [$f, $k]) $offer[$f][$k] = $offer[$f][$k] ?? null; // one that is on can always be taken off
$on = function (string $f, string $k) use ($filters): bool { return in_array([$f, $k], $filters, true); };
$pages = (int)ceil($r['total'] / 20);
$counts = listing_category_counts();
$chev = function (string $dir) { return icon(text_dir() === 'rtl' ? ($dir === 'next' ? 'chevron-left' : 'chevron-right') : ($dir === 'next' ? 'chevron-right' : 'chevron-left')); };
$nearParams = $near ? ['lat' => $lat, 'lng' => $lng] : [];
layout_header($cat ? category_label($cat) : t('Directory'));
?>
<div class="page-head" data-live="head">
  <h1><?= e($cat ? category_label($cat) : t('Directory')) ?></h1>
  <p role="status"><?= e(t($r['total'] === 1 ? '{n} result' : '{n} results', ['n' => $r['total']])) ?><?= $q !== '' ? ' · ' . e(t('for “{q}”', ['q' => $q])) : '' ?><?= $near ? ' · ' . e(t('Sorted by distance')) : '' ?></p>
  <?php if ($farKm !== null): ?><p><?= e(far_note($farKm)) ?></p><?php endif; ?>
</div>
<form id="dir" class="search" method="get" role="search" data-live-search>
  <?php if ($cat): ?><input type="hidden" name="category" value="<?= e($cat) ?>"><?php endif; ?>
  <?php if ($near): ?><input type="hidden" name="lat" value="<?= e((string)$lat) ?>"><input type="hidden" name="lng" value="<?= e((string)$lng) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('Search name or area')) ?>" aria-label="<?= e(t('Search')) ?>">
  <button><?= icon('search') ?><?= e(t('Search')) ?></button>
  <?php if ($near): ?>
    <a class="btn secondary" href="?<?= e(http_build_query(array_filter(['q' => $q, 'category' => $cat]))) ?>"><?= icon('x') ?><?= e(t('Clear location')) ?></a>
  <?php else: ?>
    <button type="button" class="secondary" data-near-me data-locating="<?= e(t('Locating…')) ?>" data-denied="<?= e(t('Location permission was denied.')) ?>"><?= icon('map-pin') ?><?= e(t('Near me')) ?></button>
  <?php endif; ?>
</form>
<div data-live="body">
<nav class="catbar" aria-label="<?= e(t('Category')) ?>">
  <a href="?<?= e(http_build_query(array_merge(['q' => $q], $nearParams, array_intersect_key($fq, ['f_open' => 1])))) ?>"<?= $cat === null ? ' aria-current="true"' : '' ?>><?= e(t('All categories')) ?></a>
  <?php foreach (categories_map() as $k => $label): if (empty($counts[$k]) && $cat !== $k) continue; ?>
    <a class="<?= category_class($k) ?>" href="?<?= e(http_build_query(array_merge(['q' => $q, 'category' => $k], $nearParams, array_intersect_key($fq, ['f_open' => 1])))) ?>"<?= $cat === $k ? ' aria-current="true"' : '' ?>><?= category_icon($k) ?><?= e(category_label($k)) ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($offer): ?>
<div class="flt" role="group" aria-label="<?= e(t('Filter')) ?>">
  <?php foreach ($offer as $f => $options): ?>
  <?php if ($f === 'open'): ?><label class="chip"><input type="checkbox" form="dir" name="f_open" value="1"<?= $on('open', '1') ? ' checked' : '' ?>><?= e(t('Open now')) ?></label>
  <?php elseif ($fields[$f]['type'] === 'choice' || $f === 'specialty'): ?><label><span><?= e($fields[$f]['label']) ?></span><select form="dir" name="f_<?= e($f) ?>"><option value=""><?= e(t('Any')) ?></option><?php foreach ($options as $k => $n): ?><option value="<?= e((string)$k) ?>"<?= $on($f, (string)$k) ? ' selected' : '' ?>><?= e($fields[$f]['options'][$k] . ($n === null ? '' : " ($n)")) ?></option><?php endforeach; ?></select></label>
  <?php else: foreach ($options as $k => $n): ?><label class="chip"><input type="checkbox" form="dir" name="f_<?= e("$f-$k") ?>" value="1"<?= $on($f, (string)$k) ? ' checked' : '' ?>><?= e($fields[$f]['options'][$k]) ?></label>
  <?php endforeach; endif; ?>
  <?php endforeach; ?>
  <noscript><button form="dir" class="secondary sm"><?= e(t('Apply')) ?></button></noscript>
  <?php if ($filters): ?><a href="?<?= e(http_build_query(array_filter(['q' => $q, 'category' => $cat]) + $nearParams)) ?>"><?= e(t('Clear filters')) ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($filters): ?><p class="muted"><?= e(t('Businesses whose details we do not know are not in this list.')) ?></p><?php endif; ?>
<?php if (!$r['items']): ?>
  <div class="empty"><?= icon('search') ?><p><?= e(t('Nothing found. Try another word or category.')) ?></p><a class="btn secondary" href="add.php"><?= icon('plus') ?><?= e(t('Add a business')) ?></a></div>
<?php else: ?>
<ul class="list">
<?php foreach ($r['items'] as $b): $wa = whatsapp_url($b['phone']); $open = assistant_is_open_now($b['hours']); $tags = details_tags_html(details_tags($b, $details[$b['id']] ?? [])); ?>
  <li class="row" data-biz-id="<?= (int)$b['id'] ?>">
    <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
    <span class="main">
      <a href="business.php?id=<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a>
      <span class="meta"><?php if ($b['sponsored']): ?><span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?><span><?= e(category_label($b['category'])) ?></span><?php if ($b['area'] || $b['address']): ?><span><?= icon('map-pin') ?> <?= e($b['area'] ?: $b['address']) ?></span><?php endif; ?><?php if (isset($b['distance_km']) && $b['distance_km'] !== null): ?><span dir="ltr"><?= e(number_format((float)$b['distance_km'], 1)) ?> km</span><?php endif; ?></span>
      <?php if ($open !== null || $tags !== ''): ?><span class="dt"><?php if ($open !== null): ?><span class="tag<?= $open ? ' on' : '' ?>"><?= e($open ? t('Open now') : t('Closed now')) ?></span><?php endif; ?><?= $tags ?></span><?php endif; ?>
    </span>
    <?php if ($b['phone']): ?><span class="end"><?php if ($wa): ?><a class="btn secondary sm" target="_blank" rel="noopener" href="<?= e($wa) ?>" aria-label="<?= e(t('WhatsApp {name}', ['name' => $b['name']])) ?>"><?= icon('message-circle') ?></a><?php endif; ?><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $b['phone'])) ?>" aria-label="<?= e(t('Call {name}', ['name' => $b['name']])) ?>"><?= icon('phone') ?><span class="label"><?= e(t('Call')) ?></span></a></span><?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="?<?= e(http_build_query(array_merge(['q' => $q, 'category' => $cat, 'page' => $page - 1], $nearParams, $fq))) ?>"><?= $chev('prev') ?><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="?<?= e(http_build_query(array_merge(['q' => $q, 'category' => $cat, 'page' => $page + 1], $nearParams, $fq))) ?>"><?= e(t('Next')) ?><?= $chev('next') ?></a><?php endif; ?>
</nav>
<?php endif; ?>
</div>
<script src="<?= e(asset('search.js')) ?>" defer></script>
<?php layout_footer();
