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
            $id = listing_admin_create(hours_post($_POST));
            flash(t('Added: {name}', ['name' => $_POST['name']]));
            redirect(isset($_POST['another']) ? 'admin_listings.php' : 'admin_manage.php?edit=' . $id);
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return ($_POST['action'] ?? '') === 'one' ? e($_POST[$k] ?? '') : ''; };
layout_header(t('Add business'));
echo admin_tabs('admin_manage.php');
?>
<p class="crumb"><a href="admin_manage.php"><?= e(t('Back to listings')) ?></a></p>
<h1><?= e(t('Add business')) ?></h1>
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

<form class="card" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="one">
  <p class="muted"><?= e(t('Goes live straight away. Phone is optional. After saving you can add photos, an AI description and paid plans.')) ?></p>
  <div class="fields"><?= admin_listing_fields($v) ?></div>
  <p class="row-btns"><button><?= e(t('Save')) ?></button> <button class="secondary" name="another" value="1"><?= e(t('Save and add another')) ?></button></p>
</form>

<details class="card"<?= $result || ($_POST['action'] ?? '') === 'csv' ? ' open' : '' ?>><summary><?= e(t('Bulk import from a spreadsheet')) ?></summary>
<p><a href="listings_template.csv" download><?= e(t('Download the CSV template')) ?></a>. <?= e(t('Fill one business per row in Excel or Google Sheets, then save as "CSV UTF-8" (keeps Urdu text).')) ?></p>
<p class="muted"><?= e(t('Columns:')) ?> <code dir="ltr">name, category, area, phone, address, hours, description</code>. <?= e(t('Category can be the short name (pharmacy) or the label (Pharmacies). Rows whose phone, or name + area, is already listed are skipped, so re-uploading the same file is safe.')) ?> <?= e(t('Write opening hours like Mon-Sat 9am-9pm, or 24/7.')) ?></p>
<details><summary><?= e(t('Category names')) ?></summary><ul><?php foreach (categories_map() as $k => $label): ?><li><code><?= e($k) ?></code>: <?= e($label) ?></li><?php endforeach; ?></ul></details>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="csv">
  <label><?= e(t('CSV file')) ?> <input type="file" name="csv" accept=".csv,text/csv" required></label>
  <button><?= e(t('Import')) ?></button>
</form>
</details>
<?php layout_footer();
