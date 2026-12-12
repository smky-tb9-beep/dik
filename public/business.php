<?php
require __DIR__ . '/../src/app.php';
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b) {
    http_response_code(404);
    layout_header('Not found');
    echo '<h1>Business not found</h1><p><a href="directory.php">Back to directory</a></p>';
    layout_footer();
    exit;
}
layout_header($b['name']);
?>
<h1><?= e($b['name']) ?></h1>
<p><span class="tag"><?= e(CATEGORIES[$b['category']] ?? $b['category']) ?></span></p>
<dl class="details">
  <?php if ($b['phone']): ?><dt>Phone</dt><dd><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $b['phone'])) ?>"><?= e($b['phone']) ?></a></dd><?php endif; ?>
  <?php if ($b['area']): ?><dt>Area</dt><dd><?= e($b['area']) ?></dd><?php endif; ?>
  <?php if ($b['address']): ?><dt>Address</dt><dd><?= e($b['address']) ?></dd><?php endif; ?>
  <?php if ($b['hours']): ?><dt>Hours</dt><dd><?= e($b['hours']) ?></dd><?php endif; ?>
  <?php if ($b['lat'] !== null): ?><dt>Map</dt><dd><a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= e($b['lat']) ?>&amp;mlon=<?= e($b['lng']) ?>#map=18/<?= e($b['lat']) ?>/<?= e($b['lng']) ?>">Open in map</a></dd><?php endif; ?>
</dl>
<?php if ($b['description']): ?><p><?= nl2br(e($b['description'])) ?></p><?php endif; ?>
<?php if ($b['owner_id'] === null): ?>
  <p class="claim">Is this your business? <a href="claim.php?id=<?= (int)$b['id'] ?>">Claim it</a></p>
<?php endif; ?>
<?php layout_footer();
