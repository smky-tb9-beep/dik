<?php
// Admin: every listing, with search, filters, edit, hide/restore and "mark verified".
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
$draft = null;
$editId = (int)($_GET['edit'] ?? 0);
$filters = array_intersect_key($_GET, array_flip(['q', 'category', 'status', 'source', 'no_phone', 'unverified', 'paid', 'page']));
$url = function (array $q): string { return 'admin_manage.php' . (($s = http_build_query($q)) !== '' ? "?$s" : ''); };
$here = $url(($editId ? ['edit' => $editId] : []) + $filters); // forms post to the page they are on, and come back to it
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'save':
                listing_admin_save($id, hours_post($_POST));
                flash(t('Saved.'));
                redirect($here);
            case 'photo':
                listing_photo_add($id, $_FILES['photo'] ?? []);
                flash(t('Saved.'));
                redirect($here);
            case 'photo_delete':
                listing_photo_delete($id, (string)($_POST['file'] ?? ''));
                flash(t('Deleted.'));
                redirect($here);
            case 'describe':
                $draft = ai_describe(array_intersect_key(hours_post($_POST), array_flip(['name', 'category', 'area', 'address', 'hours', 'description', 'facts'])));
                $_POST['description'] = $draft;
                $editId = $id;
                break;
            case 'hide': listing_set_status($id, 'rejected'); flash(t('Hidden.')); redirect($here);
            case 'restore': listing_set_status($id, 'approved'); flash(t('Restored.')); redirect($here);
            case 'verify': listing_verify($id); flash(t('Marked as verified.')); redirect($here);
        }
    } catch (InvalidArgumentException $e) {
        $error = $e;
        $editId = $id;
    }
}
$post = function (string $action, int $id, string $label): string {
    return '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '">'
        . '<input type="hidden" name="id" value="' . $id . '"><button class="secondary sm">' . e($label) . '</button></form>';
};
$status = function (array $b): string {
    return $b['status'] === 'approved' ? status_dot('on', t('Live')) : ($b['status'] === 'rejected' ? status_dot('off', t('Hidden')) : status_dot('wait', t('Pending')));
};
$plans = ['featured_until' => [t('Featured'), t('First in the directory, with photos')], 'lehar_until' => [t('Lehar knows this shop'), t('Lehar answers questions about fees, prices and menu')],
    'sponsor_until' => [t('Home banner'), t('A banner on the home page and in the app')]];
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
    $id = (int)$b['id'];
    $v = function (string $k) use ($b): string { return e((string)($_POST[$k] ?? $b[$k] ?? '')); };
    $photos = listing_photos($id);
    ?>
<p class="crumb"><a href="<?= e($url($filters)) ?>"><?= e(t('Back to listings')) ?></a></p>
<div class="edit-bar">
  <h1 dir="auto"><?= e($b['name']) ?></h1>
  <a class="btn secondary" href="business.php?id=<?= $id ?>" target="_blank"><?= e(t('View on site')) ?></a>
  <button form="edit"><?= e(t('Save changes')) ?></button>
</div>
<?= form_error($error) ?>
<?php if ($draft !== null): ?><p class="flash" role="status"><?= e(t('Lehar wrote this. Check that every word is true, change what you like, then save.')) ?></p><?php endif; ?>
<div class="edit-cols">
  <form id="edit" method="post"<?= $draft !== null || $error ? ' data-dirty' : '' ?>>
    <?= csrf_field() ?><?= details_version_field($id) ?>
    <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $id ?>">
    <section class="card">
      <h2><?= e(t('Business details')) ?></h2>
      <div class="fields">
        <?= admin_listing_fields($v, $b['hours'], (string)$b['area'] !== '') ?>
        <?php if (AI_TOKEN !== ''): ?><div class="full"><button class="secondary sm" name="action" value="describe" formnovalidate><?= icon('sparkles') ?><?= e(t('Write the description with AI')) ?></button></div><?php endif; ?>
      </div>
      <details><summary><?= e(t('Position on the map')) ?></summary>
        <div class="fields">
          <label><?= e(t('Latitude')) ?> <input dir="ltr" name="lat" inputmode="decimal" value="<?= $v('lat') ?>"></label>
          <label><?= e(t('Longitude')) ?> <input dir="ltr" name="lng" inputmode="decimal" value="<?= $v('lng') ?>"></label>
        </div>
      </details>
    </section>
    <section class="card">
      <h2><?= e(t('Good to know')) ?></h2>
      <p class="muted"><?= e(details_checked_line($b) ?? t('Nobody has checked this business yet.')) ?></p>
      <?= details_form_all((string)($_POST['category'] ?? $b['category']), details_for([$id])[$id] ?? [], $_POST, function (string $boxes): string { return '<div class="fields">' . $boxes . '</div>'; }) ?>
      <div class="fields"><label><?= e(t('How did you check?')) ?> <select name="how"><?= options(['phone' => t('By phone'), 'visit' => t('I went there')], (string)($_POST['how'] ?? ''), t('Not checked now')) ?></select></label></div>
    </section>
    <section class="card">
      <h2><?= e(t('What Lehar can answer')) ?></h2>
      <p class="muted"><?= e(paid_active($b['lehar_until'])
          ? t('On until {date}. Lehar answers customers from the description and the details below.', ['date' => fmt_date($b['lehar_until'])])
          : t('Lehar introduces this business from its description. To let it answer about fees, prices or menu, write the details here and switch on “Lehar knows this shop”.')) ?></p>
      <div class="fields">
        <label class="full"><?= e(t('Details for Lehar')) ?> <textarea name="facts" dir="auto" maxlength="3000" rows="7" placeholder="<?= e(t('Prices, menu, fees, delivery, timings… one per line')) ?>"><?= $v('facts') ?></textarea></label>
        <label class="full"><?= e(t('Other names people use (Urdu name, short name), separated by commas')) ?> <input name="other_names" dir="auto" maxlength="200" value="<?= $v('other_names') ?>"></label>
      </div>
    </section>
  </form>
  <aside>
    <section class="card">
      <h2><?= e(t('Paid plans')) ?></h2>
      <p class="muted"><?= e(t('Choose the last paid day after you receive the money, then save. The plan stops by itself.')) ?></p>
      <?php foreach ($plans as $k => [$label, $what]): $on = paid_active($b[$k]); ?>
      <div class="plan">
        <div><label for="<?= $k ?>"><?= e($label) ?></label> <span class="tag<?= $on ? ' on' : '' ?>"><?= e($on ? t('On') : t('Off')) ?></span></div>
        <small class="muted"><?= e($what) ?></small>
        <div class="plan-date"><input type="date" id="<?= $k ?>" name="<?= $k ?>" form="edit" value="<?= $v($k) ?>">
          <button type="button" class="secondary sm" data-add="<?= $k ?>"><?= e(t('+30 days')) ?></button>
          <button type="button" class="secondary sm" data-off="<?= $k ?>"><?= e(t('Off')) ?></button></div>
      </div>
      <?php endforeach; ?>
    </section>
    <section class="card">
      <h2><?= e(t('Photos')) ?> <span class="muted">(<?= count($photos) ?>/<?= PHOTOS_MAX ?>)</span></h2>
      <p class="muted"><?= e(t('Shown to visitors while Featured is on.')) ?></p>
      <?php if ($photos): ?><ul class="photos"><?php foreach ($photos as $i => $f): ?><li><img src="photo.php?f=<?= e($f) ?>" alt="<?= e(t('Photo {n} of {name}', ['n' => $i + 1, 'name' => $b['name']])) ?>">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="photo_delete"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="file" value="<?= e($f) ?>"><button class="secondary sm"><?= e(t('Delete')) ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
      <?php if (count($photos) < PHOTOS_MAX): ?>
      <form method="post" enctype="multipart/form-data" class="fields one">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="photo"><input type="hidden" name="id" value="<?= $id ?>">
        <label><?= e(t('Add a photo (JPG, PNG or WebP)')) ?> <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required data-shrink></label>
        <button class="secondary"><?= e(t('Upload')) ?></button>
      </form>
      <?php endif; ?>
    </section>
    <section class="card">
      <h2><?= e(t('Status')) ?></h2>
      <p><?= $status($b) ?> <?php if ($b['verified_at']): ?><span class="tag badge-verified"><?= e(t('Verified')) ?> · <?= e(fmt_date(substr($b['verified_at'], 0, 10))) ?></span><?php endif; ?></p>
      <?= $b['status'] === 'approved' ? $post('hide', $id, t('Hide')) : $post('restore', $id, t('Restore')) ?> <?= $post('verify', $id, t('Mark verified')) ?>
    </section>
  </aside>
</div>
<script>
(function () {
  var form = document.getElementById('edit'), dirty = form.hasAttribute('data-dirty');
  document.addEventListener('input', function (e) { if (e.target.form === form) dirty = true; });
  form.addEventListener('submit', function () { dirty = false; });
  addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  document.querySelectorAll('[data-add],[data-off]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = document.getElementById(b.dataset.add || b.dataset.off), now = new Date();
      if (b.dataset.off) i.value = '';
      else { // from today, or from the current last day when it is still running
        var d = new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()));
        if (i.valueAsDate && i.valueAsDate > d) d = i.valueAsDate;
        d.setUTCDate(d.getUTCDate() + 30); i.valueAsDate = d;
      }
      dirty = true;
    });
  });
  // Phone photos are several MB and carry the GPS position: send a 1280px copy instead. Without canvas support the original goes.
  var photo = document.querySelector('[data-shrink]');
  if (photo) photo.addEventListener('change', function () {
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
})();
</script>
<?php
    layout_footer();
    exit;
}
$f = $_GET;
$page = max(1, (int)($f['page'] ?? 1));
$r = admin_listings($f, $page);
$pages = max(1, (int)ceil($r['total'] / 25));
$stats = listing_stats(array_column($r['items'], 'id'));
$qc = admin_quality_counts();
$n = db()->query("SELECT COUNT(*) AS total, SUM(status = 'pending') AS pending, SUM(status = 'rejected') AS hidden FROM businesses")->fetch();
$views = [[t('All'), [], (int)$n['total']], [t('No phone'), ['no_phone' => 1, 'status' => 'live'], $qc['no_phone']], [t('In Other'), ['category' => 'other', 'status' => 'live'], $qc['other']],
    [t('Not verified'), ['unverified' => 1, 'status' => 'live'], $qc['unverified']], [t('Pending'), ['status' => 'pending'], (int)$n['pending']], [t('Hidden'), ['status' => 'hidden'], (int)$n['hidden']], [t('Paid now'), ['paid' => 1], null]];
$keep = array_intersect_key($filters, array_flip(['q', 'source']));
$chosen = array_diff_key($filters, $keep, ['page' => 1]);
$typed = ['q' => 1, 'category' => 1, 'source' => 1]; // fields of the search form; the rest travel as hidden inputs
?>
<header class="ph"><div><h1><?= e(t('Listings')) ?></h1><p role="status"><?= e(t('{n} businesses', ['n' => (int)$r['total']])) ?></p></div>
  <a class="btn" href="admin_listings.php"><?= icon('plus') ?><?= e(t('Add business')) ?></a></header>
<?= form_error($error) ?>
<div class="sheet">
<form class="admin-filters" method="get">
  <?php foreach (array_diff_key($filters, $typed, ['page' => 1]) as $k => $val): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($val) ?>"><?php endforeach; ?>
  <label class="find"><span class="sr-only"><?= e(t('Search')) ?></span><?= icon('search') ?><input type="search" name="q" dir="auto" placeholder="<?= e(t('Name, area or phone')) ?>" value="<?= e($f['q'] ?? '') ?>"></label>
  <select name="category" aria-label="<?= e(t('Category')) ?>"><option value=""><?= e(t('All categories')) ?></option>
    <?php foreach (categories_map() as $k => $label): ?><option value="<?= e($k) ?>" <?= ($f['category'] ?? '') === $k ? 'selected' : '' ?>><?= e(category_label($k)) ?></option><?php endforeach; ?></select>
  <select name="source" aria-label="<?= e(t('Source')) ?>"><option value=""><?= e(t('Any source')) ?></option>
    <?php foreach (['osm' => 'OpenStreetMap', 'owner' => t('Owner'), 'admin' => t('Admin')] as $k => $label): ?><option value="<?= $k ?>" <?= ($f['source'] ?? '') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
  <button class="secondary"><?= e(t('Search')) ?></button>
</form>
<nav class="seg" aria-label="<?= e(t('Filter')) ?>">
  <?php foreach ($views as [$label, $params, $count]): ?><a href="<?= e($url($params + $keep)) ?>"<?= $chosen == $params ? ' aria-current="true"' : '' ?>><?= e($label) ?><?php if ($count !== null): ?><i><?= $count ?></i><?php endif; ?></a><?php endforeach; ?>
</nav>
<?php if (!$r['items']): ?><p class="empty" style="border:0"><?= e(t('Nothing matches these filters.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Business')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Status')) ?></th><th class="r"><?= e(t('Taps')) ?></th><th class="r"><?= e(t('Shown by Lehar')) ?></th><th></th></tr>
  <?php foreach ($r['items'] as $b): $edit = $url(['edit' => (int)$b['id']] + $filters); $st = $stats[$b['id']]; ?>
  <tr>
    <td><div class="who"><span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span><div><a dir="auto" href="<?= e($edit) ?>"><?= e($b['name']) ?></a><small dir="auto"><?= e(implode(' · ', array_filter([category_label($b['category']), $b['area']]))) ?></small>
      <?php foreach ($plans as $k => [$label]): if (paid_active($b[$k])): ?><span><span class="tag on"><?= e($label) ?> · <?= e(fmt_date($b[$k])) ?></span></span><?php endif; endforeach; ?></div></div></td>
    <td class="num"><?= $b['phone'] ? '<span dir="ltr">' . e($b['phone']) . '</span>' : '<a class="miss" href="' . e($edit) . '">' . e(t('Add phone')) . '</a>' ?></td>
    <td><?= $status($b) ?><?php if ($b['verified_at']): ?><br><small class="muted"><?= e(t('Verified')) ?></small><?php endif; ?></td>
    <?php foreach ([0, 1] as $k): ?><td class="num r wide-only"><b><?= $st['now'][$k] ?></b><small><?= e(t('Last month: {n}', ['n' => $st['last'][$k]])) ?></small></td><?php endforeach; ?>
    <td class="actions"><a class="btn secondary sm" href="<?= e($edit) ?>"><?= e(t('Edit')) ?></a></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <span><?php if ($page > 1): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['page' => $page - 1] + $filters)) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="?<?= e(http_build_query(['page' => $page + 1] + $filters)) ?>"><?= e(t('Next')) ?></a><?php endif; ?></span>
</nav>
<?php endif; ?>
</div>
<?php layout_footer();
