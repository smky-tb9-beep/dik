<?php
// The owner's edit page. Live: contact details and description, saved at once. Waiting or not accepted: everything, back to review.
require __DIR__ . '/../src/app.php';
$user = require_login();
$id = (int)($_GET['id'] ?? 0);
$b = array_column(listings_owned_by((int)$user['id']), null, 'id')[$id] ?? null;
if (!$b) {
    http_response_code(404);
    exit(t('Business not found'));
}
$live = $b['status'] === 'approved';
if (!$live) require_phone($user);
$error = null;
$draft = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $post = hours_post($_POST);
        if ($live && ($_POST['action'] ?? '') === 'describe') {
            if (!rate_ok('describe', 'user:' . $user['id'], $_SERVER['REMOTE_ADDR'] ?? '', 5, 20)) throw new InvalidArgumentException(t('Please wait a while and try again.'));
            $_POST['description'] = ai_describe(array_intersect_key($post, array_flip(['address', 'hours', 'description', 'facts'])) + $b);
            $draft = true;
        } else {
            if ($live) {
                listing_owner_update($id, (int)$user['id'], $post);
                if (isset($_POST['facts'])) listing_facts_update($id, (int)$user['id'], $_POST['facts']);
                flash(t('Saved.'));
            } else {
                listing_resend($id, (int)$user['id'], $post, $_FILES['proof'] ?? []);
                flash(t('Thank you! Your business was sent for review. We will publish it after checking.'));
            }
            redirect('my.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$details = details_for([$id])[$id] ?? [];
$v = function (string $k) use ($b): string { return e($_POST[$k] ?? (string)$b[$k]); };
layout_header($b['name'], 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<div class="ph"><div><h1 dir="auto"><?= e($b['name']) ?></h1><p><?= status_own($b) ?></p></div></div>
<?php if ($b['status'] === 'rejected' && $b['reject_reason']): ?><p class="claim"><?= e(t('Reason:')) ?> <span dir="auto"><?= e(t($b['reject_reason'])) ?></span></p><?php endif; ?>
<?php if ($draft): ?><p class="flash" role="status"><?= e(t('Lehar wrote this. Check that every word is true, change what you like, then save.')) ?></p><?php endif; ?>
<form class="fm" method="post" enctype="multipart/form-data">
  <?= form_error($error) ?>
  <?= csrf_field() ?><?= details_version_field($id) ?>
  <?php if (!$live): ?>
  <?= business_form_parts($v, $b['hours'], $_POST, $b['proof_photo'] !== null, $details) ?>
  <?php else: ?>
  <?php if ($boxes = details_form($b['category'], $details, $_POST)): ?><?= form_part(t('Good to know'), t('Optional. Visitors see these first, and Lehar answers from them. Leave out what you are not sure about.'), '<input type="hidden" name="details" value="1">' . $boxes) ?><?php endif; ?>
  <?= form_part(t('Contact and place'), t('Customers call this number and follow these directions.'),
      '<label>' . e(t('Phone')) . ' ' . phone_input($_POST['phone'] ?? $b['phone']) . '</label><label>' . e(t('Address')) . ' <input name="address" dir="auto" maxlength="255" value="' . $v('address') . '"></label>') ?>
  <?= form_part(t('Opening hours'), t('Days you leave out are shown as closed.'), hours_fields($b['hours'], $_POST)) ?>
  <?= form_part(t('Description'), t('To change the name or category, please ask our team.'),
      '<label class="full">' . e(t('Description')) . ' <textarea name="description" placeholder="' . e(t('For a doctor, write the specialty: heart, skin, child…')) . '" maxlength="2000" rows="6" dir="auto">' . $v('description') . '</textarea></label>'
      . (AI_TOKEN !== '' ? '<div class="full"><button class="secondary sm" name="action" value="describe" formnovalidate>' . icon('sparkles') . e(t('Write the description with AI')) . '</button></div>' : '')) ?>
  <?php if (paid_active($b['lehar_until'])): ?>
  <?= form_part(t('Details for Lehar'), t('Lehar answers customers from these details until {date}. Everyone can see them, so write only what is public and correct.', ['date' => fmt_date($b['lehar_until'])]),
      '<label class="full">' . e(t('Details for Lehar')) . ' <textarea name="facts" dir="auto" maxlength="3000" rows="6" placeholder="' . e(t('Prices, menu, fees, delivery, timings… one per line')) . '">' . $v('facts') . '</textarea></label>') ?>
  <?php endif; ?>
  <?php endif; ?>
  <div class="save"><button><?= e($live ? t('Save changes') : t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
