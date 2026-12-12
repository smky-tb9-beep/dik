<?php
require __DIR__ . '/../src/app.php';
$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    reset_request($_POST['email'] ?? '');
    $sent = true; // same answer whether or not the email exists
}
layout_header(t('Forgot password'));
?>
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
<?php layout_footer();
