<?php
require __DIR__ . '/../src/app.php';
require_admin();
$date = $_POST['date'] ?? $_GET['date'] ?? date('Y-m-d');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $prices = [];
        foreach ($_POST as $k => $v) {
            if (preg_match('/^(min|max)_(\d+)$/', $k, $m)) $prices[(int)$m[2]][$m[1]] = $v;
        }
        mandi_save_day($date, $prices);
        flash(t('Rates saved.'));
        redirect('admin_mandi.php?date=' . urlencode($date));
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
// prefill: that day's rates if any, otherwise the latest day's, so only changes need typing
$saved = [];
$rows = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? mandi_day($date) : [];
$source = $rows ?: (mandi_latest()['rows'] ?? []);
foreach ($source as $r) $saved[(int)$r['id']] = $r;
layout_header(t('Enter mandi rates'));
?>
<h1><?= e(t('Enter mandi rates')) ?></h1>
<p><a href="admin.php"><?= e(t('Back to review queue')) ?></a> · <a href="mandi.php"><?= e(t('View public page')) ?></a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (!$rows && $source): ?><p class="muted"><?= e(t('Filled in from the last saved day. Change what is different and save.')) ?></p><?php endif; ?>
<form method="post">
  <?= csrf_field() ?>
  <p><label><?= e(t('Date')) ?> <input type="date" name="date" required max="<?= date('Y-m-d') ?>" value="<?= e($date) ?>" style="max-width:12rem"></label></p>
  <div class="table-wrap"><table class="queue">
    <tr><th><?= e(t('Item')) ?></th><th><?= e(t('Unit')) ?></th><th><?= e(t('Lowest (Rs)')) ?></th><th><?= e(t('Highest (Rs)')) ?></th></tr>
    <?php foreach (mandi_items() as $i): $id = (int)$i['id']; ?>
    <tr>
      <td><?= e(mandi_name($i)) ?></td><td><?= e(mandi_unit($i)) ?></td>
      <td><input name="min_<?= $id ?>" inputmode="decimal" dir="ltr" aria-label="<?= e(t('Lowest price for {item}', ['item' => mandi_name($i)])) ?>" value="<?= e(isset($_POST["min_$id"]) ? $_POST["min_$id"] : (isset($saved[$id]['price_min']) ? rtrim(rtrim($saved[$id]['price_min'], '0'), '.') : '')) ?>"></td>
      <td><input name="max_<?= $id ?>" inputmode="decimal" dir="ltr" aria-label="<?= e(t('Highest price for {item}', ['item' => mandi_name($i)])) ?>" value="<?= e(isset($_POST["max_$id"]) ? $_POST["max_$id"] : (isset($saved[$id]['price_max']) ? rtrim(rtrim($saved[$id]['price_max'], '0'), '.') : '')) ?>"></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <p class="muted"><?= e(t('Leave both empty if the item was not traded that day.')) ?></p>
  <button><?= e(t('Save rates')) ?></button>
</form>
<?php layout_footer();
