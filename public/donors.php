<?php
require __DIR__ . '/../src/app.php';
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    donor_delete((int)($_POST['user_id'] ?? 0));
    flash(t('Removed.'));
    redirect('donors.php');
}
$group = $_GET['group'] ?? '';
$area = $_GET['area'] ?? '';
$donors = donors_search($group, $area);
$mine = $user ? donor_get((int)$user['id']) : null;
layout_header(t('Blood donors'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Blood donors')) ?></h1><p><?= e(t('Volunteers in D.I. Khan who are ready to donate blood. Please call only for a real need.')) ?></p></div><a class="btn" href="donor_edit.php"><?= e($mine ? t('Your donor details') : t('Become a donor')) ?></a></header>
<form class="search" method="get" role="search">
  <select name="group" aria-label="<?= e(t('Blood group')) ?>">
    <option value=""><?= e(t('All blood groups')) ?></option>
    <?php foreach (BLOOD_GROUPS as $g): ?><option value="<?= e($g) ?>" <?= $group === $g ? 'selected' : '' ?> dir="ltr"><?= e($g) ?></option><?php endforeach; ?>
  </select>
  <input type="search" name="area" value="<?= e($area) ?>" placeholder="<?= e(t('Area (optional)')) ?>" aria-label="<?= e(t('Area')) ?>">
  <button><?= e(t('Find donors')) ?></button>
</form>
<p class="muted" role="status"><?= e(t('{n} donors available', ['n' => count($donors)])) ?></p>
<?php if (!$donors): ?><div class="empty"><?= icon('droplet') ?><p><?= e(t('No donors match yet. Be the first to register.')) ?></p></div><?php endif; ?>
<?php if (!$user && $donors): ?><p class="claim"><a href="login.php?next=donors.php"><?= e(t('Log in')) ?></a> <?= e(t('to see phone numbers.')) ?></p><?php endif; ?>
<ul class="cards two">
<?php foreach ($donors as $d): ?>
  <li class="card item"><strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong><div>
    <h2 dir="auto"><?= e($d['name']) ?></h2>
    <div class="muted"><bdi><?= e($d['area']) ?></bdi><?= $d['last_donated'] ? ' · ' . e(t('Last donated {date}', ['date' => fmt_date($d['last_donated'])])) : '' ?></div>
    <?php if ($user): ?>
      <div class="foot-row"><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $d['phone'])) ?>"><?= icon('phone') ?><span dir="ltr"><?= e($d['phone']) ?></span></a>
      <?php if ($user['is_admin']): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$d['user_id'] ?>"><button class="secondary sm"><?= e(t('Remove')) ?></button></form>
      <?php endif; ?></div>
    <?php endif; ?>
  </div></li>
<?php endforeach; ?>
</ul>
<?php layout_footer();
