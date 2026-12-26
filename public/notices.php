<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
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
        redirect(($_POST['from'] ?? '') === 'my' ? 'my.php' : basename(__FILE__));
    }
}
$list = notices_active();
layout_header(t('Notice board'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Notice board')) ?></h1><p><?= e(t('Power cuts, road closures, events, lost and found.')) ?></p></div><a class="btn" href="post_notice.php"><?= icon('plus') ?><?= e(t('Post a notice')) ?></a></header>
<?php if (!$list): ?><div class="empty"><?= icon('megaphone') ?><p><?= e(t('No notices right now.')) ?></p></div><?php endif; ?>
<ul class="cards">
<?php foreach ($list as $n): ?>
  <li class="card item"><span class="ic amber"><?= icon('megaphone') ?></span><div>
    <h2 dir="auto"><?= e($n['title']) ?><?php if ($n['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></h2>
    <p dir="auto"><?= nl2br(e($n['body'])) ?></p>
    <div class="foot-row"><span class="muted"><?= e(t('Posted by {name} · until {date}', ['name' => $n['poster'], 'date' => fmt_date($n['expires_at'])])) ?></span>
    <?php if ($user && $user['is_admin']): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form>
    <?php endif; ?></div>
  </div></li>
<?php endforeach; ?>
</ul>
<?php layout_footer();
