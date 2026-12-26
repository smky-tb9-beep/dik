<?php
// Admin: every blood donor (hide / restore), requests for blood (?edit= one), and accounts that were stopped.
require __DIR__ . '/../src/app.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'hide': donor_set_hidden($id, true); flash(t('Hidden.')); break;
            case 'restore': donor_set_hidden($id, false); flash(t('Restored.')); break;
            case 'allow': user_stop($id, false); flash(t('This account is allowed again.')); break;
            case 'down': post_remove('blood_requests', $id, ['id' => 0, 'is_admin' => 1]); flash(t('Taken down.')); break;
            case 'save': blood_update($id, $_POST); flash(t('Saved.')); break;
        }
        redirect('admin_donors.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
        $_GET['edit'] = $id;
    }
}
if (isset($_GET['edit'])) {
    $r = blood_get((int)$_GET['edit']);
    layout_header(t('Edit blood request'));
    echo admin_tabs('admin_donors.php'), '<h1>', e(t('Edit blood request')), '</h1><p><a href="admin_donors.php">', e(t('Back to donors')), '</a></p>';
    if (!$r) echo '<p class="error" role="alert">' . e(t('Not found.')) . '</p>';
    else echo '<form class="fm" method="post">' . form_error($error ?? null) . csrf_field() . '<input type="hidden" name="action" value="save"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
        . blood_form_parts($_POST ?: $r) . '<div class="save"><button>' . e(t('Save')) . '</button></div></form>';
    layout_footer();
    exit;
}
$asks = blood_admin();
$stopped = users_stopped();
$rows = donors_admin();
layout_header(t('Donors'));
echo admin_tabs('admin_donors.php');
?>
<h1><?= e(t('Donors')) ?> <span class="muted">(<?= count($rows) ?>)</span></h1>
<p class="muted"><?= e(t('New donors wait in the review queue. Hide an entry that looks fake or abusive; the donor cannot undo it.')) ?></p>
<?php if (!$rows): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Name')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Last donated')) ?></th><th></th></tr>
  <?php foreach ($rows as $d): ?>
  <tr>
    <td><div class="who"><strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong><div><b dir="auto"><?= e($d['name']) ?></b><small dir="auto"><?= e($d['area']) ?></small></div></div></td>
    <td class="num"><span dir="ltr"><?= e($d['phone']) ?></span></td>
    <td><?= !$d['hidden'] && $d['status'] === 'pending' ? '<a href="admin.php?type=donor">' . donor_dot($d) . '</a>' : donor_dot($d) ?></td>
    <td class="wide-only"><?= $d['last_donated'] ? e(fmt_date($d['last_donated'])) : '<span class="muted">—</span>' ?></td>
    <td class="actions"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <button class="secondary sm" name="action" value="<?= $d['hidden'] ? 'restore' : 'hide' ?>"><?= e($d['hidden'] ? t('Restore') : t('Hide')) ?></button></form></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<h2><?= e(t('Blood requests')) ?> <span class="muted">(<?= count($asks) ?>)</span></h2>
<?php if (!$asks): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Request')) ?></th><th><?= e(t('Posted by')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Needed by')) ?></th><th></th></tr>
  <?php foreach ($asks as $r): ?>
  <tr>
    <td><div class="who"><strong dir="ltr" class="blood"><?= e($r['blood_group']) ?></strong><div><b><?= e(blood_title($r)) ?></b><small dir="auto"><?= e($r['area']) ?></small></div></div></td>
    <td dir="auto"><?= e($r['user_name']) ?></td>
    <td><?= in_array($r['status'], ['pending', 'approved'], true) && blood_ended($r) ? status_dot('off', t('Expired')) : status_own($r) ?></td>
    <td><?= e(blood_when($r)) ?></td>
    <td class="actions"><?php if (!blood_closed($r)): ?><a class="btn secondary sm" href="admin_donors.php?edit=<?= (int)$r['id'] ?>"><?= e(t('Edit')) ?></a><?php endif; ?>
      <?php if (blood_live($r)): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="secondary sm" name="action" value="down"><?= e(t('Take down')) ?></button></form><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php if ($stopped): ?>
<h2><?= e(t('Stopped accounts')) ?></h2>
<p class="muted"><?= e(t('They cannot open donor numbers or ask for blood.')) ?></p>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Name')) ?></th><th><?= e(t('Phone')) ?></th><th></th></tr>
  <?php foreach ($stopped as $u): ?><tr><td><b dir="auto"><?= e($u['name']) ?></b><br><small dir="ltr"><?= e($u['email']) ?></small></td><td class="num"><span dir="ltr"><?= e($u['phone']) ?></span></td>
    <td class="actions"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="secondary sm" name="action" value="allow"><?= e(t('Allow again')) ?></button></form></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php layout_footer();
