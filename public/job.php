<?php
// One live job. A closed, waiting or unknown one says only that it is closed, so nothing about it is given away.
require __DIR__ . '/../src/app.php';
$j = job_get((int)($_GET['id'] ?? 0));
if (!$j || !job_live($j)) {
    http_response_code(404);
    layout_header(t('This job is closed'), 'narrow');
    echo '<div class="empty">' . icon('briefcase') . '<p>' . e(t('This job is closed')) . '</p><a class="btn secondary" href="jobs.php">' . e(t('See open jobs')) . '</a></div>';
    layout_footer();
    exit;
}
$apply = job_apply($j);
[$left, $soon] = job_left($j);
$gov = $j['kind'] === 'government';
$share = 'https://wa.me/?text=' . rawurlencode($j['title'] . "\n" . $j['employer'] . "\n" . APP_URL . '/job.php?id=' . (int)$j['id']);
layout_header($j['title'], 'mid');
?>
<p class="crumb"><a href="jobs.php"><?= e(t('All jobs')) ?></a></p>
<div class="jp">
<div class="sheet">
  <div class="pad"><h1 dir="auto"><?= e($j['title']) ?></h1>
    <p><?= $j['shop_id'] ? '<a href="business.php?id=' . $j['shop_id'] . '"><bdi>' . e($j['employer']) . '</bdi></a>' : '<bdi>' . e($j['employer']) . '</bdi>' ?><?= job_badge($j) ?></p>
    <p class="by"><?= implode(' · ', array_filter(['<bdi>' . e($j['area']) . '</bdi>', e(job_times()[$j['job_time']] ?? ''), $j['open_to'] === 'any' ? '' : e(t('Only {who}', ['who' => job_open_to()[$j['open_to']]]))])) ?></p></div>
  <table class="posts"><thead><tr><th><?= e(t('Post')) ?></th><th><?= e(t('People needed')) ?></th><th><?= e(t('Education')) ?></th><th><?= e(t('Salary')) ?></th></tr></thead><tbody>
  <?php foreach ($j['posts'] as $p): ?><tr><td><bdi><?= e($p['name']) ?></bdi><?php if ($p['needs']): ?><small dir="auto"><?= e($p['needs']) ?></small><?php endif; ?></td><td><?= (int)$p['seats'] ?><span class="u"> <?= e(t('needed')) ?></span></td><td><?= e(job_education()[$p['education']] ?? '') ?></td><td><bdi><?= e($p['pay'] ?? t('To be discussed')) ?></bdi></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php if ($j['description'] !== ''): ?><div class="pad"><h2><?= e(t('Details')) ?></h2><p dir="auto"><?= nl2br(e($j['description'])) ?></p></div><?php endif; ?>
  <?php if ($j['photos'] || $j['source']): ?><div class="pad"><h2><?= e(t('Advertisement')) ?></h2><?= $j['photos'] ? post_pictures($j['photos']) : '' ?>
    <?php if ($j['source']): ?><p class="by" style="margin-block-start:var(--s2)"><?= e(t('From:')) ?> <bdi><?= e($j['source']) ?></bdi></p><?php endif; ?></div><?php endif; ?>
</div>
<aside class="apply">
  <div class="sheet"><div class="pad"><h2><?= e(t('How to apply')) ?></h2>
    <p><?= e(t('Last date')) ?> <b><?= e(fmt_date($j['expires_at'])) ?></b><?php if ($soon): ?> <span class="soon"><?= e($left) ?></span><?php endif; ?></p>
    <?php if (isset($apply['website'])): ?><a class="btn" href="<?= e($apply['website']) ?>" target="_blank" rel="noopener noreferrer nofollow ugc"><?= e($gov ? t('Open official website') : t('Open website')) ?></a><?php endif; ?>
    <?php if (isset($apply['phone'])): ?><a class="btn<?= isset($apply['website']) ? ' secondary' : '' ?>" href="tel:<?= e(preg_replace('/[^\d+]/', '', $apply['phone'])) ?>"><?= icon('phone') ?><?= e(t('Call')) ?> <span dir="ltr"><?= e($apply['phone']) ?></span></a><?php endif; ?>
    <?php if (isset($apply['whatsapp'])): ?><a class="btn<?= count($apply) > 1 ? ' secondary' : '' ?>" href="<?= e(whatsapp_url($apply['whatsapp'])) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
    <?php if (isset($apply['address'])): ?><p><?= e(t('Visit or send papers to:')) ?> <bdi><?= e($apply['address']) ?></bdi></p><?php endif; ?>
    <?php if (isset($apply['text'])): ?><p dir="auto"><?= e($apply['text']) ?></p><?php endif; ?></div>
    <div class="pad"><a class="btn secondary" href="<?= e($share) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('Share on WhatsApp')) ?></a></div></div>
  <div class="warn"><?= icon('megaphone') ?><p><b><?= e(t('Never pay money to get a job.')) ?></b> <?= e($gov ? t('Check the official website before you send any fee or papers.') : t('Do not send original papers before you have met the employer.')) ?></p></div>
  <?php if (($user = current_user()) && $user['is_admin']): ?><form method="post" action="jobs.php" style="margin-block-start:var(--s4)"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form><?php endif; ?>
</aside>
</div>
<?php layout_footer();
