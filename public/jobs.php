<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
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
        redirect(basename(__FILE__));
    }
    try {
        job_create((int)$user['id'], $_POST);
        flash(t('Thank you! Your job will appear after review.'));
        redirect('jobs.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$jobs = jobs_active();
$v = function (string $k): string { return e($_POST[$k] ?? ''); };
layout_header(t('Jobs'));
?>
<div class="page-head"><h1><?= e(t('Jobs in D.I. Khan')) ?></h1><p><?= e(t('Local openings posted by shops, offices and families.')) ?></p></div>
<?php if (!$jobs): ?><div class="empty"><?= icon('briefcase') ?><p><?= e(t('No jobs posted right now.')) ?></p><a class="btn secondary" href="#post"><?= icon('plus') ?><?= e(t('Post a job')) ?></a></div><?php endif; ?>
<ul class="cards">
<?php foreach ($jobs as $j): ?>
  <li class="card">
    <strong><?= e($j['title']) ?></strong><?php if ($j['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?>
    <div class="muted"><?= e($j['employer']) ?> · <?= e($j['area']) ?></div>
    <p><?= nl2br(e($j['description'])) ?></p>
    <div><?= e(t('How to apply:')) ?> <span dir="auto"><?= e($j['contact']) ?></span></div>
    <div class="muted"><?= e(t('Open until {date}', ['date' => fmt_date($j['expires_at'])])) ?></div>
    <?php if ($user && ((int)$j['user_id'] === (int)$user['id'] || $user['is_admin'])): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="secondary"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<h2 id="post" class="section"><?= e(t('Post a job')) ?></h2>
<?php if (!$user): ?>
  <p><a href="login.php?next=jobs.php"><?= e(t('Log in')) ?></a> <?= e(t('to post a job.')) ?></p>
<?php else: ?>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label><?= e(t('Job title')) ?> <input name="title" required minlength="5" maxlength="150" value="<?= $v('title') ?>"></label>
    <label><?= e(t('Employer / shop')) ?> <input name="employer" required maxlength="150" value="<?= $v('employer') ?>"></label>
    <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
    <label><?= e(t('Job details (duties, timing, salary)')) ?> <textarea name="description" required minlength="20" maxlength="3000" rows="4"><?= $v('description') ?></textarea></label>
    <label><?= e(t('How to apply (phone or address)')) ?> <input name="contact" required maxlength="150" value="<?= $v('contact') ?>"></label>
    <label><?= e(t('Show until')) ?> <input type="date" name="expires_at" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= e($_POST['expires_at'] ?? date('Y-m-d', strtotime('+14 days'))) ?>"></label>
    <button><?= e(t('Send for review')) ?></button>
  </form>
<?php endif; ?>
<?php layout_footer();
