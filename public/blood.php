<?php
// Blood needed: ?id= one live request, otherwise all of them. An ended, waiting or unknown one says only that it has ended.
require __DIR__ . '/../src/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // what a person does with their own request, from My account; an admin can take any down
    $user = require_login();
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'found': blood_found($id, (int)$user['id']); flash(t('Good to hear. The request is closed.')); break;
            case 'extend': blood_extend($id, (int)$user['id'], $_POST); flash(t('The time is changed.')); break;
            case 'remove': post_remove('blood_requests', $id, $user); flash(t('Removed.')); break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect(($_POST['from'] ?? '') === 'my' ? 'my.php' : 'blood.php');
}
if (!isset($_GET['id'])) {
    $all = blood_active();
    layout_header(t('Blood needed now'), 'mid');
    ?>
<p class="crumb"><a href="donors.php"><?= e(t('Blood donors')) ?></a></p>
<header class="ph"><div><h1><?= e(t('Blood needed now')) ?></h1><p><?= e(t('Giving blood is free. Never pay for blood and never ask for money.')) ?></p></div><a class="btn" href="post_blood.php"><?= icon('droplet') ?><?= e(t('Ask for blood')) ?></a></header>
<?= $all ? blood_rows($all) : '<div class="empty">' . icon('droplet') . '<p>' . e(t('Nobody is asking for blood right now.')) . '</p></div>' ?>
<?php layout_footer();
    exit;
}
$r = blood_get((int)$_GET['id']);
if (!$r || !blood_live($r)) {
    http_response_code(404);
    layout_header(t('This request has ended'), 'narrow');
    echo '<div class="empty">' . icon('droplet') . '<p>' . e(t('This request has ended')) . '</p><a class="btn secondary" href="blood.php">' . e(t('See all blood requests')) . '</a></div>';
    layout_footer();
    exit;
}
$g = "\u{2066}" . $r['blood_group'] . "\u{2069}";
$title = t((int)$r['bags'] === 1 ? '1 bag of {group} needed' : '{n} bags of {group} needed', ['n' => $r['bags'], 'group' => $g]);
$share = 'https://wa.me/?text=' . rawurlencode($title . "\n" . $r['hospital'] . ', ' . $r['area'] . "\n" . blood_when($r) . "\n" . APP_URL . '/blood.php?id=' . (int)$r['id']);
layout_header($title, 'mid');
?>
<p class="crumb"><a href="blood.php"><?= e(t('Blood needed now')) ?></a></p>
<div class="jp" data-notice-page="b<?= (int)$r['id'] ?>">
<div class="sheet">
  <div class="pad"><h1><?= e($title) ?></h1><p class="by"><span class="imp"><?= e(blood_soon($r)) ?></span></p></div>
  <div class="pad"><h2><?= e(t('Where and when')) ?></h2><p><b dir="auto"><?= e($r['hospital']) ?></b><br><bdi><?= e($r['area']) ?></bdi><br><?= e(t('Needed by')) ?>: <?= e(blood_when($r)) ?></p></div>
  <?php if ($r['note']): ?><div class="pad"><h2><?= e(t('Note')) ?></h2><p dir="auto"><?= nl2br(e($r['note'])) ?></p></div><?php endif; ?>
  <div class="pad"><h2><?= e(t('Who can usually give')) ?></h2><p><?php foreach (blood_givers($r['blood_group']) as $x): ?><strong dir="ltr" class="blood"><?= e($x) ?></strong><?php endforeach; ?></p><p class="muted"><?= e(t('The hospital always tests and decides.')) ?></p></div>
</div>
<aside class="apply">
  <div class="sheet"><div class="pad"><h2><?= e(t('Contact')) ?></h2><p dir="auto"><?= e($r['contact_name']) ?></p>
    <a class="btn" href="tel:<?= e(preg_replace('/[^\d+]/', '', $r['phone'])) ?>"><?= icon('phone') ?><?= e(t('Call')) ?> <span dir="ltr"><?= e($r['phone']) ?></span></a>
    <?php if ($r['whatsapp']): ?><a class="btn secondary" href="<?= e(whatsapp_url($r['whatsapp'])) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('WhatsApp')) ?></a><?php endif; ?>
    <a class="btn secondary" href="<?= e($share) ?>" target="_blank" rel="noopener"><?= icon('message-circle') ?><?= e(t('Share on WhatsApp')) ?></a></div></div>
  <div class="warn"><?= icon('droplet') ?><p><?= e(t('Giving blood is free. Never pay for blood and never ask for money.')) ?></p></div>
  <?php if (($user = current_user()) && $user['is_admin']): ?><form method="post" style="margin-block-start:var(--s4)"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form><?php endif; ?>
</aside>
</div>
<?php layout_footer();
