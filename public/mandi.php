<?php
require __DIR__ . '/../src/app.php';
$latest = mandi_latest();
layout_header(t('Mandi rates'), 'narrow');
?>
<div class="page-head"><h1><?= e(t('Mandi rates')) ?></h1><p><?= e(t('Daily prices of vegetables, flour, meat')) ?></p></div>
<?php if (!$latest): ?>
  <div class="empty"><?= icon('wheat') ?><p><?= e(t('Rates have not been added yet.')) ?></p></div>
<?php else: ?>
  <p class="muted"><?= e(t('Rates for {date}, in rupees. Prices in your shop may differ.', ['date' => fmt_date($latest['date'])])) ?></p>
  <div class="table-wrap"><table class="queue">
    <tr><th><?= e(t('Item')) ?></th><th><?= e(t('Unit')) ?></th><th><?= e(t('Price (Rs)')) ?></th></tr>
    <?php foreach ($latest['rows'] as $r): ?>
    <tr><td><?= e(mandi_name($r)) ?></td><td><?= e(mandi_unit($r)) ?></td><td><span dir="ltr"><?= e(mandi_range($r['price_min'], $r['price_max'])) ?></span></td></tr>
    <?php endforeach; ?>
  </table></div>
<?php endif; ?>
<?php layout_footer();
