<?php
// Ask for blood. ?edit= corrects the person's own request that is waiting or not accepted; ?copy= starts from a closed one.
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$uid = (int)$user['id'];
$editId = (int)($_GET['edit'] ?? 0);
$copyId = $editId ? 0 : (int)($_GET['copy'] ?? 0);
$from = $editId || $copyId ? blood_get($editId ?: $copyId) : null;
if (($editId || $copyId) && (!$from || (int)$from['user_id'] !== $uid || !($editId ? in_array($from['status'], ['pending', 'rejected'], true) : blood_closed($from)))) redirect('my.php');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $editId ? blood_resend($editId, $uid, $_POST) : blood_create($uid, $_POST);
        flash(t('Sent. Do not wait for us: call these donors now and ask the hospital blood bank too.'));
        redirect('donors.php?' . http_build_query(['group' => $_POST['blood_group']]));
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$v = $_POST ?: ($from ?: []);
if (!$_POST && $from && blood_ended($from)) $v['needed_at'] = ''; // the old time has passed
$title = $editId ? t('Edit blood request') : t('Ask for blood');
layout_header($title, 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($title) ?></h1></div></div>
<?php if ($editId && $from['status'] === 'rejected' && $from['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($from['reject_reason'])) ?></span></p><?php endif; ?>
<div class="warn" style="margin-block-end:var(--s4)"><?= icon('phone') ?><p><?= e(t('Do not wait for our review.')) ?> <a href="donors.php"><?= e(t('Call matching donors now')) ?></a> <?= e(t('and ask the hospital blood bank too.')) ?></p></div>
<form class="fm" method="post">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?= blood_form_parts($v) ?>
  <div class="save"><span><?= e(t('Our team checks urgent requests first')) ?></span><button><?= e(t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
