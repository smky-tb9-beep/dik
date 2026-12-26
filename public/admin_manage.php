<?php
// Admin: every listing, with search, filters, edit, hide/restore and "mark verified".
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
$draft = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $back = 'admin_manage.php' . (($_POST['back'] ?? '') !== '' ? '?' . $_POST['back'] : '');
    try {
        switch ($_POST['action'] ?? '') {
            case 'save':
                listing_admin_update($id, $_POST);
                flash(t('Saved.'));
                redirect($back);
            case 'plan':
                listing_plan_update($id, $_POST);
                flash(t('Saved.'));
                redirect('admin_manage.php?edit=' . $id);
            case 'photo':
                listing_photo_add($id, $_FILES['photo'] ?? []);
                flash(t('Saved.'));
                redirect('admin_manage.php?edit=' . $id . '#photos');
            case 'photo_delete':
                listing_photo_delete($id, (string)($_POST['file'] ?? ''));
                flash(t('Deleted.'));
                redirect('admin_manage.php?edit=' . $id . '#photos');
            case 'describe':
                $draft = ai_describe(array_intersect_key($_POST, array_flip(['name', 'category', 'area', 'address', 'hours', 'description'])));
                $_POST['description'] = $draft;
                $editId = $id;
                break;
            case 'hide': listing_set_status($id, 'rejected'); flash(t('Hidden.')); redirect($back);
            case 'restore': listing_set_status($id, 'approved'); flash(t('Restored.')); redirect($back);
            case 'verify': listing_verify($id); flash(t('Marked as verified.')); redirect($back);
        }
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $editId = $id;
    }
}
$back = http_build_query(array_intersect_key($_GET, array_flip(['q', 'category', 'status', 'source', 'no_phone', 'unverified', 'paid', 'page'])));
$post = function (string $action, int $id, string $label, string $class = 'secondary sm') use ($back): string {
    return '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '">'
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . e($back) . '">'
        . '<button class="' . $class . '">' . e($label) . '</button></form>';
};
layout_header(t('Listings'));
echo admin_tabs('admin_manage.php');
if ($editId) {
    $b = db()->prepare('SELECT * FROM businesses WHERE id = ?');
    $b->execute([$editId]);
    $b = $b->fetch();
    if (!$b) {
        echo '<p class="error" role="alert">' . e(t('Not found.')) . '</p>';
        layout_footer();
        exit;
    }
    $v = function (string $k) use ($b): string { return e((string)($_POST[$k] ?? $b[$k] ?? '')); };
    ?>
<h1><?= e(t('Edit listing')) ?></h1>
<p><a href="admin_manage.php"><?= e(t('Back to listings')) ?></a> · <a href="business.php?id=<?= (int)$b['id'] ?>"><?= e(t('View on site')) ?></a></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
  <label><?= e(t('Business name')) ?> <input name="name" required maxlength="200" value="<?= $v('name') ?>"></label>
  <label><?= e(t('Category')) ?>
    <select name="category" required>
      <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>" <?= $v('category') === $k ? 'selected' : '' ?>><?= e(category_label($k)) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" value="<?= $v('area') ?>"></label>
  <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" maxlength="30" value="<?= $v('phone') ?>"></label>
  <label><?= e(t('Address')) ?> <input name="address" maxlength="255" value="<?= $v('address') ?>"></label>
  <label><?= e(t('Opening hours')) ?> <input name="hours" maxlength="255" value="<?= $v('hours') ?>"></label>
  <label><?= e(t('Description')) ?> <textarea name="description" placeholder="<?= e(t('For a doctor, write the specialty: heart, skin, child…')) ?>" maxlength="2000" rows="<?= $draft !== null ? 7 : 3 ?>" dir="auto"><?= $v('description') ?></textarea></label>
  <?php if ($draft !== null): ?><p class="flash" role="status"><?= e(t('Lehar wrote this. Check that every word is true, change what you like, then save.')) ?></p><?php endif; ?>
  <?php if (AI_TOKEN !== ''): ?><button class="secondary" name="action" value="describe" formnovalidate><?= icon('sparkles') ?><?= e(t('Write the description with AI')) ?></button><?php endif; ?>
  <label><?= e(t('Latitude')) ?> <input dir="ltr" name="lat" inputmode="decimal" value="<?= $v('lat') ?>"></label>
  <label><?= e(t('Longitude')) ?> <input dir="ltr" name="lng" inputmode="decimal" value="<?= $v('lng') ?>"></label>
  <button><?= e(t('Save')) ?></button>
</form>
<h2><?= e(t('Paid extras')) ?></h2>
<p class="muted"><?= e(t('Set the last paid day after you receive the money. Each extra stops by itself after that day.')) ?></p>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
  <label><?= e(t('Featured until (first in the directory, with photos)')) ?> <input type="date" name="featured_until" value="<?= $v('featured_until') ?>"></label>
  <label><?= e(t('Home banner until')) ?> <input type="date" name="sponsor_until" value="<?= $v('sponsor_until') ?>"></label>
  <label><?= e(t('Lehar knows this shop until')) ?> <input type="date" name="lehar_until" value="<?= $v('lehar_until') ?>"></label>
  <label><?= e(t('Other names people use (Urdu name, short name), separated by commas')) ?> <input name="other_names" dir="auto" maxlength="200" value="<?= $v('other_names') ?>"></label>
  <label><?= e(t('Details for Lehar')) ?> <textarea name="facts" dir="auto" maxlength="3000" rows="6" placeholder="<?= e(t('Prices, menu, fees, delivery, timings… one per line')) ?>"><?= $v('facts') ?></textarea></label>
  <button><?= e(t('Save paid extras')) ?></button>
</form>
<?php $photos = listing_photos((int)$b['id']); ?>
<h2 id="photos"><?= e(t('Photos')) ?> <span class="muted">(<?= count($photos) ?>/<?= PHOTOS_MAX ?>)</span></h2>
<?php if ($photos): ?><ul class="photos"><?php foreach ($photos as $i => $f): ?><li><img src="photo.php?f=<?= e($f) ?>" alt="<?= e(t('Photo {n} of {name}', ['n' => $i + 1, 'name' => $b['name']])) ?>">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="photo_delete"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="file" value="<?= e($f) ?>"><button class="secondary sm"><?= e(t('Delete')) ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
<?php if (count($photos) < PHOTOS_MAX): ?>
<form class="stack" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="photo"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
  <label><?= e(t('Add a photo (JPG, PNG or WebP)')) ?> <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required data-shrink></label>
  <button><?= e(t('Upload')) ?></button>
</form>
<script>
// Phone photos are several MB and carry the GPS position: send a 1280px copy instead. Without canvas support the original goes.
document.querySelector('[data-shrink]').addEventListener('change', function () {
  var input = this, file = input.files[0];
  if (!file || !window.createImageBitmap) return;
  var btn = input.form.querySelector('button');
  btn.disabled = true;
  createImageBitmap(file).then(function (img) {
    var k = Math.min(1, 1280 / Math.max(img.width, img.height)), c = document.createElement('canvas');
    c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
    var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
    return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', .82); });
  }).then(function (blob) {
    var d = new DataTransfer(); d.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' })); input.files = d.files;
  }).catch(function () {}).then(function () { btn.disabled = false; });
});
</script>
<?php endif; ?>
<?php
    layout_footer();
    exit;
}
$f = $_GET;
$page = max(1, (int)($f['page'] ?? 1));
$r = admin_listings($f, $page);
$pages = max(1, (int)ceil($r['total'] / 25));
$stats = listing_stats(array_column($r['items'], 'id'));
$sel = function (string $k, string $val) use ($f): string { return ($f[$k] ?? '') === $val ? 'selected' : ''; };
?>
<h1><?= e(t('Listings')) ?> <span class="muted">(<?= (int)$r['total'] ?>)</span></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="admin-filters" method="get">
  <label class="sr-only" for="mq"><?= e(t('Search')) ?></label>
  <input id="mq" name="q" dir="auto" placeholder="<?= e(t('Name, area or phone')) ?>" value="<?= e($f['q'] ?? '') ?>">
  <select name="category" aria-label="<?= e(t('Category')) ?>"><option value=""><?= e(t('All categories')) ?></option>
    <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>" <?= $sel('category', $k) ?>><?= e(category_label($k)) ?></option><?php endforeach; ?></select>
  <select name="status" aria-label="<?= e(t('Status')) ?>"><option value=""><?= e(t('Any status')) ?></option>
    <option value="live" <?= $sel('status', 'live') ?>><?= e(t('Live')) ?></option><option value="hidden" <?= $sel('status', 'hidden') ?>><?= e(t('Hidden')) ?></option><option value="pending" <?= $sel('status', 'pending') ?>><?= e(t('Pending')) ?></option></select>
  <select name="source" aria-label="<?= e(t('Source')) ?>"><option value=""><?= e(t('Any source')) ?></option>
    <option value="osm" <?= $sel('source', 'osm') ?>>OpenStreetMap</option><option value="owner" <?= $sel('source', 'owner') ?>><?= e(t('Owner')) ?></option><option value="admin" <?= $sel('source', 'admin') ?>><?= e(t('Admin')) ?></option></select>
  <label class="check"><input type="checkbox" name="no_phone" value="1" <?= !empty($f['no_phone']) ? 'checked' : '' ?>> <?= e(t('No phone')) ?></label>
  <label class="check"><input type="checkbox" name="unverified" value="1" <?= !empty($f['unverified']) ? 'checked' : '' ?>> <?= e(t('Not verified')) ?></label>
  <label class="check"><input type="checkbox" name="paid" value="1" <?= !empty($f['paid']) ? 'checked' : '' ?>> <?= e(t('Paid now')) ?></label>
  <button><?= e(t('Filter')) ?></button>
</form>
<?php if (!$r['items']): ?><p class="muted"><?= e(t('Nothing matches these filters.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Name')) ?></th><th><?= e(t('Category')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Verified')) ?></th><th><?= e(t('This month')) ?></th><th><?= e(t('Last month')) ?></th><th></th></tr>
  <?php foreach ($r['items'] as $b): $live = $b['status'] === 'approved'; ?>
  <tr>
    <td dir="auto"><a href="business.php?id=<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a><br><small class="muted" dir="auto"><?= e($b['area'] ?? '') ?></small>
      <?php foreach (['featured_until' => t('Featured'), 'sponsor_until' => t('Home banner'), 'lehar_until' => t('Lehar')] as $k => $label): if (paid_active($b[$k])): ?><br><span class="tag"><?= e($label) ?> · <?= e(fmt_date($b[$k])) ?></span><?php endif; endforeach; ?></td>
    <td><?= e(category_label($b['category'])) ?></td>
    <td dir="ltr"><?= $b['phone'] ? e($b['phone']) : '<span class="muted">—</span>' ?></td>
    <td><?= e($live ? t('Live') : ($b['status'] === 'rejected' ? t('Hidden') : t('Pending'))) ?><br><small class="muted"><?= e($b['source'] === 'osm' ? 'OpenStreetMap' : t(ucfirst($b['source']))) ?></small></td>
    <td><?= $b['verified_at'] ? e(fmt_date(substr($b['verified_at'], 0, 10))) : '<span class="muted">—</span>' ?></td>
    <?php foreach (['now', 'last'] as $k): [$taps, $shown] = $stats[$b['id']][$k]; ?><td style="white-space:nowrap"><?= e(t('Taps: {n}', ['n' => $taps])) ?><br><small class="muted"><?= e(t('Lehar: {n}', ['n' => $shown])) ?></small></td><?php endforeach; ?>
    <td class="actions">
      <a class="btn secondary sm" href="admin_manage.php?edit=<?= (int)$b['id'] ?>"><?= e(t('Edit')) ?></a>
      <?= $live ? $post('hide', (int)$b['id'], t('Hide')) : $post('restore', (int)$b['id'], t('Restore')) ?>
      <?= $post('verify', (int)$b['id'], t('Mark verified')) ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['page' => $page - 1] + $f)) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['page' => $page + 1] + $f)) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</nav>
<?php endif; ?>
<?php layout_footer();
