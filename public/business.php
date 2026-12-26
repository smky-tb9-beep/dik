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
$map = $b['lat'] !== null ? 'https://www.openstreetmap.org/?mlat=' . $b['lat'] . '&mlon=' . $b['lng'] . '#map=18/' . $b['lat'] . '/' . $b['lng'] : null;
$dir = directions_url($b['lat'], $b['lng']);
layout_header($b['name'], 'narrow');
?>
<p><a href="directory.php?category=<?= e($b['category']) ?>"><?= icon(text_dir() === 'rtl' ? 'arrow-right' : 'arrow-left') ?> <?= e(category_label($b['category'])) ?></a></p>
<div class="biz-head">
  <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
  <div>
    <h1><?= e($b['name']) ?></h1>
    <span class="tag"><?= e(category_label($b['category'])) ?></span>
    <?php if ($b['area']): ?> <span class="tag"><?= icon('map-pin') ?><?= e($b['area']) ?></span><?php endif; ?>
    <?php if ($b['verified_at']): ?> <span class="tag badge-verified"><?= icon('check') ?><?= e(t('Verified · checked {date}', ['date' => fmt_date(substr($b['verified_at'], 0, 10))])) ?></span><?php endif; ?>
  </div>
</div>
<?php if ($tel || $map): ?>
<div class="biz-actions" data-biz-id="<?= (int)$b['id'] ?>">
  <?php if ($tel): ?><a class="btn" href="tel:<?= e($tel) ?>"><?= icon('phone') ?><?= e(t('Call')) ?> <span dir="ltr"><?= e($b['phone']) ?></span></a><?php endif; ?>
  <?php if ($wa): ?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($wa) ?>"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
  <?php if ($dir): ?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($dir) ?>"><?= icon('map-pin') ?><?= e(t('Directions')) ?></a><?php endif; ?>
  <?php if ($map): ?><a class="btn secondary" target="_blank" rel="noopener" href="<?= e($map) ?>"><?= icon('map-pin') ?><?= e(t('Open in map')) ?></a><?php endif; ?>
</div>
<?php endif; ?>
<?php if (paid_active($b['featured_until']) && $photos = listing_photos((int)$b['id'])): ?>
<ul class="photos"><?php foreach ($photos as $i => $f): ?><li><a href="photo.php?f=<?= e($f) ?>"><img src="photo.php?f=<?= e($f) ?>" loading="lazy" alt="<?= e(t('Photo {n} of {name}', ['n' => $i + 1, 'name' => $b['name']])) ?>"></a></li><?php endforeach; ?></ul>
<?php endif; ?>
<div class="panel">
  <dl class="details">
    <dt><?= icon('phone') ?><?= e(t('Phone')) ?></dt><dd><?= $b['phone'] ? '<span dir="ltr">' . e($b['phone']) . '</span>' : '<span class="muted">' . e(t('Not added yet')) . '</span>' ?></dd>
    <dt><?= icon('map-pin') ?><?= e(t('Address')) ?></dt><dd><?= ($b['address'] || $b['area']) ? e(trim(($b['address'] ?? '') . ($b['address'] && $b['area'] ? ', ' : '') . ($b['area'] ?? ''))) : '<span class="muted">' . e(t('Not added yet')) . '</span>' ?></dd>
    <dt><?= icon('clock') ?><?= e(t('Hours')) ?></dt><dd><?= $b['hours'] ? implode('<br>', array_map('e', hours_lines($b['hours']))) . (($open = assistant_is_open_now($b['hours'])) === null ? '' : ' <span class="tag' . ($open ? ' on' : '') . '">' . e($open ? t('Open now') : t('Closed now')) . '</span>') : '<span class="muted">' . e(t('Not added yet')) . '</span>' ?></dd>
  </dl>
  <?php if ($b['description']): ?><p style="margin:var(--s5) 0 0"><?= nl2br(e($b['description'])) ?></p><?php endif; ?>
</div>
<p class="muted" style="margin-block-start:var(--s4)"><a href="suggest.php?id=<?= (int)$b['id'] ?>"><?= e(t('Wrong or missing information? Suggest a correction')) ?></a></p>
<?php if ($b['owner_id'] === null): ?>
  <div class="cta" style="margin-top:var(--s5)">
    <h3><?= e(t('Is this your business?')) ?></h3>
    <p><?= e(t('Claim it to add your phone number, hours and description.')) ?></p>
    <a class="btn" href="claim.php?id=<?= (int)$b['id'] ?>"><?= e(t('Claim it')) ?></a>
  </div>
<?php endif; ?>
<?php layout_footer();
