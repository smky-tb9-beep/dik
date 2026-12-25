<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
$error = null;
$duplicate = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $norm = normalize_phone($_POST['phone'] ?? '');
        $duplicate = $norm ? listing_find_by_phone($norm) : null;
        if (!$duplicate) {
            listing_submit($_POST, $_FILES['proof'] ?? [], (int)$user['id']);
            flash(t('Thank you! Your business was sent for review. We will publish it after checking.'));
            redirect('my.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return e($_POST[$k] ?? ''); };
layout_header(t('Add your business'), 'narrow');
?>
<div class="page-head">
  <h1><?= e(t('Add your business')) ?></h1>
  <p><?= e(t('Our team checks every new business before it is published.')) ?></p>
</div>
<div class="panel">
<?php if ($duplicate): ?><p class="error" role="alert"><?= duplicate_phone_message($duplicate) ?></p><?php endif; ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
  <label><?= e(t('Business name')) ?> <input name="name" required maxlength="200" value="<?= $v('name') ?>"></label>
  <label><?= e(t('Category')) ?>
    <select name="category" required>
      <option value=""><?= e(t('Choose…')) ?></option>
      <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>" <?= ($_POST['category'] ?? '') === $k ? 'selected' : '' ?>><?= e(category_label($k)) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
  <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" required maxlength="30" value="<?= $v('phone') ?>" placeholder="03XX-XXXXXXX"></label>
  <label><?= e(t('Address')) ?> <input name="address" maxlength="255" value="<?= $v('address') ?>"></label>
  <label><?= e(t('Opening hours')) ?> <input name="hours" maxlength="255" value="<?= $v('hours') ?>" placeholder="<?= e(t('Mon–Sat 9am–9pm')) ?>"></label>
  <label><?= e(t('Short description')) ?> <textarea name="description" placeholder="<?= e(t('For a doctor, write the specialty: heart, skin, child…')) ?>" maxlength="2000" rows="3"><?= $v('description') ?></textarea></label>
  <fieldset>
    <legend><?= e(t('Location (optional)')) ?></legend>
    <input name="lat" id="lat" dir="ltr" placeholder="<?= e(t('Latitude')) ?>" value="<?= $v('lat') ?>" aria-label="<?= e(t('Latitude')) ?>">
    <input name="lng" id="lng" dir="ltr" placeholder="<?= e(t('Longitude')) ?>" value="<?= $v('lng') ?>" aria-label="<?= e(t('Longitude')) ?>">
    <button type="button" class="secondary" id="locate"><?= e(t('Use my location')) ?></button>
    <span id="locstatus" class="muted" role="status"></span>
  </fieldset>
  <label><?= e(t('Proof photo: shop front with signboard (only our team sees it)')) ?>
    <input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
  </label>
  <button><?= e(t('Send for review')) ?></button>
</form>
</div>
<script>
var msg = <?= json_encode([
    'none' => t('Location is not available on this device.'),
    'finding' => t('Finding you…'),
    'added' => t('Location added.'),
    'failed' => t('Could not get your location.'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
document.getElementById('locate').onclick = function () {
  var s = document.getElementById('locstatus');
  if (!navigator.geolocation) { s.textContent = msg.none; return; }
  s.textContent = msg.finding;
  navigator.geolocation.getCurrentPosition(function (p) {
    document.getElementById('lat').value = p.coords.latitude.toFixed(6);
    document.getElementById('lng').value = p.coords.longitude.toFixed(6);
    s.textContent = msg.added;
  }, function () { s.textContent = msg.failed; });
};
</script>
<?php layout_footer();
