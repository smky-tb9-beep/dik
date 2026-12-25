<?php
// Open to guests too: Google Play needs a web page that explains how to delete an account without the app.
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    if (!rate_ok('login', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 10, 30)) {
        http_response_code(429);
        $error = t('Too many attempts. Please wait a while and try again.');
    } else {
        try {
            user_delete((int)$user['id'], $_POST['password'] ?? '');
            user_logout();
            flash(t('Your account and its data have been deleted.'));
            redirect('index.php');
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
}
layout_header(t('Delete account'), 'narrow');
?>
<div class="panel auth">
<h1><?= e(t('Delete account')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<p><?= e(t('This deletes, at once and for good:')) ?></p>
<ul>
  <li><?= e(t('your name, email, area and password')) ?></li>
  <li><?= e(t('your blood donor details')) ?></li>
  <li><?= e(t('your jobs, notices and business claims')) ?></li>
  <li><?= e(t('businesses you added, with their photos')) ?></li>
</ul>
<p class="muted"><?= e(t('A business you claimed but did not add stays in the directory without an owner.')) ?></p>
<?php if ($user): ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <label><?= e(t('Enter your password to confirm')) ?> <input type="password" name="password" required autocomplete="current-password"></label>
  <button><?= e(t('Delete my account for good')) ?></button>
</form>
<p><a href="forgot.php"><?= e(t('Forgot password?')) ?></a></p>
<?php else: ?>
<p><a class="btn" href="login.php?next=account_delete.php"><?= e(t('Log in')) ?></a> <?= e(t('to delete your account.')) ?></p>
<?php endif; ?>
<p><a href="privacy.php"><?= e(t('Privacy policy')) ?></a></p>
</div>
<?php layout_footer();
