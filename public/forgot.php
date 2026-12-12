<?php
require __DIR__ . '/../src/app.php';
$sent = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($sent) csrf_check();
ob_start();
layout_header(t('Forgot password'), 'narrow');
?>
<div class="panel auth">
<h1><?= e(t('Forgot password')) ?></h1>
<?php if ($sent): ?>
  <p class="flash" role="status"><?= e(t('If an account exists for that email, we have sent a link to reset the password. Check your inbox and spam folder.')) ?></p>
  <p><a href="login.php"><?= e(t('Back to log in')) ?></a></p>
<?php else: ?>
  <p class="muted"><?= e(t('Enter your email and we will send you a link to choose a new password.')) ?></p>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label><?= e(t('Email')) ?> <input type="email" dir="ltr" name="email" required autocomplete="email"></label>
    <button><?= e(t('Send reset link')) ?></button>
  </form>
<?php endif; ?>
</div>
<?php layout_footer();
$html = ob_get_clean();
if (!$sent) {
    echo $html;
    exit;
}
// Same page, same timing for every email: the lookup and the (possibly slow) SMTP send run after the response is closed.
$email = $_POST['email'] ?? '';
respond_then($html, function () use ($email) { reset_request($email); });
