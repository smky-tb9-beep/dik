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
<p class="muted"><?= e(t('New donors wait in the review queue. Hide an entry that looks fake or abusive; the donor cannot undo it.')) ?></p>
<?php if (!$rows): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Name')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Available')) ?></th><th><?= e(t('Last donated')) ?></th><th></th></tr>
  <?php foreach ($rows as $d): ?>
  <tr>
    <td><div class="who"><strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong><div><b dir="auto"><?= e($d['name']) ?></b><small dir="auto"><?= e($d['area']) ?></small></div></div></td>
    <td class="num"><span dir="ltr"><?= e($d['phone']) ?></span></td>
    <td><?= $d['hidden'] ? status_dot('off', t('Hidden')) : ($d['status'] === 'pending' ? '<a href="admin.php?type=donor">' . status_dot('wait', t('Waiting for review')) . '</a>' : ($d['status'] === 'approved' ? status_dot('on', t('Approved')) : status_dot('no', t('Not accepted')))) ?></td>
    <td class="wide-only"><?= e($d['available'] ? t('Yes') : t('No')) ?></td>
    <td class="wide-only"><?= $d['last_donated'] ? e(fmt_date($d['last_donated'])) : '<span class="muted">—</span>' ?></td>
    <td class="actions"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <button class="secondary sm" name="action" value="<?= $d['hidden'] ? 'restore' : 'hide' ?>"><?= e($d['hidden'] ? t('Restore') : t('Hide')) ?></button></form></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php layout_footer();
