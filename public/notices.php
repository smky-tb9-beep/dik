<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
$edit = null; // the person's own post that is waiting or not accepted, opened from My account
if ($user && ($editId = (int)($_GET['edit'] ?? 0))) {
    $edit = array_column(posts_by_user('notices', (int)$user['id']), null, 'id')[$editId] ?? null;
    if (!$edit || !in_array($edit['status'], ['pending', 'rejected'], true)) redirect('my.php');
}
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
        $n = [$_POST['title'] ?? '', $_POST['body'] ?? '', $_POST['expires_at'] ?? ''];
        $edit ? notice_resend((int)$edit['id'], (int)$user['id'], ...$n) : notice_create((int)$user['id'], ...$n);
        flash(t('Thank you! Your notice will appear after review.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$list = notices_active();
$v = function (string $k) use ($edit): string { return e($_POST[$k] ?? $edit[$k] ?? ''); };
layout_header(t('Notice board'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Notice board')) ?></h1><p><?= e(t('Power cuts, road closures, events, lost and found.')) ?></p></div><a class="btn" href="#post"><?= icon('plus') ?><?= e(t('Post a notice')) ?></a></header>
<?php if (!$list): ?><div class="empty"><?= icon('megaphone') ?><p><?= e(t('No notices right now.')) ?></p></div><?php endif; ?>
<ul class="cards">
<?php foreach ($list as $n): ?>
  <li class="card item"><span class="ic amber"><?= icon('megaphone') ?></span><div>
    <h2 dir="auto"><?= e($n['title']) ?><?php if ($n['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></h2>
    <p dir="auto"><?= nl2br(e($n['body'])) ?></p>
    <div class="foot-row"><span class="muted"><?= e(t('Posted by {name} · until {date}', ['name' => $n['poster'], 'date' => fmt_date($n['expires_at'])])) ?></span>
    <?php if ($user && ((int)$n['user_id'] === (int)$user['id'] || $user['is_admin'])): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?></div>
  </div></li>
<?php endforeach; ?>
</ul>
<h2 id="post" class="section"><?= e($edit ? t('Edit notice') : t('Post a notice')) ?></h2>
<?php if (!$user): ?>
  <div class="empty"><?= icon('user') ?><p><?= e(t('Log in')) ?> <?= e(t('to post a notice.')) ?></p><a class="btn" href="login.php?next=notices.php"><?= e(t('Log in')) ?></a></div>
<?php elseif ((string)$user['phone'] === ''): ?>
  <?= phone_first() ?>
<?php else: ?>
  <?php if ($edit && $edit['status'] === 'rejected' && $edit['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($edit['reject_reason'])) ?></span></p><?php endif; ?>
  <form class="fm" method="post" action="notices.php<?= $edit ? '?edit=' . (int)$edit['id'] : '' ?>#post">
    <?= form_error($error) ?>
    <?= csrf_field() ?>
    <?= form_part(t('The notice'), t('Your name is shown with it.'),
        '<label class="full">' . e(t('Title')) . ' <input name="title" dir="auto" required minlength="5" maxlength="150" value="' . $v('title') . '"></label>'
        . '<label class="full">' . e(t('Details')) . ' <textarea name="body" dir="auto" required minlength="10" maxlength="2000" rows="5">' . $v('body') . '</textarea></label>'
        . '<label>' . e(t('Show until')) . ' <input type="date" name="expires_at" required min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+60 days')) . '" value="' . e($_POST['expires_at'] ?? $edit['expires_at'] ?? date('Y-m-d', strtotime('+7 days'))) . '"></label>') ?>
    <div class="save"><span><?= e(t('Our team checks every notice')) ?></span><button><?= e(t('Send for review')) ?></button></div>
  </form>
<?php endif; ?>
<?php layout_footer();
