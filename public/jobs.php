<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
$edit = null; // the person's own post that is waiting or not accepted, opened from My account
if ($user && ($editId = (int)($_GET['edit'] ?? 0))) {
    $edit = array_column(posts_by_user('jobs', (int)$user['id']), null, 'id')[$editId] ?? null;
    if (!$edit || !in_array($edit['status'], ['pending', 'rejected'], true)) redirect('my.php');
}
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
        $edit ? job_resend((int)$edit['id'], (int)$user['id'], $_POST) : job_create((int)$user['id'], $_POST);
        flash(t('Thank you! Your job will appear after review.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$jobs = jobs_active();
$v = function (string $k) use ($edit): string { return e($_POST[$k] ?? $edit[$k] ?? ''); };
layout_header(t('Jobs'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Jobs in D.I. Khan')) ?></h1><p><?= e(t('Local openings posted by shops, offices and families.')) ?></p></div><a class="btn" href="#post"><?= icon('plus') ?><?= e(t('Post a job')) ?></a></header>
<?php if (!$jobs): ?><div class="empty"><?= icon('briefcase') ?><p><?= e(t('No jobs posted right now.')) ?></p></div><?php endif; ?>
<ul class="cards">
<?php foreach ($jobs as $j): ?>
  <li class="card item"><span class="ic blue"><?= icon('briefcase') ?></span><div>
    <h2 dir="auto"><?= e($j['title']) ?><?php if ($j['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></h2>
    <div class="muted" dir="auto"><?= e($j['employer']) ?> · <?= e($j['area']) ?></div>
    <p dir="auto"><?= nl2br(e($j['description'])) ?></p>
    <p><b><?= e(t('How to apply:')) ?></b> <bdi><?= e($j['contact']) ?></bdi></p>
    <div class="foot-row"><span class="muted"><?= e(t('Open until {date}', ['date' => fmt_date($j['expires_at'])])) ?></span>
    <?php if ($user && ((int)$j['user_id'] === (int)$user['id'] || $user['is_admin'])): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?></div>
  </div></li>
<?php endforeach; ?>
</ul>
<h2 id="post" class="section"><?= e($edit ? t('Edit job') : t('Post a job')) ?></h2>
<?php if (!$user): ?>
  <div class="empty"><?= icon('user') ?><p><?= e(t('Log in')) ?> <?= e(t('to post a job.')) ?></p><a class="btn" href="login.php?next=jobs.php"><?= e(t('Log in')) ?></a></div>
<?php elseif ((string)$user['phone'] === ''): ?>
  <?= phone_first() ?>
<?php else: ?>
  <?php if ($edit && $edit['status'] === 'rejected' && $edit['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($edit['reject_reason'])) ?></span></p><?php endif; ?>
  <form class="fm" method="post" action="jobs.php<?= $edit ? '?edit=' . (int)$edit['id'] : '' ?>#post">
    <?= form_error($error) ?>
    <?= csrf_field() ?>
    <?= form_part(t('The job'), t('What people see first in the list.'),
        '<label class="full">' . e(t('Job title')) . ' <input name="title" dir="auto" required minlength="5" maxlength="150" value="' . $v('title') . '"></label>'
        . '<label>' . e(t('Employer / shop')) . ' <input name="employer" dir="auto" required maxlength="150" value="' . $v('employer') . '"></label>'
        . '<label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required maxlength="100" value="' . $v('area') . '"></label>'
        . '<label class="full">' . e(t('Job details (duties, timing, salary)')) . ' <textarea name="description" dir="auto" required minlength="20" maxlength="3000" rows="5">' . $v('description') . '</textarea></label>') ?>
    <?= form_part(t('Applying'), t('Everyone can see how to apply once the job is live.'),
        '<label>' . e(t('How to apply (phone or address)')) . ' <input name="contact" dir="auto" required maxlength="150" value="' . $v('contact') . '"></label>'
        . '<label>' . e(t('Show until')) . ' <input type="date" name="expires_at" required min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+60 days')) . '" value="' . e($_POST['expires_at'] ?? $edit['expires_at'] ?? date('Y-m-d', strtotime('+14 days'))) . '"></label>') ?>
    <div class="save"><span><?= e(t('Our team checks every job')) ?></span><button><?= e(t('Send for review')) ?></button></div>
  </form>
<?php endif; ?>
<?php layout_footer();
