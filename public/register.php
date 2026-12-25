<?php
require __DIR__ . '/../src/app.php';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!rate_ok('register', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 5, 10)) {
        http_response_code(429);
        $error = t('Too many attempts. Please wait a while and try again.');
    } else {
        try {
            user_register($_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['password'] ?? '', $_POST['area'] ?? '');
            user_login($_POST['email'], $_POST['password']);
            flash(t('Welcome! Your account is ready.'));
            redirect(safe_next($_POST['next'] ?? null));
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}
layout_header(t('Create account'), 'narrow');
?>
<div class="panel auth">
<h1><?= e(t('Create account')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($_GET['next'] ?? $_POST['next'] ?? '') ?>">
  <label><?= e(t('Full name')) ?> <input name="name" required maxlength="100" value="<?= e($_POST['name'] ?? '') ?>" autocomplete="name"></label>
  <label><?= e(t('Email')) ?> <input type="email" dir="ltr" name="email" required value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email"></label>
  <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= e($_POST['area'] ?? '') ?>"></label>
  <label><?= e(t('Password (8+ characters)')) ?> <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <p class="muted"><a href="privacy.php"><?= e(t('How we use your information')) ?></a></p>
  <button><?= e(t('Create account')) ?></button>
</form>
<p><?= e(t('Already have an account?')) ?> <a href="login.php"><?= e(t('Log in')) ?></a></p>
</div>
<?php layout_footer();
