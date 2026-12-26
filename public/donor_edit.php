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
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'delete') {
            donor_delete((int)$user['id']);
            flash(t('You are no longer listed as a donor.'));
        } elseif ($mine && in_array($act, ['yes', 'no'], true)) {
            donor_confirm((int)$user['id'], $act === 'yes');
            flash($act === 'yes' ? t('Thank you! You are on the list.') : t('You are off the list until you say yes again.'));
        } elseif ($mine && $act === 'gave') {
            donor_gave((int)$user['id']);
            flash(t('Thank you! We hide your name for 12 weeks, then show it again.'));
        } elseif ($mine && $act === 'report') {
            try { caller_report((int)$user['id'], $_POST); flash(t('Thank you. Our team will look at it.')); }
            catch (InvalidArgumentException $e) { flash($e->getMessage()); }
        } else {
            donor_save((int)$user['id'], $_POST + ['healthy' => '', 'agree' => '']); // a missing tick is an error here, not an old app
            flash(donor_get((int)$user['id'])['status'] === 'approved' ? t('Thank you! Your donor details are saved.') : t('Thank you! You will be listed after our team checks your details.'));
        }
        redirect('my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$f = $_POST ?: ($mine ?: []);
$ticks = !$mine || $mine['agreed_at'] === null;
$title = $mine ? t('Your donor details') : t('Become a donor');
layout_header($title, 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1><?= e($title) ?></h1></div></div>
<?php if ($mine): ?><p><?= $mine['hidden'] ? status_dot('off', t('Hidden by our team')) : ($mine['status'] === 'approved' ? donor_dot($mine) : status_own($mine)) ?><?php if ($mine['status'] === 'rejected' && $mine['reject_reason']): ?> · <?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($mine['reject_reason'])) ?></span><?php endif; ?></p><?php endif; ?>
<form class="fm" method="post">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?php ob_start(); ?>
  <label><?= e(t('Blood group')) ?>
    <select name="blood_group" required>
      <?= options(blood_options(), (string)($f['blood_group'] ?? ''), t('Choose…')) ?>
    </select>
  </label>
  <label><?= e(t('Last donation (optional)')) ?> <input type="date" name="last_donated" max="<?= date('Y-m-d') ?>" value="<?= e($f['last_donated'] ?? '') ?>"></label>
  <label class="pick full"><input type="checkbox" name="available" value="1" <?= donor_form_available($_POST, $mine) ? 'checked' : '' ?>><span><?= e(t('I am available to donate now')) ?></span></label>
  <?php $blood = ob_get_clean(); ?>
  <?= form_part(t('Your blood'), t('Our team checks every donor'), $blood) ?>
  <?php if ($ticks): ?><?= form_part(t('Can you give blood?'), t('We ask only this one question. The hospital checks your health.'),
      '<label class="pick full"><input type="checkbox" name="healthy" value="1" required' . (!empty($_POST['healthy']) ? ' checked' : '') . '><span>' . e(t('I am 18 to 60 years old, weigh 50 kg or more, and am in good health')) . '</span></label>') ?><?php endif; ?>
  <?= form_part(t('How to reach you'), t('Only logged-in people can open your number, one donor at a time.'),
      '<label>' . e(t('Phone')) . ' ' . phone_input($f['phone'] ?? $user['phone']) . '</label><label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required maxlength="100" value="' . e($f['area'] ?? $user['area']) . '"></label>'
      . '<label><span>' . e(t('WhatsApp')) . ' <small class="opt">' . e(t('optional')) . '</small></span> <input type="tel" name="whatsapp" dir="ltr" maxlength="20" placeholder="0300-1234567" value="' . e($f['whatsapp'] ?? '') . '"></label>'
      . '<label>' . e(t('Best time to call')) . ' <select name="best_time">' . options(donor_times(), (string)($f['best_time'] ?? 'any')) . '</select></label>'
      . ($ticks ? '<label class="pick full"><input type="checkbox" name="agree" value="1" required' . (!empty($_POST['agree']) ? ' checked' : '') . '><span>' . e(t('I agree that my name, blood group and area are shown to everyone')) . '</span></label>' : '')) ?>
  <div class="save"><span><?= e(t('A new blood group, phone or WhatsApp number is checked again.')) ?></span><button><?= e(t('Save')) ?></button></div>
</form>
<?php if ($mine): ?>
<form method="post" style="margin-block-start:var(--s4)"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="secondary"><?= e(t('Remove me from the list')) ?></button></form>
<?php endif; ?>
<?php layout_footer();
