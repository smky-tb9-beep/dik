<?php
require __DIR__ . '/../src/app.php';
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b) {
    http_response_code(404);
    layout_header(t('Not found'), 'narrow');
    echo '<div class="empty">' . icon('search') . '<p>' . e(t('Business not found')) . '</p><a class="btn secondary" href="directory.php">' . e(t('Back to directory')) . '</a></div>';
    layout_footer();
    exit;
}
$tel = $b['phone'] ? preg_replace('/[^\d+]/', '', $b['phone']) : null;
$wa = whatsapp_url($b['phone']);
$dir = directions_url($b['lat'], $b['lng']);
$known = details_for([$b['id']])[$b['id']] ?? [];
$rows = details_rows($b, $known);
$open = assistant_is_open_now($b['hours']);
$checked = details_checked_line($b);
$address = trim(($b['address'] ?? '') . ($b['address'] && $b['area'] ? ', ' : '') . ($b['area'] ?? ''));
$noDetails = !$rows && details_fields($b['category']);
$missing = !$b['hours'] && $noDetails ? t('We do not know the hours or other details yet.') : (!$b['hours'] ? t('We do not know the opening hours yet.') : ($noDetails ? t('We do not know more details yet.') : ''));
$share = 'https://wa.me/?text=' . rawurlencode($b['name'] . "\n" . ($b['phone'] ? $b['phone'] . "\n" : '') . APP_URL . '/business.php?id=' . (int)$b['id']);
layout_header($b['name'], 'narrow');
?>
<p><a href="directory.php?category=<?= e($b['category']) ?>"><?= icon(text_dir() === 'rtl' ? 'arrow-right' : 'arrow-left') ?> <?= e(category_label($b['category'])) ?></a></p>
<div class="biz-head">
  <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
  <div>
    <h1><?= e($b['name']) ?></h1>
    <span class="tag"><?= e(category_label($b['category'])) ?></span>
    <?php if ($b['area']): ?> <span class="tag"><?= icon('map-pin') ?><?= e($b['area']) ?></span><?php endif; ?>
    <?php if ($open !== null): ?> <span class="tag<?= $open ? ' on' : '' ?>"><?= e($open ? t('Open now') : t('Closed now')) ?></span><?php endif; ?>
    <?php if ($b['verified_at']): ?> <span class="tag badge-verified"><?= icon('check') ?><?= e(t('Verified · checked {date}', ['date' => fmt_date(substr($b['verified_at'], 0, 10))])) ?></span><?php endif; ?>
  </div>
</div>
<div class="biz-actions" data-biz-id="<?= (int)$b['id'] ?>">
  <?php if ($tel): ?><a class="btn" href="tel:<?= e($tel) ?>"><?= icon('phone') ?><?= e(t('Call')) ?> <span dir="ltr"><?= e($b['phone']) ?></span></a><?php endif; ?>
  <?php if ($wa): ?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($wa) ?>"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
  <?php if ($dir): ?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($dir) ?>"><?= icon('map-pin') ?><?= e(t('Directions')) ?></a><?php endif; ?>
  <a class="btn secondary" target="_blank" rel="noopener" href="<?= e($share) ?>"><?= icon('send-horizontal') ?><?= e(t('Share')) ?></a>
</div>
<?php if (paid_active($b['featured_until']) && $photos = listing_photos((int)$b['id'])): ?>
<ul class="photos"><?php foreach ($photos as $i => $f): ?><li><a href="photo.php?f=<?= e($f) ?>"><img src="photo.php?f=<?= e($f) ?>" loading="lazy" alt="<?= e(t('Photo {n} of {name}', ['n' => $i + 1, 'name' => $b['name']])) ?>"></a></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if ($rows): ?>
<section class="panel"><h2><?= e(t('Good to know')) ?></h2>
  <dl class="details"><?php foreach ($rows as $r): ?><dt><?= icon($r['icon']) ?><?= e($r['label']) ?></dt><dd><?= details_fields($b['category'])[$r['field']]['type'] === 'phone' ? '<a dir="ltr" href="tel:' . e(preg_replace('/[^\d+]/', '', $known[$r['field']][0])) . '">' . e($known[$r['field']][0]) . '</a>' : '<bdi>' . e($r['text']) . '</bdi>' ?></dd><?php endforeach; ?></dl>
  <?php if ($checked !== null): ?><p class="seen"><?= icon(details_old($b) ? 'clock' : 'check') ?><?= e($checked) ?></p><?php endif; ?></section>
<?php endif; ?>
<?php if ($b['hours'] || $address !== ''): ?>
<section class="panel"><h2><?= e(t('Contact and hours')) ?></h2>
  <dl class="details">
    <?php if ($b['hours']): ?><dt><?= icon('clock') ?><?= e(t('Hours')) ?></dt><dd><?= implode('<br>', array_map('e', hours_lines($b['hours']))) ?></dd><?php endif; ?>
    <?php if ($address !== ''): ?><dt><?= icon('map-pin') ?><?= e(t('Address')) ?></dt><dd><bdi><?= e($address) ?></bdi></dd><?php endif; ?>
  </dl>
  <?php if (!$rows && $checked !== null): ?><p class="seen"><?= icon(details_old($b) ? 'clock' : 'check') ?><?= e($checked) ?></p><?php endif; ?></section>
<?php endif; ?>
<?php if ($missing !== ''): ?><p class="panel"><?= e($missing . ($tel ? ' ' . t('Please call before you go.') : '')) ?></p><?php endif; ?>
<?php if ($b['description']): ?><section class="panel" dir="auto"><?= nl2br(e($b['description'])) ?></section><?php endif; ?>
<p class="muted"><a href="suggest.php?id=<?= (int)$b['id'] ?>"><?= e(t('Wrong or missing information? Suggest a correction')) ?></a></p>
<?php if ($b['owner_id'] === null): ?>
  <div class="cta" style="margin-top:var(--s5)">
    <h3><?= e(t('Is this your business?')) ?></h3>
    <p><?= e(t('Claim it free and add your hours, services and other details yourself.')) ?></p>
    <a class="btn" href="claim.php?id=<?= (int)$b['id'] ?>"><?= e(t('Claim it')) ?></a>
  </div>
<?php endif; ?>
<?php layout_footer();
