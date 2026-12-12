<?php
require __DIR__ . '/../src/app.php';
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        user_register($_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['password'] ?? '', $_POST['area'] ?? '');
        user_login($_POST['email'], $_POST['password']);
        flash('Welcome! Your account is ready.');
        redirect(safe_next($_POST['next'] ?? null));
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
layout_header('Create account');
?>
<h1>Create account</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="next" value="<?= e($_GET['next'] ?? $_POST['next'] ?? '') ?>">
  <label>Full name <input name="name" required maxlength="100" value="<?= e($_POST['name'] ?? '') ?>" autocomplete="name"></label>
  <label>Email <input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email"></label>
  <label>Area / Mohalla <input name="area" required maxlength="100" value="<?= e($_POST['area'] ?? '') ?>"></label>
  <label>Password (8+ characters) <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
  <button>Create account</button>
</form>
<p>Already have an account? <a href="login.php">Log in</a></p>
<?php layout_footer();
