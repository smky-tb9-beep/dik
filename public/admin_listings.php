<?php
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (($_POST['action'] ?? '') === 'csv') {
            $f = $_FILES['csv'] ?? [];
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException(t('Please choose a CSV file.'));
            if ($f['size'] > 2 * 1024 * 1024) throw new InvalidArgumentException(t('CSV is too large (max 2 MB). Split it into smaller files.'));
            $result = listings_import_csv($f['tmp_name']);
        } else {
            listing_admin_create($_POST);
            flash(t('Added: {name}', ['name' => $_POST['name']]));
            redirect('admin_listings.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return ($_POST['action'] ?? '') === 'one' ? e($_POST[$k] ?? '') : ''; };
layout_header(t('Add listings'));
echo admin_tabs('admin_listings.php');
?>
<h1><?= e(t('Add listings')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($result): ?>
  <p class="flash" role="status"><?= e(t('Added {n} listing(s).', ['n' => $result['added']])) ?>
  <?= $result['skipped'] ? e(t('{n} row(s) skipped:', ['n' => count($result['skipped'])])) : '' ?></p>
  <?php if ($result['skipped']): ?>
  <div class="table-wrap"><table class="queue"><tr><th><?= e(t('Row')) ?></th><th><?= e(t('Reason')) ?></th></tr>
    <?php foreach ($result['skipped'] as $s): ?><tr><td><?= (int)$s['line'] ?></td><td><?= e($s['reason']) ?></td></tr><?php endforeach; ?>
  </table></div>
  <?php endif; ?>
<?php endif; ?>

<h2><?= e(t('Quick add')) ?></h2>
<p class="muted"><?= e(t('Goes live straight away. Phone is optional.')) ?></p>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="one">
  <label><?= e(t('Business name')) ?> <input name="name" required maxlength="200" value="<?= $v('name') ?>"></label>
  <label><?= e(t('Category')) ?>
    <select name="category" required>
      <option value=""><?= e(t('Choose…')) ?></option>
      <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>" <?= $v('category') === $k ? 'selected' : '' ?>><?= e(category_label($k)) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
  <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" maxlength="30" value="<?= $v('phone') ?>"></label>
  <label><?= e(t('Address')) ?> <input name="address" maxlength="255" value="<?= $v('address') ?>"></label>
  <label><?= e(t('Opening hours')) ?> <input name="hours" maxlength="255" value="<?= $v('hours') ?>"></label>
  <label><?= e(t('Description')) ?> <textarea name="description" placeholder="<?= e(t('For a doctor, write the specialty: heart, skin, child…')) ?>" maxlength="2000" rows="2"><?= $v('description') ?></textarea></label>
  <button><?= e(t('Add listing')) ?></button>
</form>

<h2><?= e(t('Bulk import from a spreadsheet')) ?></h2>
<p><a href="listings_template.csv" download><?= e(t('Download the CSV template')) ?></a>. <?= e(t('Fill one business per row in Excel or Google Sheets, then save as "CSV UTF-8" (keeps Urdu text).')) ?></p>
<p class="muted"><?= e(t('Columns:')) ?> <code dir="ltr">name, category, area, phone, address, hours, description</code>. <?= e(t('Category can be the short name (pharmacy) or the label (Pharmacies). Rows whose phone, or name + area, is already listed are skipped, so re-uploading the same file is safe.')) ?></p>
<details><summary><?= e(t('Category names')) ?></summary><ul><?php foreach (categories_map() as $k => $label): ?><li><code><?= e($k) ?></code>: <?= e($label) ?></li><?php endforeach; ?></ul></details>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="csv">
  <label><?= e(t('CSV file')) ?> <input type="file" name="csv" accept=".csv,text/csv" required></label>
  <button><?= e(t('Import')) ?></button>
</form>
<?php layout_footer();
