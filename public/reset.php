<?php
require __DIR__ . '/../src/app.php';
$token = $_GET['token'] ?? $_POST['token'] ?? '';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) throw new InvalidArgumentException(t('The two passwords do not match.'));
        if (reset_complete($token, $_POST['password'] ?? '')) {
            flash(t('Your password was changed. Please log in.'));
            redirect('login.php');
        }
        $error = t('This link is invalid or has expired. Please ask for a new one.');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
layout_header(t('Choose a new password'), 'narrow');
?>
<div class="panel auth">
<h1><?= e(t('Choose a new password')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?> <a href="forgot.php"><?= e(t('Get a new link')) ?></a></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <label><?= e(t('New password (8+ characters)')) ?> <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <label><?= e(t('Repeat new password')) ?> <input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
  <button><?= e(t('Change password')) ?></button>
</form>
</div>
<?php layout_footer();
