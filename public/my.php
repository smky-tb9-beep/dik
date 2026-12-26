<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        listing_owner_update((int)($_POST['id'] ?? 0), (int)$user['id'], $_POST);
        flash(t('Saved.'));
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$mine = listings_owned_by((int)$user['id']);
$stats = listing_stats(array_column($mine, 'id'));
$statusLabel = ['pending' => t('Waiting for review'), 'approved' => t('Published'), 'rejected' => t('Not accepted')];
layout_header(t('My businesses'), 'narrow');
?>
<h1><?= e(t('My businesses')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$mine): ?><p><?= e(t('You have no businesses yet.')) ?> <a href="add.php"><?= e(t('Add one')) ?></a> · <a href="directory.php"><?= e(t('Find yours in the directory and claim it')) ?></a></p><?php endif; ?>
<?php foreach ($mine as $b): ?>
  <section class="card">
    <h2><?= e($b['name']) ?> <span class="tag"><?= e($statusLabel[$b['status']]) ?></span></h2>
    <?php if ($b['status'] === 'approved'): ?><p><a href="business.php?id=<?= (int)$b['id'] ?>"><?= e(t('View public page')) ?></a></p>
    <dl class="details" style="margin-block-end:var(--s5)">
      <?php foreach (['now' => t('This month'), 'last' => t('Last month')] as $k => $label): [$taps, $shown] = $stats[$b['id']][$k]; ?>
      <dt><?= e($label) ?></dt><dd><?= e(t('Taps on Call, WhatsApp or Directions: {n}', ['n' => $taps])) ?><br><?= e(t('Times Lehar showed your business: {n}', ['n' => $shown])) ?></dd>
      <?php endforeach; ?>
    </dl><?php endif; ?>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
      <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" required maxlength="30" value="<?= e($b['phone']) ?>"></label>
      <label><?= e(t('Address')) ?> <input name="address" maxlength="255" value="<?= e($b['address']) ?>"></label>
      <label><?= e(t('Opening hours')) ?> <input name="hours" maxlength="255" value="<?= e($b['hours']) ?>"></label>
      <label><?= e(t('Description')) ?> <textarea name="description" placeholder="<?= e(t('For a doctor, write the specialty: heart, skin, child…')) ?>" maxlength="2000" rows="3"><?= e($b['description']) ?></textarea></label>
      <button><?= e(t('Save')) ?></button>
    </form>
  </section>
<?php endforeach; ?>
<p class="muted"><a href="account_delete.php"><?= e(t('Delete my account')) ?></a></p>
<?php layout_footer();
