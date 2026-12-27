<?php
// Businesses to check: helpers (and admins) call or visit a business without an owner and enter what they are told.
require __DIR__ . '/../src/app.php';
$user = require_login();
if (!listing_is_helper($user)) {
    http_response_code(403);
    exit(t('Forbidden'));
}
$get = array_filter($_GET, 'is_string');
$tabs = ['never' => t('Never checked'), 'old' => t('Checked over 6 months ago'), 'mine' => t('Done by me')];
$tab = isset($tabs[$get['tab'] ?? '']) ? $get['tab'] : 'never';
$list = array_filter(['tab' => $tab === 'never' ? '' : $tab, 'category' => $get['category'] ?? '', 'area' => $get['area'] ?? '', 'page' => max(1, (int)($get['page'] ?? 1)) > 1 ? (string)(int)$get['page'] : ''], 'strlen');
$url = function (array $q): string { return 'check.php' . ($q ? '?' . http_build_query($q) : ''); };
$id = (int)($get['id'] ?? 0);

if ($id) {
    $b = listing_get($id);
    if (!$b || !listing_can_check($user, $b)) {
        http_response_code(404);
        layout_header(t('Businesses to check'), 'mid');
        echo '<div class="empty">' . icon('store') . '<p>' . e(t('You can no longer change this business.')) . '</p><a class="btn secondary" href="' . e($url($list)) . '">' . e(t('Businesses to check')) . '</a></div>';
        layout_footer();
        exit;
    }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        try {
            if (($_POST['action'] ?? '') === 'later') {
                listing_check_later($id, $user);
                flash(t('Moved to the end of the list for {n} days.', ['n' => CHECK_LATER_DAYS]));
            } else {
                $before = (string)$b['phone'];
                listing_check_save($id, $user, $_POST);
                $waits = !$user['is_admin'] && trim((string)($_POST['phone'] ?? '')) !== '' && normalize_phone((string)$_POST['phone']) !== normalize_phone($before);
                flash($waits ? t('Saved. The phone number waits for our admin.') : t('Saved. Thank you!'));
            }
            redirect($url($list));
        } catch (InvalidArgumentException $e) {
            $error = $e;
        }
    }
    $tel = $b['phone'] ? preg_replace('/[^\d+]/', '', $b['phone']) : null;
    $version = details_version($id);
    $stale = $error && isset($_POST['version']) && $_POST['version'] !== $version;
    layout_header($b['name'], 'mid');
    ?>
<p class="crumb"><a href="<?= e($url($list)) ?>"><?= e(t('Businesses to check')) ?></a></p>
<header class="ph"><div><h1 dir="auto"><?= e($b['name']) ?></h1><p><?= e(category_label($b['category'])) ?><?= $b['area'] ? ' · <bdi>' . e($b['area']) . '</bdi>' : '' ?></p></div>
  <?php if ($tel): ?><a class="btn secondary" href="tel:<?= e($tel) ?>"><?= icon('phone') ?><span dir="ltr"><?= e($b['phone']) ?></span></a><?php endif; ?></header>
<p class="muted"><?= e(t('Write only what they tell you. Leave a box empty when you do not know. Never guess.')) ?></p>
<form class="fm" method="post" action="<?= e($url(['id' => $id] + $list)) ?>">
  <?= form_error($error) ?>
  <?php if ($stale): ?><p class="error"><a href="<?= e($url(['id' => $id] + $list)) ?>" target="_blank"><?= e(t('Open it again in a new tab')) ?></a></p><?php endif; ?>
  <?= csrf_field() ?><input type="hidden" name="details" value="1"><input type="hidden" name="version" value="<?= e(is_string($_POST['version'] ?? null) ? $_POST['version'] : $version) ?>">
  <?php if ($boxes = details_form($b['category'], details_for([$id])[$id] ?? [], $_POST)): ?><?= form_part(t('Good to know'), t('Visitors see these first. Lehar answers from them too.'), $boxes) ?><?php endif; ?>
  <?= form_part(t('Opening hours'), t('Days you leave out are shown as closed.'), hours_fields($b['hours'], $_POST)) ?>
  <?= form_part(t('Phone and address'), $user['is_admin'] ? t('Customers call this number and follow these directions.') : t('A new or changed phone number waits for our admin.'),
      '<label>' . e(t('Phone')) . ' ' . phone_input($_POST['phone'] ?? $b['phone'], false) . '</label><label>' . e(t('Address')) . ' <input name="address" dir="auto" maxlength="255" value="' . e((string)($_POST['address'] ?? $b['address'])) . '"></label>') ?>
  <?= form_part(t('How did you check?'), t('The page shows this with today\'s date.'), details_how((string)($_POST['how'] ?? ''))) ?>
  <div class="save"><button><?= e(t('Save details')) ?></button><button class="secondary" name="action" value="later" formnovalidate><?= e(t('No answer, later')) ?></button></div>
</form>
<?php layout_footer();
    exit;
}

$page = (int)($list['page'] ?? 1);
$r = listings_to_check($user, $tab, $list['category'] ?? null, $list['area'] ?? null, $page);
$counts = listings_to_check_counts($user);
$pages = max(1, (int)ceil($r['total'] / 20));
layout_header(t('Businesses to check'), 'mid');
?>
<p class="crumb"><a href="my.php"><?= e(t('Back to My account')) ?></a></p>
<header class="ph"><div><h1><?= e(t('Businesses to check')) ?></h1><p><?= e(t('Call or visit, then write only what they tell you.')) ?></p></div></header>
<nav class="seg" aria-label="<?= e(t('Filter')) ?>"><?php foreach ($tabs as $k => $label): ?><a href="<?= e($url(($k === 'never' ? [] : ['tab' => $k]) + array_diff_key($list, ['tab' => 1, 'page' => 1]))) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= e($label) ?> <i><?= $counts[$k] ?></i></a><?php endforeach; ?></nav>
<form class="flt" method="get"><?php if ($tab !== 'never'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
  <label><span><?= e(t('Category')) ?></span><select name="category"><?= options(categories_map(), $list['category'] ?? '', t('All categories')) ?></select></label>
  <label><span><?= e(t('Area')) ?></span><select name="area"><?php $areas = listing_check_areas($user, $tab); ?><?= options(array_combine($areas, $areas), $list['area'] ?? '', t('All areas')) ?></select></label>
  <button class="secondary"><?= e(t('Show')) ?></button></form>
<?php if (!$r['items']): ?><div class="empty"><?= icon('check') ?><p><?= e(t('Nothing here.')) ?></p></div>
<?php else: ?><div class="sheet"><?php foreach ($r['items'] as $b): $later = $b['later_until'] !== null && $b['later_until'] > date('Y-m-d'); ?>
  <div class="line"><span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span><div><b dir="auto"><?= e($b['name']) ?></b><small><?= e(category_label($b['category'])) ?><?= $b['area'] ? ' · <bdi>' . e($b['area']) . '</bdi>' : '' ?> · <?= $b['phone'] ? '<span dir="ltr">' . e($b['phone']) . '</span>' : e(t('No phone, visit needed')) ?></small>
    <?php if ($later): ?><small><?= e(t('Try again after {date}', ['date' => fmt_date($b['later_until'])])) ?></small><?php elseif ($b['checked_at']): ?><small><?= e(details_checked_line($b)) ?></small><?php endif; ?>
    <div class="acts"><a class="btn sm" href="<?= e($url(['id' => (int)$b['id']] + $list)) ?>"><?= e(t('Enter details')) ?></a><?php if ($b['phone']): ?><a class="btn secondary sm" href="tel:<?= e(preg_replace('/[^\d+]/', '', $b['phone'])) ?>"><?= icon('phone') ?><?= e(t('Call')) ?></a><?php endif; ?></div></div></div>
<?php endforeach; ?></div><?php endif; ?>
<?php if ($pages > 1): ?><nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="<?= e($url(['page' => $page - 1] + $list)) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="<?= e($url(['page' => $page + 1] + $list)) ?>"><?= e(t('Next')) ?></a><?php endif; ?></nav><?php endif; ?>
<p class="muted"><?= e(t('Businesses that have an owner are not in this list.')) ?></p>
<?php layout_footer();
