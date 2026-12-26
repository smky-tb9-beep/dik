<?php
// Post a job. ?edit= corrects the person's own one that is waiting or not accepted; ?copy= starts from a closed one.
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$uid = (int)$user['id'];
$editId = (int)($_GET['edit'] ?? 0);
$copyId = $editId ? 0 : (int)($_GET['copy'] ?? 0);
$from = $editId || $copyId ? job_get($editId ?: $copyId) : null;
if (($editId || $copyId) && (!$from || (int)$from['user_id'] !== $uid || !($editId ? in_array($from['status'], ['pending', 'rejected'], true) : job_closed($from)))) redirect('my.php');
$shops = job_shops($uid);
$shop = array_column($shops, null, 'id')[(int)($_GET['shop'] ?? 0)] ?? $shops[0] ?? null;
$error = $again = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $again = job_form_step($_POST);
    if (!$again) {
        try {
            $files = $_FILES['photos'] ?? [];
            $editId ? job_resend($editId, $uid, $_POST, $files) : job_create($uid, $_POST, $files, $copyId ?: null);
            flash(t('Thank you! Your job will appear after review.'));
            redirect('my.php');
        } catch (InvalidArgumentException $e) {
            $error = $e;
        }
    }
}
$v = job_form_values($from, $again ?? $_POST, $shop);
if ($copyId && !$_POST) $v['expires_at'] = date('Y-m-d', strtotime('+14 days'));
$title = $editId ? t('Edit job') : t('Post a job');
layout_header($title, 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($title) ?></h1><p><?= e(t('One advertisement can have one post or many.')) ?></p></div></div>
<?php if ($editId && $from['status'] === 'rejected' && $from['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($from['reject_reason'])) ?></span></p><?php endif; ?>
<form class="fm" method="post" enctype="multipart/form-data">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?= job_form_parts($v, $shops, $from['photos'] ?? []) ?>
  <div class="save"><span><?= e(t('Our team checks every job')) ?></span><button><?= e(t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
