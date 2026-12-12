<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        listing_owner_update((int)($_POST['id'] ?? 0), (int)$user['id'], $_POST);
        flash('Saved.');
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$mine = listings_owned_by((int)$user['id']);
layout_header('My businesses');
?>
<h1>My businesses</h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$mine): ?><p>You have no businesses yet. <a href="add.php">Add one</a> or find yours in the <a href="directory.php">directory</a> and claim it.</p><?php endif; ?>
<?php foreach ($mine as $b): ?>
  <section class="card">
    <h2><?= e($b['name']) ?> <span class="tag"><?= e($b['status']) ?></span></h2>
    <?php if ($b['status'] === 'approved'): ?><p><a href="business.php?id=<?= (int)$b['id'] ?>">View public page</a></p><?php endif; ?>
    <form class="stack" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
      <label>Phone <input type="tel" name="phone" required maxlength="30" value="<?= e($b['phone']) ?>"></label>
      <label>Address <input name="address" maxlength="255" value="<?= e($b['address']) ?>"></label>
      <label>Opening hours <input name="hours" maxlength="255" value="<?= e($b['hours']) ?>"></label>
      <label>Description <textarea name="description" maxlength="2000" rows="3"><?= e($b['description']) ?></textarea></label>
      <button>Save</button>
    </form>
  </section>
<?php endforeach; ?>
<?php layout_footer();
