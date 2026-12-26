<?php
// Post a job, or with ?edit= correct the person's own one that is waiting or not accepted.
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$edit = null;
if ($editId = (int)($_GET['edit'] ?? 0)) {
    $edit = array_column(posts_by_user('jobs', (int)$user['id']), null, 'id')[$editId] ?? null;
    if (!$edit || !in_array($edit['status'], ['pending', 'rejected'], true)) redirect('my.php');
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $edit ? job_resend((int)$edit['id'], (int)$user['id'], $_POST) : job_create((int)$user['id'], $_POST);
        flash(t('Thank you! Your job will appear after review.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$v = function (string $k) use ($edit): string { return e($_POST[$k] ?? $edit[$k] ?? ''); };
layout_header($edit ? t('Edit job') : t('Post a job'), 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($edit ? t('Edit job') : t('Post a job')) ?></h1></div></div>
<?php if ($edit && $edit['status'] === 'rejected' && $edit['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($edit['reject_reason'])) ?></span></p><?php endif; ?>
<form class="fm" method="post">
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
<?php layout_footer();
