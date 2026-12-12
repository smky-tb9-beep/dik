<?php
require __DIR__ . '/../src/app.php';
$error = null;
$next = $_GET['next'] ?? $_POST['next'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (user_login($_POST['email'] ?? '', $_POST['password'] ?? '')) redirect(safe_next($next));
    $error = t('Wrong email or password.');
}
layout_header(t('Log in'), 'narrow');
?>
<div class="panel auth">
<h1><?= e(t('Log in')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <label><?= e(t('Email')) ?> <input type="email" dir="ltr" name="email" required value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email"></label>
  <label><?= e(t('Password')) ?> <input type="password" name="password" required autocomplete="current-password"></label>
  <button><?= e(t('Log in')) ?></button>
</form>
<p><a href="forgot.php"><?= e(t('Forgot password?')) ?></a></p>
<p><?= e(t('New here?')) ?> <a href="register.php?next=<?= e(urlencode($next)) ?>"><?= e(t('Create an account')) ?></a></p>
</div>
<?php layout_footer();
