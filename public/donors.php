<?php
// Blood donors for a patient's group, and the most urgent requests. Numbers are opened one at a time.
require __DIR__ . '/../src/app.php';
$user = current_user();
$group = in_array($_GET['group'] ?? '', BLOOD_GROUPS, true) ? $_GET['group'] : '';
$area = trim((string)($_GET['area'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$url = function (int $p) use ($group, $area): string { return 'donors.php?' . http_build_query(array_filter(['group' => $group, 'area' => $area, 'page' => $p > 1 ? $p : null])); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'open': donor_open($id, $user); break;
            case 'report': donor_report($id, (int)$user['id'], $_POST); flash(t('Thank you. Our team will look at it.')); break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
        redirect($url($page));
    }
    redirect($url($page) . "#d$id");
}
$donors = donors_search($group, $area, $page);
$total = donors_count($group);
$pages = (int)ceil($total / 20);
$mine = $user ? donor_get((int)$user['id']) : null;
$opened = $user && !$user['is_admin'] ? donor_opened((int)$user['id']) : [];
$asks = blood_active();
$g = "\u{2066}$group\u{2069}"; // keeps "A+" in order inside Urdu
layout_header(t('Blood donors'), 'mid');
?>
<header class="ph donors"><div><h1><?= e(t('Blood donors')) ?></h1><p><?= e(t('Volunteers in D.I. Khan. Please call only for a real need.')) ?></p></div>
  <div class="phb"><a class="btn" href="post_blood.php"><?= icon('droplet') ?><?= e(t('Ask for blood')) ?></a><a class="btn secondary" href="donor_edit.php"><?= e($mine ? t('Your donor details') : t('Become a donor')) ?></a></div></header>
<?php if ($asks): ?>
<h2 class="lab"><?= e(t('Blood needed now')) ?> <a href="blood.php"><?= e(t('See all ({n})', ['n' => count($asks)])) ?></a></h2>
<?= blood_rows(array_slice($asks, 0, 2)) ?>
<?php endif; ?>
<h2 class="lab"><?= e(t('Find a donor')) ?></h2>
<form class="jf don" method="get" role="search">
  <select name="group" aria-label="<?= e(t('Blood group the patient needs')) ?>"><?= options(blood_options(), $group, t('Blood group the patient needs')) ?></select>
  <input type="search" name="area" maxlength="100" dir="auto" value="<?= e($area) ?>" placeholder="<?= e(t('Area (optional)')) ?>" aria-label="<?= e(t('Area')) ?>">
  <button><?= e(t('Find donors')) ?></button>
</form>
<?php if (!$donors): ?><div class="empty"><?= icon('droplet') ?><p><?= e($group ? t('No donors for {group} are available right now.', ['group' => $g]) : t('No donors are available right now.')) ?></p><p><?= e(t('Ask the hospital blood bank too.')) ?></p></div>
<?php else: ?><p class="muted" role="status"><?= e(($group ? t($total === 1 ? '{n} donor can usually give to {group}.' : '{n} donors can usually give to {group}.', ['n' => $total, 'group' => $g]) : t('{n} donors available', ['n' => $total]) . '.') . ' ' . t('The hospital always tests and decides.')) ?></p><?php endif; ?>
<ul class="cards two">
<?php foreach ($donors as $d): $id = (int)$d['id']; $show = $user && ($user['is_admin'] || (int)$d['user_id'] === (int)$user['id'] || in_array($id, $opened, true)); ?>
  <li class="card item" id="d<?= $id ?>"><strong dir="ltr" class="blood"><?= e($d['blood_group']) ?></strong><div>
    <h2 dir="auto"><?= e($d['name']) ?></h2>
    <div class="muted"><bdi><?= e($d['area']) ?></bdi> · <?= e($d['last_donated'] ? t('Last gave in {month}', ['month' => fmt_month($d['last_donated'])]) : t('Has not given before')) ?></div>
    <?php if ($group): ?><p class="fit"><?= $d['blood_group'] === $group ? '<span class="proof ok">' . icon('check') . e(t('Same group')) . '</span>' : '<span class="proof">' . e(t('Can usually give to {group}', ['group' => $g])) . '</span>' ?></p><?php endif; ?>
    <div class="foot-row">
    <?php if ($show): ?><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $d['phone'])) ?>"><?= icon('phone') ?><span dir="ltr"><?= e($d['phone']) ?></span></a>
      <?php if ($d['whatsapp']): ?><a class="btn secondary sm" href="<?= e(whatsapp_url($d['whatsapp'])) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
      <?php if ($d['best_time'] !== 'any'): ?><small class="muted"><?= e(t('Best time to call:')) ?> <?= e(donor_times()[$d['best_time']]) ?></small><?php endif; ?>
      <?php if (in_array($id, $opened, true)): ?><?= report_form('donor', e($url($page)), t('Report a problem'), '<input type="hidden" name="action" value="report"><input type="hidden" name="id" value="' . $id . '">') ?><?php endif; ?>
    <?php elseif ($user): ?><form method="post" action="<?= e($url($page)) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="id" value="<?= $id ?>"><button class="secondary sm"><?= icon('phone') ?><?= e(t('Show number')) ?></button></form>
    <?php else: ?><a class="btn secondary sm" href="login.php?next=<?= e(urlencode($url($page))) ?>"><?= icon('phone') ?><?= e(t('Log in to see the number')) ?></a><?php endif; ?></div>
  </div></li>
<?php endforeach; ?>
</ul>
<?php if ($pages > 1): ?><nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="<?= e($url($page - 1)) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="<?= e($url($page + 1)) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</nav><?php endif; ?>
<?php layout_footer();
