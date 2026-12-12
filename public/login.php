<?php
require __DIR__ . '/../src/app.php';
$error = null;
$next = $_GET['next'] ?? $_POST['next'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (user_login($_POST['email'] ?? '', $_POST['password'] ?? '')) redirect(safe_next($next));
    $error = 'Wrong email or password.';
}
layout_header('Log in');
?>
<h1>Log in</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($next) ?>">
  <label>Email <input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email"></label>
  <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
  <button>Log in</button>
</form>
<p>New here? <a href="register.php?next=<?= e(urlencode($next)) ?>">Create an account</a></p>
<?php layout_footer();
