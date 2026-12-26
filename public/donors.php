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
            flash(donor_get((int)$user['id'])['status'] === 'approved' ? t('Thank you! Your donor details are saved.') : t('Thank you! You will be listed after our team checks your details.'));
        }
        redirect('donors.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$group = $_GET['group'] ?? '';
$area = $_GET['area'] ?? '';
$donors = donors_search($group, $area);
$mine = $user ? donor_get((int)$user['id']) : null;
$f = $_POST ?: ($mine ?: []);
layout_header(t('Blood donors'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Blood donors')) ?></h1><p><?= e(t('Volunteers in D.I. Khan who are ready to donate blood. Please call only for a real need.')) ?></p></div><a class="btn" href="#join"><?= e($mine ? t('Your donor details') : t('Become a donor')) ?></a></header>
<form class="search" method="get" role="search">
  <select name="group" aria-label="<?= e(t('Blood group')) ?>">
    <option value=""><?= e(t('All blood groups')) ?></option>
    <?php foreach (BLOOD_GROUPS as $g): ?><option value="<?= e($g) ?>" <?= $group === $g ? 'selected' : '' ?> dir="ltr"><?= e($g) ?></option><?php endforeach; ?>
  </select>
  <input type="search" name="area" value="<?= e($area) ?>" placeholder="<?= e(t('Area (optional)')) ?>" aria-label="<?= e(t('Area')) ?>">
  <button><?= e(t('Find donors')) ?></button>
</form>
<p class="muted" role="status"><?= e(t('{n} donors available', ['n' => count($donors)])) ?></p>
<?php if (!$donors): ?><div class="empty"><?= icon('droplet') ?><p><?= e(t('No donors match yet. Be the first to register.')) ?></p></div><?php endif; ?>
<?php if (!$user && $donors): ?><p class="claim"><a href="login.php?next=donors.php"><?= e(t('Log in')) ?></a> <?= e(t('to see phone numbers.')) ?></p><?php endif; ?>
<ul class="cards two">
<?php foreach ($donors as $d): ?>
  <li class="card item"><strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong><div>
    <h2 dir="auto"><?= e($d['name']) ?></h2>
    <div class="muted"><bdi><?= e($d['area']) ?></bdi><?= $d['last_donated'] ? ' · ' . e(t('Last donated {date}', ['date' => fmt_date($d['last_donated'])])) : '' ?></div>
    <?php if ($user): ?>
      <div class="foot-row"><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $d['phone'])) ?>"><?= icon('phone') ?><span dir="ltr"><?= e($d['phone']) ?></span></a>
      <?php if ($user['is_admin']): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove_any"><input type="hidden" name="user_id" value="<?= (int)$d['user_id'] ?>"><button class="secondary sm"><?= e(t('Remove')) ?></button></form>
      <?php endif; ?></div>
    <?php endif; ?>
  </div></li>
<?php endforeach; ?>
</ul>

<h2 id="join" class="section"><?= e($mine ? t('Your donor details') : t('Become a donor')) ?></h2>
<?php if (!$user): ?>
  <div class="empty"><?= icon('user') ?><p><?= e(t('Log in')) ?> <?= e(t('to register as a donor.')) ?></p><a class="btn" href="login.php?next=donors.php"><?= e(t('Log in')) ?></a></div>
<?php elseif (!$mine && (string)$user['phone'] === ''): ?>
  <?= phone_first() ?>
<?php else: ?>
  <?php if ($mine): ?><p><?= $mine['hidden'] ? status_dot('off', t('Hidden by our team')) : ($mine['status'] === 'approved' ? status_dot('on', t('Approved')) : status_own($mine)) ?><?php if ($mine['status'] === 'rejected' && $mine['reject_reason']): ?> · <?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($mine['reject_reason'])) ?></span><?php endif; ?></p><?php endif; ?>
  <form class="fm" method="post" action="donors.php#join">
    <?= form_error($error) ?>
    <?= csrf_field() ?>
    <?php ob_start(); ?>
    <label><?= e(t('Blood group')) ?>
      <select name="blood_group" required>
        <option value=""><?= e(t('Choose…')) ?></option>
        <?php foreach (BLOOD_GROUPS as $g): ?><option value="<?= e($g) ?>" <?= ($f['blood_group'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('Last donation (optional)')) ?> <input type="date" name="last_donated" max="<?= date('Y-m-d') ?>" value="<?= e($f['last_donated'] ?? '') ?>"></label>
    <label class="pick full"><input type="checkbox" name="available" value="1" <?= donor_form_available($_POST, $mine) ? 'checked' : '' ?>><span><?= e(t('I am available to donate now')) ?></span></label>
    <?php $blood = ob_get_clean(); ?>
    <?= form_part(t('Your blood'), t('Our team checks every donor'), $blood) ?>
    <?= form_part(t('How to reach you'), t('Your phone number is shown only to logged-in users.'),
        '<label>' . e(t('Phone')) . ' ' . phone_input($f['phone'] ?? $user['phone']) . '</label><label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required maxlength="100" value="' . e($f['area'] ?? $user['area']) . '"></label>') ?>
    <div class="save"><span><?= e(t('A new blood group or phone number is checked again.')) ?></span><button><?= e(t('Save')) ?></button></div>
  </form>
  <?php if ($mine): ?>
  <form method="post" style="margin-block-start:var(--s4)"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="secondary"><?= e(t('Remove me from the list')) ?></button></form>
  <?php endif; ?>
<?php endif; ?>
<?php layout_footer();
