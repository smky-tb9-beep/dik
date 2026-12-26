<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    if (($_POST['action'] ?? '') === 'remove') {
        try {
            notice_remove((int)($_POST['id'] ?? 0), $user);
            flash(t('Removed.'));
        } catch (InvalidArgumentException $e) {
            flash($e->getMessage());
        }
        redirect(basename(__FILE__));
    }
    try {
        notice_create((int)$user['id'], $_POST['title'] ?? '', $_POST['body'] ?? '', $_POST['expires_at'] ?? '');
        flash(t('Thank you! Your notice will appear after review.'));
        redirect('notices.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$list = notices_active();
layout_header(t('Notice board'));
?>
<div class="page-head"><h1><?= e(t('Notice board')) ?></h1><p><?= e(t('Power cuts, road closures, events, lost and found.')) ?></p></div>
<?php if (!$list): ?><div class="empty"><?= icon('megaphone') ?><p><?= e(t('No notices right now.')) ?></p><a class="btn secondary" href="#post"><?= icon('plus') ?><?= e(t('Post a notice')) ?></a></div><?php endif; ?>
<ul class="cards">
<?php foreach ($list as $n): ?>
  <li class="card">
    <strong><?= e($n['title']) ?></strong><?php if ($n['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?>
    <div><?= nl2br(e($n['body'])) ?></div>
    <div class="muted"><?= e(t('Posted by {name} · until {date}', ['name' => $n['poster'], 'date' => fmt_date($n['expires_at'])])) ?></div>
    <?php if ($user && ((int)$n['user_id'] === (int)$user['id'] || $user['is_admin'])): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="secondary"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>
<h2 id="post" class="section"><?= e(t('Post a notice')) ?></h2>
<?php if (!$user): ?>
  <p><a href="login.php?next=notices.php"><?= e(t('Log in')) ?></a> <?= e(t('to post a notice.')) ?></p>
<?php else: ?>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label><?= e(t('Title')) ?> <input name="title" required minlength="5" maxlength="150" value="<?= e($_POST['title'] ?? '') ?>"></label>
    <label><?= e(t('Details')) ?> <textarea name="body" required minlength="10" maxlength="2000" rows="4"><?= e($_POST['body'] ?? '') ?></textarea></label>
    <label><?= e(t('Show until')) ?> <input type="date" name="expires_at" required min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+60 days')) ?>" value="<?= e($_POST['expires_at'] ?? date('Y-m-d', strtotime('+7 days'))) ?>"></label>
    <button><?= e(t('Send for review')) ?></button>
  </form>
<?php endif; ?>
<?php layout_footer();
