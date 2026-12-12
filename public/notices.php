<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    try {
        notice_create((int)$user['id'], $_POST['title'] ?? '', $_POST['body'] ?? '', $_POST['expires_at'] ?? '');
        flash('Thank you! Your notice will appear after review.');
        redirect('notices.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
layout_header('Notice board');
?>
<h1>Notice board</h1>
<ul class="cards">
<?php foreach (notices_active() as $n): ?>
  <li class="card">
    <strong><?= e($n['title']) ?></strong>
    <div><?= nl2br(e($n['body'])) ?></div>
    <div class="muted">Posted by <?= e($n['poster']) ?> · until <?= e(date('j M Y', strtotime($n['expires_at']))) ?></div>
  </li>
<?php endforeach; ?>
</ul>
<h2>Post a notice</h2>
<?php if (!$user): ?>
  <p><a href="login.php?next=notices.php">Log in</a> to post a notice.</p>
<?php else: ?>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label>Title <input name="title" required minlength="5" maxlength="150" value="<?= e($_POST['title'] ?? '') ?>"></label>
    <label>Details <textarea name="body" required minlength="10" maxlength="2000" rows="4"><?= e($_POST['body'] ?? '') ?></textarea></label>
    <label>Show until <input type="date" name="expires_at" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= e($_POST['expires_at'] ?? date('Y-m-d', strtotime('+7 days'))) ?>"></label>
    <button>Send for review</button>
  </form>
<?php endif; ?>
<?php layout_footer();
