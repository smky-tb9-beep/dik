<?php
// One live notice. An ended, waiting or unknown one says only that it has ended, so nothing about it is given away.
require __DIR__ . '/../src/app.php';
$n = notice_get((int)($_GET['id'] ?? 0));
if (!$n || !notice_live($n)) {
    http_response_code(404);
    layout_header(t('This notice has ended'), 'narrow');
    echo '<div class="empty">' . icon('megaphone') . '<p>' . e(t('This notice has ended')) . '</p><a class="btn secondary" href="notices.php">' . e(t('See all notices')) . '</a></div>';
    layout_footer();
    exit;
}
$share = 'https://wa.me/?text=' . rawurlencode($n['title'] . "\n" . notice_when($n) . ($n['area'] ? "\n" . $n['area'] : '') . "\n" . APP_URL . '/notice.php?id=' . (int)$n['id']);
layout_header($n['title'], 'mid');
?>
<p class="crumb"><a href="notices.php"><?= e(t('All notices')) ?></a></p>
<div class="jp" data-notice-page="<?= (int)$n['id'] ?>">
<div class="sheet">
  <div class="pad"><h1 dir="auto"><?= e($n['title']) ?></h1>
    <p class="by"><?= e(notice_kind($n)) ?><?= notice_badge($n) . notice_important($n) ?></p></div>
  <div class="pad"><h2><?= e(t('Details')) ?></h2><p dir="auto"><?= nl2br(e($n['body'])) ?></p>
    <p class="by"><?= e(t('Posted by {name}', ['name' => "\u{2068}" . $n['poster'] . "\u{2069}"])) ?></p></div>
  <?php if ($n['photos'] || $n['source']): ?><div class="pad"><?php if ($n['photos']): ?><h2><?= e(t('Pictures')) ?></h2><?= post_pictures($n['photos']) ?><?php endif; ?>
    <?php if ($n['source']): ?><p class="by"<?= $n['photos'] ? ' style="margin-block-start:var(--s2)"' : '' ?>><?= e(t('From:')) ?> <bdi><?= e($n['source']) ?></bdi></p><?php endif; ?></div><?php endif; ?>
</div>
<aside class="apply">
  <div class="sheet"><div class="pad"><h2><?= e(t('When and where')) ?></h2>
    <p><b><?= e(notice_when($n)) ?></b></p>
    <?php if ($n['place']): ?><p dir="auto"><?= e($n['place']) ?></p><?php endif; ?>
    <?php if ($n['area']): ?><p dir="auto"><?= e($n['area']) ?></p><?php endif; ?></div>
    <div class="pad">
    <?php if ($n['phone']): ?><a class="btn" href="tel:<?= e(preg_replace('/[^\d+]/', '', $n['phone'])) ?>"><?= icon('phone') ?><?= e(t('Call')) ?> <span dir="ltr"><?= e($n['phone']) ?></span></a><?php endif; ?>
    <?php if ($n['whatsapp']): ?><a class="btn<?= $n['phone'] ? ' secondary' : '' ?>" href="<?= e(whatsapp_url($n['whatsapp'])) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
    <a class="btn secondary" href="<?= e($share) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('Share on WhatsApp')) ?></a></div></div>
  <?php if (!$n['official'] && in_array($n['type'], NOTICE_PROVEN, true)): ?><div class="warn"><?= icon('megaphone') ?><p><?= e(t('A member shared this. Our team has not confirmed it with the office.')) ?></p></div><?php endif; ?>
  <?php if (($user = current_user()) && $user['is_admin']): ?><form method="post" action="notices.php" style="margin-block-start:var(--s4)"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form><?php endif; ?>
</aside>
</div>
<?php layout_footer();
