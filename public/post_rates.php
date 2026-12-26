<?php
// Enter one day's prices of one list. Helpers: today only. Admins: any past day (?date=).
require __DIR__ . '/../src/app.php';
$user = require_login();
if (!mandi_can_enter($user)) {
    http_response_code(403);
    exit(t('Forbidden'));
}
$in = $_POST + $_GET;
$list = ($in['list'] ?? '') === 'whole' ? 'whole' : 'shop';
$today = date('Y-m-d');
$date = $user['is_admin'] && is_string($in['date'] ?? null) && mandi_day_ok($in['date']) ? $in['date'] : $today;
$self = 'post_rates.php?' . http_build_query(['list' => $list] + ($date === $today ? [] : ['date' => $date]));
$error = null;
$doubt = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        mandi_check_entry($user, (string)($_POST['date'] ?? ''));
        $file = $_FILES['photo'] ?? [];
        $file = ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : $file;
        $pic = $list === 'shop' && ($file || !empty($_POST['drop_photo']));
        if ($pic) mandi_photo_save($date, $file, (int)$user['id']); // first and on its own: the browser would forget the chosen file if a price is refused
        $n = mandi_save_day($date, mandi_posted($_POST), $list, (int)$user['id']);
        if (!$n && !$pic) throw new InvalidArgumentException(t('Nothing was changed. Fill in at least one price.'));
        flash($n ? t('Saved. Prices changed: {n}.', ['n' => $n]) : t('Photo saved.'));
        redirect($self);
    } catch (MandiDoubt $e) {
        $error = $e;
        $doubt = $e->items;
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$post = array_filter($_POST, 'is_string');
$photo = $list === 'shop' ? mandi_photo_of($date) : null;
$plain = function (?string $v): string { return $v === null ? '' : rtrim(rtrim($v, '0'), '.'); };
$forms = ['shop' => mandi_form('shop', $date), 'whole' => mandi_form('whole', $date)];
layout_header(t('Enter rates'), 'mid');
?>
<div class="mandi">
<p class="crumb"><a href="<?= $user['is_admin'] ? 'admin_mandi.php' : 'my.php' ?>"><?= e($user['is_admin'] ? t('Back to Mandi') : t('Back to My account')) ?></a></p>
<header class="ph"><div><h1><?= e(t('Enter rates')) ?></h1><p><?= e($date === $today ? t('Today, {date}', ['date' => fmt_date($date)]) : fmt_date($date)) ?></p></div>
  <?php if ($user['is_admin']): ?><form class="day"><input type="hidden" name="list" value="<?= $list ?>"><label><?= e(t('Another day')) ?> <input type="date" name="date" required max="<?= $today ?>" value="<?= e($date) ?>"></label><button class="secondary"><?= e(t('Open')) ?></button></form><?php endif; ?></header>
<nav class="seg" aria-label="<?= e(t('Which prices')) ?>"><?php foreach ($forms as $k => $items): ?><a href="post_rates.php?<?= e(http_build_query(['list' => $k] + ($date === $today ? [] : ['date' => $date]))) ?>"<?= $k === $list ? ' aria-current="page"' : '' ?>><?= e($k === 'whole' ? t('Sabzi Mandi') : mandi_list_name($k)) ?> <i><?= e(t('{n} of {all}', ['n' => count(array_filter(array_column($items, 'saved'))), 'all' => count($items)])) ?></i></a><?php endforeach; ?></nav>
<?= form_error($error) ?>
<form method="post" enctype="multipart/form-data" action="<?= e($self) ?>">
  <?= csrf_field() ?><input type="hidden" name="list" value="<?= $list ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
  <?php if ($list === 'shop'): ?>
  <div class="sheet"><div class="pad pic"><?php if ($photo): ?><a href="photo.php?f=<?= e($photo) ?>" target="_blank"><img src="photo.php?f=<?= e($photo) ?>" alt="<?= e(t('Photo of the official list')) ?>"></a><?php endif; ?>
    <div><h2><?= e(t('Photo of the official list')) ?></h2><p class="muted"><?= e(t('Optional. Everyone can see it as proof. JPG, PNG or WebP, up to 5 MB.')) ?></p>
      <input type="hidden" name="MAX_FILE_SIZE" value="5242880"><input type="file" name="photo" aria-label="<?= e(t('Photo of the official list')) ?>" accept="image/jpeg,image/png,image/webp">
      <?php if ($photo): ?><label class="tick"><input type="checkbox" name="drop_photo" value="1"> <?= e(t('Remove this photo')) ?></label><?php endif; ?></div></div></div>
  <?php endif; ?>
  <?php foreach (array_unique(array_column($forms[$list], 'grp')) as $g): ?>
  <h2 class="lab"><?= e(mandi_group_name($g)) ?></h2><div class="sheet">
    <?php foreach ($forms[$list] as $i): if ($i['grp'] !== $g) continue;
        $id = (int)$i['id'];
        $was = [$plain($i['saved']['price_min'] ?? null), $plain($i['saved']['price_max'] ?? null)];
        $last = $i['last'] ? [$plain($i['last']['price_min']), $plain($i['last']['price_max'])] : null; ?>
    <div class="en" data-en><span class="n"><b><?= e(mandi_name($i)) ?></b><small><?= e(t('per {unit}', ['unit' => mandi_unit($i, $list)])) ?> · <?php if ($last): ?><?= e(t('last:')) ?> <bdi dir="ltr"><?= e(mandi_range($i['last']['price_min'], $i['last']['price_max'])) ?></bdi> (<?= e(fmt_date($i['last']['rate_date'])) ?>)<?php else: ?><?= e(t('no price before')) ?><?php endif; ?></small></span>
      <input type="hidden" name="was_<?= $id ?>" value="<?= e(implode('|', $was)) ?>">
      <?php foreach (['min' => [t('Lowest'), t('Lowest price for {item}', ['item' => mandi_name($i)])], 'max' => [t('Highest'), t('Highest price for {item}', ['item' => mandi_name($i)])]] as $k => [$short, $label]): ?>
      <input name="<?= $k ?>_<?= $id ?>" inputmode="decimal" autocomplete="off" maxlength="12" dir="ltr" placeholder="<?= e($short) ?>" aria-label="<?= e($label) ?>" value="<?= e($post["{$k}_$id"] ?? $was[$k === 'min' ? 0 : 1]) ?>">
      <?php endforeach; ?>
      <button type="button" class="secondary sm" hidden<?= $last ? ' data-last="' . e(implode('|', $last)) . '"' : ' data-nolast' ?> aria-label="<?= e(t('Same as last: {item}', ['item' => mandi_name($i)])) ?>"><?= e(t('Same as last')) ?></button>
      <?php if (isset($doubt[$id]) || !empty($post["sure_$id"])): $d = $doubt[$id] ?? null; ?><div class="warn"><p><?php if ($d): ?><b><?= e(t('Check this price.')) ?></b> <?= e(t('It was Rs {was}, now Rs {now}.', ['was' => "\u{2066}" . $d['was'] . "\u{2069}", 'now' => "\u{2066}" . $d['now'] . "\u{2069}"])) ?><?php endif; ?>
        <label class="tick"><input type="checkbox" name="sure_<?= $id ?>" value="1"<?= empty($post["sure_$id"]) ? '' : ' checked' ?>> <?= e(t('Yes, it is right')) ?></label></p></div><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
  <div class="save"><span class="muted"><?= e(t('Only the items you fill in are saved. Everyone sees them at once.')) ?></span><button><?= e(t('Save rates')) ?></button></div>
</form>
</div>
<?php layout_footer();
