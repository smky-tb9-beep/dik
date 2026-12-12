<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b) {
    http_response_code(404);
    exit('Business not found');
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        claim_create((int)$b['id'], (int)$user['id'], $_POST['note'] ?? '');
        flash('Your claim was sent. We will review it and contact you.');
        redirect('claim.php?id=' . (int)$b['id']);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$existing = claim_for_user((int)$b['id'], (int)$user['id']);
layout_header('Claim ' . $b['name']);
?>
<h1>Claim “<?= e($b['name']) ?>”</h1>
<?php if ((int)$b['owner_id'] === (int)$user['id']): ?>
  <p>You own this business. <a href="my.php">Manage it</a></p>
<?php elseif ($existing && $existing['status'] !== 'rejected'): ?>
  <p class="flash">Your claim is <strong><?= e($existing['status']) ?></strong>.
  <?= $existing['status'] === 'pending' ? 'It is being reviewed. We will contact you.' : '' ?></p>
<?php elseif ($b['owner_id'] !== null): ?>
  <p>This business already has an owner.</p>
<?php else: ?>
  <?php if ($existing): ?><p class="error">Your earlier claim was not accepted. You can send a new one with more detail.</p><?php endif; ?>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label>How can we verify it is yours? (e.g. since when you run it, a landmark nearby, your shop phone number)
      <textarea name="note" required minlength="20" maxlength="2000" rows="4"><?= e($_POST['note'] ?? '') ?></textarea>
    </label>
    <button>Send claim</button>
  </form>
<?php endif; ?>
<?php layout_footer();
