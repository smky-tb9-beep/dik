<?php
// Post a notice, or with ?edit= correct the person's own one that is waiting or not accepted.
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$edit = null;
if ($editId = (int)($_GET['edit'] ?? 0)) {
    $edit = array_column(posts_by_user('notices', (int)$user['id']), null, 'id')[$editId] ?? null;
    if (!$edit || !in_array($edit['status'], ['pending', 'rejected'], true)) redirect('my.php');
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $n = [$_POST['title'] ?? '', $_POST['body'] ?? '', $_POST['expires_at'] ?? ''];
        $edit ? notice_resend((int)$edit['id'], (int)$user['id'], ...$n) : notice_create((int)$user['id'], ...$n);
        flash(t('Thank you! Your notice will appear after review.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$v = function (string $k) use ($edit): string { return e($_POST[$k] ?? $edit[$k] ?? ''); };
layout_header($edit ? t('Edit notice') : t('Post a notice'), 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($edit ? t('Edit notice') : t('Post a notice')) ?></h1></div></div>
<?php if ($edit && $edit['status'] === 'rejected' && $edit['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($edit['reject_reason'])) ?></span></p><?php endif; ?>
<form class="fm" method="post">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?= form_part(t('The notice'), t('Your name is shown with it.'),
      '<label class="full">' . e(t('Title')) . ' <input name="title" dir="auto" required minlength="5" maxlength="150" value="' . $v('title') . '"></label>'
      . '<label class="full">' . e(t('Details')) . ' <textarea name="body" dir="auto" required minlength="10" maxlength="2000" rows="5">' . $v('body') . '</textarea></label>'
      . '<label>' . e(t('Show until')) . ' <input type="date" name="expires_at" required min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+60 days')) . '" value="' . e($_POST['expires_at'] ?? $edit['expires_at'] ?? date('Y-m-d', strtotime('+7 days'))) . '"></label>') ?>
  <div class="save"><span><?= e(t('Our team checks every notice')) ?></span><button><?= e(t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
