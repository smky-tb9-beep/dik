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
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('Please choose a CSV file.');
            if ($f['size'] > 2 * 1024 * 1024) throw new InvalidArgumentException('CSV is too large (max 2 MB). Split it into smaller files.');
            $result = listings_import_csv($f['tmp_name']);
        } else {
            listing_admin_create($_POST);
            flash('Added: ' . $_POST['name']);
            redirect('admin_listings.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return ($_POST['action'] ?? '') === 'one' ? e($_POST[$k] ?? '') : ''; };
layout_header('Add listings');
?>
<h1>Add listings</h1>
<p><a href="admin.php">← Review queue</a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($result): ?>
  <p class="flash" role="status">Added <?= $result['added'] ?> listing<?= $result['added'] === 1 ? '' : 's' ?>.
  <?= $result['skipped'] ? count($result['skipped']) . ' row(s) skipped:' : '' ?></p>
  <?php if ($result['skipped']): ?>
  <div class="table-wrap"><table class="queue"><tr><th>Row</th><th>Reason</th></tr>
    <?php foreach ($result['skipped'] as $s): ?><tr><td><?= (int)$s['line'] ?></td><td><?= e($s['reason']) ?></td></tr><?php endforeach; ?>
  </table></div>
  <?php endif; ?>
<?php endif; ?>

<h2>Quick add</h2>
<p class="muted">Goes live straight away. Phone is optional.</p>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="one">
  <label>Business name <input name="name" required maxlength="200" value="<?= $v('name') ?>"></label>
  <label>Category
    <select name="category" required>
      <option value="">Choose…</option>
      <?php foreach (CATEGORIES as $k => $label): ?><option value="<?= e($k) ?>" <?= $v('category') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Area / Mohalla <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
  <label>Phone <input type="tel" name="phone" maxlength="30" value="<?= $v('phone') ?>"></label>
  <label>Address <input name="address" maxlength="255" value="<?= $v('address') ?>"></label>
  <label>Opening hours <input name="hours" maxlength="255" value="<?= $v('hours') ?>"></label>
  <label>Description <textarea name="description" maxlength="2000" rows="2"><?= $v('description') ?></textarea></label>
  <button>Add listing</button>
</form>

<h2>Bulk import from a spreadsheet</h2>
<p>Download the <a href="listings_template.csv" download>CSV template</a> and fill one business per row in Excel or Google Sheets, then save as
<strong>CSV UTF-8</strong> (keeps Urdu text). Columns: <code>name, category, area, phone, address, hours, description</code>.
Category can be the short name (<code>pharmacy</code>) or the label (<code>Pharmacies</code>). Rows whose phone, or name + area, is already listed are skipped, so re-uploading the same file is safe.</p>
<details><summary>Category names</summary><ul><?php foreach (CATEGORIES as $k => $label): ?><li><code><?= e($k) ?></code>: <?= e($label) ?></li><?php endforeach; ?></ul></details>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="csv">
  <label>CSV file <input type="file" name="csv" accept=".csv,text/csv" required></label>
  <button>Import</button>
</form>
<?php layout_footer();
