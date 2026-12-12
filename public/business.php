<?php
require __DIR__ . '/../src/app.php';
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b) {
    http_response_code(404);
    layout_header(t('Not found'));
    echo '<h1>' . e(t('Business not found')) . '</h1><p><a href="directory.php">' . e(t('Back to directory')) . '</a></p>';
    layout_footer();
    exit;
}
layout_header($b['name']);
?>
<h1><?= e($b['name']) ?></h1>
<p><span class="tag" style="margin-inline-start:0"><?= e(category_label($b['category'])) ?></span></p>
<dl class="details">
  <?php if ($b['phone']): ?><dt><?= e(t('Phone')) ?></dt><dd><a dir="ltr" href="tel:<?= e(preg_replace('/[^\d+]/', '', $b['phone'])) ?>"><?= e($b['phone']) ?></a></dd><?php endif; ?>
  <?php if ($b['area']): ?><dt><?= e(t('Area')) ?></dt><dd><?= e($b['area']) ?></dd><?php endif; ?>
  <?php if ($b['address']): ?><dt><?= e(t('Address')) ?></dt><dd><?= e($b['address']) ?></dd><?php endif; ?>
  <?php if ($b['hours']): ?><dt><?= e(t('Hours')) ?></dt><dd><?= e($b['hours']) ?></dd><?php endif; ?>
  <?php if ($b['lat'] !== null): ?><dt><?= e(t('Map')) ?></dt><dd><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($b['lat']) ?>&amp;mlon=<?= e($b['lng']) ?>#map=18/<?= e($b['lat']) ?>/<?= e($b['lng']) ?>"><?= e(t('Open in map')) ?></a></dd><?php endif; ?>
</dl>
<?php if ($b['description']): ?><p><?= nl2br(e($b['description'])) ?></p><?php endif; ?>
<?php if ($b['owner_id'] === null): ?>
  <p class="claim"><?= e(t('Is this your business?')) ?> <a href="claim.php?id=<?= (int)$b['id'] ?>"><?= e(t('Claim it')) ?></a></p>
<?php endif; ?>
<?php layout_footer();
