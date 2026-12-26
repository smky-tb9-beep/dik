<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b) {
    http_response_code(404);
    exit(t('Business not found'));
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        claim_create((int)$b['id'], (int)$user['id'], $_POST['note'] ?? '');
        flash(t('Your claim was sent. We will review it and contact you.'));
        redirect('claim.php?id=' . (int)$b['id']);
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$existing = claim_for_user((int)$b['id'], (int)$user['id']);
layout_header(t('Claim {name}', ['name' => $b['name']]), 'narrow');
?>
<h1><?= e(t('Claim “{name}”', ['name' => $b['name']])) ?></h1>
<?php if ((int)$b['owner_id'] === (int)$user['id']): ?>
  <p><?= e(t('You own this business.')) ?> <a href="my.php"><?= e(t('Manage it')) ?></a></p>
<?php elseif ($existing && $existing['status'] !== 'rejected'): ?>
  <p class="flash"><?= e($existing['status'] === 'pending' ? t('Your claim is being reviewed. We will contact you.') : t('Your claim was approved.')) ?></p>
<?php elseif ($b['owner_id'] !== null): ?>
  <p><?= e(t('This business already has an owner.')) ?></p>
<?php else: ?>
  <?php if ($existing): ?><p class="error"><?= e(t('Your earlier claim was not accepted. You can send a new one with more detail.')) ?><?= $existing['reject_reason'] ? ' ' . e(t($existing['reject_reason'])) : '' ?></p><?php endif; ?>
  <?= form_error($error) ?>
  <form class="stack panel" method="post">
    <?= csrf_field() ?>
    <label><?= e(t('How can we verify it is yours? (e.g. since when you run it, a landmark nearby, your shop phone number)')) ?>
      <textarea name="note" required minlength="20" maxlength="2000" rows="4"><?= e($_POST['note'] ?? '') ?></textarea>
    </label>
    <button><?= e(t('Send claim')) ?></button>
  </form>
<?php endif; ?>
<?php layout_footer();
