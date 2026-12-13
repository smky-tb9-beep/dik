<?php
// Admin: every blood donor, with hide / restore for fake or abusive entries.
require __DIR__ . '/../src/app.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $hide = ($_POST['action'] ?? '') === 'hide';
    donor_set_hidden((int)($_POST['id'] ?? 0), $hide);
    flash($hide ? t('Hidden.') : t('Restored.'));
    redirect('admin_donors.php');
}
$rows = donors_admin();
layout_header(t('Donors'));
echo admin_tabs('admin_donors.php');
?>
<h1><?= e(t('Donors')) ?> <span class="muted">(<?= count($rows) ?>)</span></h1>
<p class="muted"><?= e(t('Donors add themselves. Hide an entry that looks fake or abusive; the donor cannot undo it.')) ?></p>
<?php if (!$rows): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Name')) ?></th><th><?= e(t('Blood group')) ?></th><th><?= e(t('Area')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Available')) ?></th><th><?= e(t('Last donated')) ?></th><th></th></tr>
  <?php foreach ($rows as $d): ?>
  <tr>
    <td dir="auto"><?= e($d['name']) ?><?php if ($d['hidden']): ?> <span class="tag"><?= e(t('Hidden')) ?></span><?php endif; ?></td>
    <td dir="ltr"><?= e($d['blood_group']) ?></td>
    <td dir="auto"><?= e($d['area']) ?></td>
    <td dir="ltr"><?= e($d['phone']) ?></td>
    <td><?= e($d['available'] ? t('Yes') : t('No')) ?></td>
    <td><?= $d['last_donated'] ? e(fmt_date($d['last_donated'])) : '<span class="muted">—</span>' ?></td>
    <td class="actions"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <button class="secondary sm" name="action" value="<?= $d['hidden'] ? 'restore' : 'hide' ?>"><?= e($d['hidden'] ? t('Restore') : t('Hide')) ?></button></form></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php layout_footer();
