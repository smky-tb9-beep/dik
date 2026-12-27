<?php
// Admin: manage business categories (Create, Read, Update, Delete).
require __DIR__ . '/../src/app.php';
require_admin();

$error = null;
$editSlug = (string)($_GET['edit'] ?? '');
$addData = ['name_en' => '', 'name_ur' => '', 'slug' => '', 'icon' => 'store', 'sort' => '100'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'add') {
            $addData = [
                'name_en' => (string)($_POST['name_en'] ?? ''),
                'name_ur' => (string)($_POST['name_ur'] ?? ''),
                'slug' => (string)($_POST['slug'] ?? ''),
                'icon' => (string)($_POST['icon'] ?? 'store'),
                'sort' => (string)($_POST['sort'] ?? '100'),
            ];
            category_create($addData);
            flash(t('Category added.'));
            redirect('admin_categories.php');
        } elseif ($action === 'update') {
            $slug = (string)($_POST['slug'] ?? '');
            category_update($slug, $_POST);
            flash(t('Category updated.'));
            redirect('admin_categories.php');
        } elseif ($action === 'delete') {
            $slug = (string)($_POST['slug'] ?? '');
            $moved = category_delete($slug);
            flash($moved > 0
                ? t('Category deleted. {n} listings were moved to Other.', ['n' => $moved])
                : t('Category deleted.'));
            redirect('admin_categories.php');
        } elseif ($action === 'helper_add') {
            listing_helper_add((string)($_POST['email'] ?? ''));
            flash(t('Helper added. They see "Businesses to check" in My account.'));
            redirect('admin_categories.php');
        } elseif ($action === 'helper_remove') {
            listing_helper_remove((int)($_POST['id'] ?? 0));
            flash(t('Removed. What they entered stays.'));
            redirect('admin_categories.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e;
        if ($action === 'update') $editSlug = (string)($_POST['slug'] ?? '');
    }
}

$cats = categories_all(true);
$counts = listing_category_counts();
$icons = category_icons_available();
$editing = ($editSlug !== '' && isset($cats[$editSlug])) ? $cats[$editSlug] : null;

layout_header(t('Categories'));
echo admin_tabs('admin_categories.php');
?>
<h1><?= e(t('Categories')) ?> <span class="muted">(<?= count($cats) ?>)</span></h1>
<?= form_error($error) ?>

<?php if ($editing): ?>
<section class="panel" id="edit" style="margin-bottom:var(--s5)">
  <h2><?= e(t('Edit category')) ?>: <code><?= e($editing['slug']) ?></code></h2>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="slug" value="<?= e($editing['slug']) ?>">
    <label><?= e(t('English name')) ?> <input name="name_en" maxlength="100" required value="<?= e($_POST['name_en'] ?? $editing['name_en']) ?>"></label>
    <label><?= e(t('Urdu name')) ?> <input name="name_ur" maxlength="100" dir="auto" value="<?= e($_POST['name_ur'] ?? $editing['name_ur']) ?>"></label>
    <label><?= e(t('Icon')) ?>
      <select name="icon">
        <?php $curIc = $_POST['icon'] ?? $editing['icon']; foreach ($icons as $ic): ?>
          <option value="<?= e($ic) ?>" <?= $curIc === $ic ? 'selected' : '' ?>><?= e($ic) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('Sort order')) ?> <input type="number" name="sort" min="0" max="9999" value="<?= e((string)($_POST['sort'] ?? $editing['sort'])) ?>"></label>
    <div class="actions">
      <button><?= e(t('Save changes')) ?></button>
      <a class="btn secondary" href="admin_categories.php"><?= e(t('Cancel')) ?></a>
    </div>
  </form>
</section>
<?php endif; ?>

<details class="card"<?= $error && !$editing && $action === 'add' ? ' open' : '' ?>><summary><?= icon('plus') ?><?= e(t('Add category')) ?></summary>
  <form method="post" class="fields">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <label><?= e(t('English name')) ?> <input name="name_en" maxlength="100" required placeholder="e.g. Bakeries & Sweets" value="<?= e($addData['name_en']) ?>"></label>
    <label><?= e(t('Urdu name')) ?> <input name="name_ur" maxlength="100" dir="auto" placeholder="مثلاً بیکری اور مٹھائی" value="<?= e($addData['name_ur']) ?>"></label>
    <label><?= e(t('Key (optional, auto-generated from English name)')) ?> <input name="slug" maxlength="40" pattern="[a-zA-Z0-9_\- ]*" placeholder="e.g. bakery" value="<?= e($addData['slug']) ?>"></label>
    <label><?= e(t('Icon')) ?>
      <select name="icon">
        <?php foreach ($icons as $ic): ?><option value="<?= e($ic) ?>" <?= $addData['icon'] === $ic ? 'selected' : '' ?>><?= e($ic) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label><?= e(t('Sort order')) ?> <input type="number" name="sort" min="0" max="9999" value="<?= e($addData['sort']) ?>"></label>
    <div class="full"><button><?= e(t('Add category')) ?></button></div>
  </form>
</details>

<div class="table-wrap">
  <table class="queue">
    <tr>
      <th><?= e(t('Category')) ?></th>
      <th><?= e(t('Urdu name')) ?></th>
      <th><?= e(t('Key')) ?></th>
      <th><?= e(t('Listings')) ?></th>
      <th><?= e(t('Sort order')) ?></th>
      <th></th>
    </tr>
    <?php foreach ($cats as $slug => $c): ?>
    <tr>
      <td><span class="ic <?= e(category_class($slug)) ?>" style="vertical-align:middle;margin-inline-end:8px"><?= category_icon($slug) ?></span><strong><?= e($c['name_en']) ?></strong></td>
      <td dir="rtl"><?= e($c['name_ur']) ?></td>
      <td><code><?= e($slug) ?></code></td>
      <td><?= (int)($counts[$slug] ?? 0) ?></td>
      <td><?= (int)$c['sort'] ?></td>
      <td class="actions">
        <a class="btn secondary sm" href="admin_categories.php?edit=<?= e(rawurlencode($slug)) ?>#edit"><?= e(t('Edit')) ?></a>
        <?php if ($slug !== 'other'): ?>
          <form method="post" class="inline" onsubmit="return confirm('<?= e(t('Delete this category? Any listings in it will be moved to Other.')) ?>')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="slug" value="<?= e($slug) ?>">
            <button class="secondary sm"><?= e(t('Delete')) ?></button>
          </form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<h2 class="lab"><?= e(t('Helpers who check businesses')) ?> <a href="check.php"><?= e(t('Businesses to check')) ?></a></h2>
<div class="sheet">
  <?php foreach (listing_helpers() as $h): ?><div class="line"><div><b dir="auto"><?= e($h['name']) ?></b><small><bdi><?= e($h['email']) ?></bdi> · <?= e($h['last_at'] ? t('Checked: {n}, last on {date}', ['n' => (int)$h['checked'], 'date' => fmt_date(substr($h['last_at'], 0, 10))]) : t('nothing entered yet')) ?></small></div>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="helper_remove"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><button class="secondary sm" aria-label="<?= e(t('Remove {name}', ['name' => $h['name']])) ?>"><?= e(t('Remove')) ?></button></form></div><?php endforeach; ?>
  <div class="line"><form method="post" class="add-helper"><?= csrf_field() ?><input type="hidden" name="action" value="helper_add"><input type="email" name="email" required dir="ltr" placeholder="<?= e(t('Email of their Apna Dera account')) ?>" aria-label="<?= e(t('Email of their Apna Dera account')) ?>" value="<?= e((string)($_POST['email'] ?? '')) ?>"><button><?= e(t('Add helper')) ?></button></form></div>
</div>
<p class="muted"><?= e(t('A helper fills in details, hours and address of businesses without an owner. They are public at once. A phone number waits for you in the review queue.')) ?></p>
<?php layout_footer();
