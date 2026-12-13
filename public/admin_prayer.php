<?php
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (isset($_POST['reset'])) {
            prayer_settings_reset();
            flash(t('Reset to calculated times and dates.'));
        } else {
            prayer_settings_save($_POST);
            flash(t('Settings saved.'));
        }
        redirect('admin_prayer.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$all = prayer_all();
$today = date('Y-m-d');
$offset = hijri_offset();
layout_header(t('Prayer & calendar'));
echo admin_tabs('admin_prayer.php');
?>
<h1><?= e(t('Prayer & calendar')) ?></h1>
<p><a href="calendar.php"><?= e(t('View public page')) ?></a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post">
  <?= csrf_field() ?>
  <h2><?= e(t('Hijri date')) ?></h2>
  <p class="muted"><?= e(t('Change this when Ruet-e-Hilal announces a new month and the date here is a day off.')) ?></p>
  <p><label><?= e(t('Days to add')) ?>
    <select name="hijri_offset" style="max-width:8rem">
      <?php for ($i = -2; $i <= 2; $i++): ?><option value="<?= $i ?>"<?= $i === $offset ? ' selected' : '' ?> dir="ltr"><?= $i > 0 ? "+$i" : $i ?></option><?php endfor; ?>
    </select></label>
    <span class="muted"><?= e(t('Today will show as {date}', ['date' => hijri_format(hijri_from_date($today, $offset))])) ?></span></p>

  <h2><?= e(t('Prayer time adjustments')) ?></h2>
  <p class="muted"><?= e(t('Minutes to add to the calculated time (-30 to 30), to match a local mosque or imambargah.')) ?></p>
  <div class="table-wrap"><table class="queue">
    <tr><th><?= e(t('Fiqh')) ?></th><?php foreach (PRAYERS as $p): ?><th><?= e(t($p)) ?></th><?php endforeach; ?></tr>
    <?php foreach ($all as $f => $times): ?>
    <tr>
      <th scope="row"><?= e(fiqh_label($f)) ?></th>
      <?php foreach (PRAYERS as $p): $adj = prayer_adjustment($f, $p); $name = prayer_adj_field($f, $p); ?>
      <td>
        <input class="adj" type="number" name="<?= e($name) ?>" min="-30" max="30" step="1" dir="ltr"
          value="<?= e($_POST[$name] ?? (string)$adj) ?>" aria-label="<?= e(t('{prayer} adjustment for {fiqh}', ['prayer' => t($p), 'fiqh' => fiqh_label($f)])) ?>">
        <?php if ($times): ?><small class="muted adj-time" dir="ltr"><?= e(prayer_shift($times[$p], -$adj)) ?><?= $adj ? ' → ' . e($times[$p]) : '' ?></small><?php endif; ?>
      </td>
      <?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <p><button><?= e(t('Save')) ?></button> <button class="secondary" name="reset" value="1"><?= e(t('Reset to calculated')) ?></button></p>
</form>
<?php layout_footer();
