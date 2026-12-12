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
            listing_clean($_POST, ['name', 'category', 'area', 'phone']); // validate before keeping the photo
            listing_create($_POST, (int)$user['id'], store_proof_photo($_FILES['proof'] ?? []));
            flash('Thank you! Your business was sent for review. We will publish it after checking.');
            redirect('my.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return e($_POST[$k] ?? ''); };
layout_header('Add your business');
?>
<h1>Add your business</h1>
<?php if ($duplicate): ?>
  <p class="error" role="alert">This number is already listed: <strong><?= e($duplicate['name']) ?></strong>.
  <?php if ($duplicate['status'] === 'approved' && $duplicate['owner_id'] === null): ?><a href="claim.php?id=<?= (int)$duplicate['id'] ?>">Claim it instead</a><?php endif; ?></p>
<?php endif; ?>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <label>Business name <input name="name" required maxlength="200" value="<?= $v('name') ?>"></label>
  <label>Category
    <select name="category" required>
      <option value="">Choose…</option>
      <?php foreach (CATEGORIES as $k => $label): ?><option value="<?= e($k) ?>" <?= ($_POST['category'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Area / Mohalla <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
  <label>Phone <input type="tel" name="phone" required maxlength="30" value="<?= $v('phone') ?>" placeholder="03XX-XXXXXXX"></label>
  <label>Address <input name="address" maxlength="255" value="<?= $v('address') ?>"></label>
  <label>Opening hours <input name="hours" maxlength="255" value="<?= $v('hours') ?>" placeholder="Mon–Sat 9am–9pm"></label>
  <label>Short description <textarea name="description" maxlength="2000" rows="3"><?= $v('description') ?></textarea></label>
  <fieldset>
    <legend>Location (optional)</legend>
    <input name="lat" id="lat" placeholder="Latitude" value="<?= $v('lat') ?>" aria-label="Latitude">
    <input name="lng" id="lng" placeholder="Longitude" value="<?= $v('lng') ?>" aria-label="Longitude">
    <button type="button" class="secondary" id="locate">Use my location</button>
    <span id="locstatus" class="muted" role="status"></span>
  </fieldset>
  <label>Proof photo: shop front with signboard (only our team sees it)
    <input type="file" name="proof" accept="image/jpeg,image/png,image/webp" required>
  </label>
  <button>Send for review</button>
</form>
<script>
document.getElementById('locate').onclick = function () {
  var s = document.getElementById('locstatus');
  if (!navigator.geolocation) { s.textContent = 'Location is not available on this device.'; return; }
  s.textContent = 'Finding you…';
  navigator.geolocation.getCurrentPosition(function (p) {
    document.getElementById('lat').value = p.coords.latitude.toFixed(6);
    document.getElementById('lng').value = p.coords.longitude.toFixed(6);
    s.textContent = 'Location added.';
  }, function () { s.textContent = 'Could not get your location.'; });
};
</script>
<?php layout_footer();
