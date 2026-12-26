<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    if (($_POST['action'] ?? '') === 'remove') {
        try {
            job_remove((int)($_POST['id'] ?? 0), $user);
            flash(t('Removed.'));
        } catch (InvalidArgumentException $e) {
            flash($e->getMessage());
        }
        redirect(($_POST['from'] ?? '') === 'my' ? 'my.php' : basename(__FILE__));
    }
}
$jobs = jobs_active();
layout_header(t('Jobs'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Jobs in D.I. Khan')) ?></h1><p><?= e(t('Local openings posted by shops, offices and families.')) ?></p></div><a class="btn" href="post_job.php"><?= icon('plus') ?><?= e(t('Post a job')) ?></a></header>
<?php if (!$jobs): ?><div class="empty"><?= icon('briefcase') ?><p><?= e(t('No jobs posted right now.')) ?></p></div><?php endif; ?>
<ul class="cards">
<?php foreach ($jobs as $j): ?>
  <li class="card item"><span class="ic blue"><?= icon('briefcase') ?></span><div>
    <h2 dir="auto"><?= e($j['title']) ?><?php if ($j['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></h2>
    <div class="muted" dir="auto"><?= e($j['employer']) ?> · <?= e($j['area']) ?></div>
    <p dir="auto"><?= nl2br(e($j['description'])) ?></p>
    <p><b><?= e(t('How to apply:')) ?></b> <bdi><?= e($j['contact']) ?></bdi></p>
    <div class="foot-row"><span class="muted"><?= e(t('Open until {date}', ['date' => fmt_date($j['expires_at'])])) ?></span>
    <?php if ($user && $user['is_admin']): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?></div>
  </div></li>
<?php endforeach; ?>
</ul>
<?php layout_footer();
