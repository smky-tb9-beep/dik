<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
$error = null;
$draft = []; // [listing id => description written by AI, not saved yet]
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $id = (int)($_POST['id'] ?? 0);
        if (($_POST['action'] ?? '') === 'describe') {
            $own = array_column(listings_owned_by((int)$user['id']), null, 'id')[$id] ?? null;
            if (!$own) throw new InvalidArgumentException(t('You can only edit your own business.'));
            if (!rate_ok('describe', 'user:' . $user['id'], $_SERVER['REMOTE_ADDR'] ?? '', 5, 20)) throw new InvalidArgumentException(t('Please wait a while and try again.'));
            $draft = [$id => ai_describe(array_intersect_key(hours_post($_POST), array_flip(['address', 'hours', 'description', 'facts'])) + $own)];
        } else {
        $post = hours_post($_POST);
        if (isset($_POST['facts'])) listing_facts_update($id, (int)$user['id'], (string)$_POST['facts']);
        listing_owner_update($id, (int)$user['id'], $post);
        flash(t('Saved.'));
        redirect('my.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$mine = listings_owned_by((int)$user['id']);
$stats = listing_stats(array_column($mine, 'id'));
$demand = $mine ? assistant_demand()['category'] : [];
$statusLabel = ['pending' => t('Waiting for review'), 'approved' => t('Published'), 'rejected' => t('Not accepted')];
layout_header(t('My businesses'), 'narrow');
?>
<div class="edit-bar"><h1><?= e(t('My businesses')) ?></h1>
  <?php if ($mine): ?><a class="btn secondary" href="add.php"><?= icon('plus') ?><?= e(t('Add business')) ?></a><?php endif; ?></div>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$mine): ?><p><?= e(t('You have no businesses yet.')) ?> <a href="add.php"><?= e(t('Add one')) ?></a> · <a href="directory.php"><?= e(t('Find yours in the directory and claim it')) ?></a></p><?php endif; ?>
<?php foreach ($mine as $b):
  $sent = (int)($_POST['id'] ?? 0) === (int)$b['id'] ? $_POST : []; // after an error or an AI draft: keep what was typed
  $b = (isset($draft[$b['id']]) ? ['description' => $draft[$b['id']]] : []) + array_intersect_key($sent, array_flip(['phone', 'address', 'description', 'facts'])) + $b; ?>
  <section class="card">
    <div class="edit-bar biz-bar">
      <span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span>
      <div><h2 dir="auto"><?= e($b['name']) ?></h2>
        <span class="muted"><?= e(category_label($b['category'])) ?></span> <span class="tag<?= $b['status'] === 'approved' ? ' on' : '' ?>"><?= e($statusLabel[$b['status']]) ?></span></div>
      <?php if ($b['status'] === 'approved'): ?><a class="btn secondary sm" href="business.php?id=<?= (int)$b['id'] ?>"><?= e(t('View public page')) ?></a><?php endif; ?>
    </div>
    <?php if ($b['status'] === 'approved'): $st = $stats[$b['id']]; ?>
    <ul class="quality stats">
      <li><?= e(t('Button taps this month')) ?><b><?= $st['now'][0] ?></b><small><?= e(t('Call, WhatsApp, Directions')) ?> · <?= e(t('Last month: {n}', ['n' => $st['last'][0]])) ?></small></li>
      <li><?= e(t('Shown by Lehar this month')) ?><b><?= $st['now'][1] ?></b><small><?= e(t('Last month: {n}', ['n' => $st['last'][1]])) ?></small></li>
      <li><?= e(t('Questions about {category}', ['category' => category_label($b['category'])])) ?><b><?= (int)($demand[$b['category']] ?? 0) ?></b><small><?= e(t('Asked to Lehar in the last 30 days')) ?></small></li>
    </ul>
    <?php endif; ?>
    <details<?= count($mine) === 1 || $sent ? ' open' : '' ?>><summary><?= e(t('Business details')) ?></summary>
    <form class="fields" method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
      <label><?= e(t('Phone')) ?> <?= phone_input($b['phone']) ?></label>
      <label><?= e(t('Address')) ?> <input name="address" maxlength="255" value="<?= e($b['address']) ?>"></label>
      <?= hours_fields($b['hours'], $sent) ?>
      <label class="full"><?= e(t('Description')) ?> <textarea name="description" placeholder="<?= e(t('For a doctor, write the specialty: heart, skin, child…')) ?>" maxlength="2000" rows="6" dir="auto"><?= e($b['description']) ?></textarea></label>
      <?php if (isset($draft[$b['id']])): ?><p class="flash full" role="status"><?= e(t('Lehar wrote this. Check that every word is true, change what you like, then save.')) ?></p><?php endif; ?>
      <?php if (AI_TOKEN !== ''): ?><div class="full"><button class="secondary sm" name="action" value="describe" formnovalidate><?= icon('sparkles') ?><?= e(t('Write the description with AI')) ?></button></div><?php endif; ?>
      <?php if (paid_active($b['lehar_until'])): ?>
      <label class="full"><?= e(t('Details for Lehar')) ?> <textarea name="facts" dir="auto" maxlength="3000" rows="6" placeholder="<?= e(t('Prices, menu, fees, delivery, timings… one per line')) ?>"><?= e($b['facts']) ?></textarea></label>
      <p class="muted full"><?= e(t('Lehar answers customers from these details until {date}. Everyone can see them, so write only what is public and correct.', ['date' => fmt_date($b['lehar_until'])])) ?></p>
      <?php endif; ?>
      <div class="full"><button><?= e(t('Save changes')) ?></button></div>
    </form>
    </details>
  </section>
<?php endforeach; ?>
<p class="muted"><a href="account_delete.php"><?= e(t('Delete my account')) ?></a></p>
<?php layout_footer();
