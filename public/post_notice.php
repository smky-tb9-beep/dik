<?php
// Post a notice. ?edit= corrects the person's own one that is waiting or not accepted; ?copy= starts from an ended one.
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$uid = (int)$user['id'];
$editId = (int)($_GET['edit'] ?? 0);
$copyId = $editId ? 0 : (int)($_GET['copy'] ?? 0);
$from = $editId || $copyId ? notice_get($editId ?: $copyId) : null;
if (($editId || $copyId) && (!$from || (int)$from['user_id'] !== $uid || !($editId ? in_array($from['status'], ['pending', 'rejected'], true) : notice_closed($from)))) redirect('my.php');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $files = $_FILES['photos'] ?? [];
        $d = $_POST + ['type' => '']; // no type chosen is an error here, not a request from an old app
        $editId ? notice_resend($editId, $uid, $d, $files) : notice_create($uid, $d, $files, $copyId ?: null);
        flash(t('Thank you! Your notice will appear after review.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$title = $editId ? t('Edit notice') : t('Post a notice');
layout_header($title, 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($title) ?></h1></div></div>
<?php if ($editId && $from['status'] === 'rejected' && $from['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($from['reject_reason'])) ?></span></p><?php endif; ?>
<form class="fm" method="post" enctype="multipart/form-data">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?= notice_form_parts(notice_form_values($from, $_POST, (bool)$copyId), $from['photos'] ?? []) ?>
  <div class="save"><span><?= e(t('Our team checks every notice')) ?></span><button><?= e(t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
