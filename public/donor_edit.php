<?php
// Become a blood donor, or change your own donor entry.
require __DIR__ . '/../src/app.php';
$user = require_login();
$mine = donor_get((int)$user['id']);
if (!$mine) require_phone($user);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['action'] ?? '') === 'delete') {
            donor_delete((int)$user['id']);
            flash(t('You are no longer listed as a donor.'));
        } else {
            donor_save((int)$user['id'], $_POST);
            flash(donor_get((int)$user['id'])['status'] === 'approved' ? t('Thank you! Your donor details are saved.') : t('Thank you! You will be listed after our team checks your details.'));
        }
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$f = $_POST ?: ($mine ?: []);
$title = $mine ? t('Your donor details') : t('Become a donor');
layout_header($title, 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($title) ?></h1></div></div>
<?php if ($mine): ?><p><?= $mine['hidden'] ? status_dot('off', t('Hidden by our team')) : ($mine['status'] === 'approved' ? status_dot('on', t('Approved')) : status_own($mine)) ?><?php if ($mine['status'] === 'rejected' && $mine['reject_reason']): ?> · <?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($mine['reject_reason'])) ?></span><?php endif; ?></p><?php endif; ?>
<form class="fm" method="post">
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
<?php layout_footer();
