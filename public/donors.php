<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'remove_any') {
            require_admin();
            donor_delete((int)($_POST['user_id'] ?? 0));
            flash(t('Removed.'));
        } elseif ($action === 'delete') {
            donor_delete((int)$user['id']);
            flash(t('You are no longer listed as a donor.'));
        } else {
            donor_save((int)$user['id'], $_POST);
            flash(t('Thank you! Your donor details are saved.'));
        }
        redirect('donors.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$group = $_GET['group'] ?? '';
$area = $_GET['area'] ?? '';
$donors = donors_search($group, $area);
$mine = $user ? donor_get((int)$user['id']) : null;
$f = $_POST ?: ($mine ?: []);
layout_header(t('Blood donors'));
?>
<div class="page-head"><h1><?= e(t('Blood donors')) ?></h1><p><?= e(t('Volunteers in D.I. Khan who are ready to donate blood. Please call only for a real need.')) ?></p></div>
<form class="search" method="get" role="search">
  <select name="group" aria-label="<?= e(t('Blood group')) ?>">
    <option value=""><?= e(t('All blood groups')) ?></option>
    <?php foreach (BLOOD_GROUPS as $g): ?><option value="<?= e($g) ?>" <?= $group === $g ? 'selected' : '' ?> dir="ltr"><?= e($g) ?></option><?php endforeach; ?>
  </select>
  <input type="search" name="area" value="<?= e($area) ?>" placeholder="<?= e(t('Area (optional)')) ?>" aria-label="<?= e(t('Area')) ?>">
  <button><?= e(t('Find donors')) ?></button>
</form>
<p class="muted" role="status"><?= e(t('{n} donors available', ['n' => count($donors)])) ?></p>
<?php if (!$donors): ?><div class="empty"><?= icon('droplet') ?><p><?= e(t('No donors match yet. Be the first to register.')) ?></p><a class="btn secondary" href="#join"><?= icon('plus') ?><?= e(t('Become a donor')) ?></a></div><?php endif; ?>
<?php if (!$user && $donors): ?><p class="claim"><a href="login.php?next=donors.php"><?= e(t('Log in')) ?></a> <?= e(t('to see phone numbers.')) ?></p><?php endif; ?>
<ul class="cards">
<?php foreach ($donors as $d): ?>
  <li class="card">
    <strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong>
    <?= e($d['name']) ?> · <?= e($d['area']) ?>
    <div class="muted">
      <?= $d['last_donated'] ? e(t('Last donated {date}', ['date' => fmt_date($d['last_donated'])])) : '' ?>
    </div>
    <?php if ($user): ?>
      <div><a dir="ltr" href="tel:<?= e(preg_replace('/[^\d+]/', '', $d['phone'])) ?>"><?= e($d['phone']) ?></a></div>
      <?php if ($user['is_admin']): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove_any"><input type="hidden" name="user_id" value="<?= (int)$d['user_id'] ?>"><button class="secondary"><?= e(t('Remove')) ?></button></form>
      <?php endif; ?>
    <?php endif; ?>
  </li>
<?php endforeach; ?>
</ul>

<h2 id="join" class="section"><?= e($mine ? t('Your donor details') : t('Become a donor')) ?></h2>
<?php if (!$user): ?>
  <p><a href="login.php?next=donors.php"><?= e(t('Log in')) ?></a> <?= e(t('to register as a donor.')) ?></p>
<?php else: ?>
  <?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form class="stack" method="post">
    <?= csrf_field() ?>
    <label><?= e(t('Blood group')) ?>
      <select name="blood_group" required>
        <option value=""><?= e(t('Choose…')) ?></option>
        <?php foreach (BLOOD_GROUPS as $g): ?><option value="<?= e($g) ?>" <?= ($f['blood_group'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= e($f['area'] ?? $user['area']) ?>"></label>
    <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" required maxlength="30" value="<?= e($f['phone'] ?? '') ?>"></label>
    <label><?= e(t('Last donation (optional)')) ?> <input type="date" name="last_donated" max="<?= date('Y-m-d') ?>" value="<?= e($f['last_donated'] ?? '') ?>"></label>
    <label class="check"><input type="checkbox" name="available" value="1" <?= donor_form_available($_POST, $mine) ? 'checked' : '' ?>> <?= e(t('I am available to donate now')) ?></label>
    <p class="muted"><?= e(t('Your phone number is shown only to logged-in users.')) ?></p>
    <button><?= e(t('Save')) ?></button>
  </form>
  <?php if ($mine): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="secondary"><?= e(t('Remove me from the list')) ?></button></form>
  <?php endif; ?>
<?php endif; ?>
<?php layout_footer();
