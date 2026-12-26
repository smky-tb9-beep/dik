<?php
// Admin: how fresh the rates are, who may enter them, who entered what, and the items (?item= one, ?item=new).
require __DIR__ . '/../src/app.php';
$me = require_admin();
$error = null;
$edit = $_GET['item'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        switch ($_POST['action'] ?? '') {
            case 'add': mandi_helper_add((string)($_POST['email'] ?? '')); flash(t('Helper added. They see "Enter rates" in My account.')); break;
            case 'remove': mandi_helper_remove((int)($_POST['id'] ?? 0)); flash(t('Removed. Their earlier prices stay.')); break;
            case 'item':
                $edit = ($_POST['id'] ?? '') === 'new' ? 'new' : (string)(int)($_POST['id'] ?? 0);
                mandi_item_save($edit === 'new' ? null : (int)$edit, $_POST);
                flash(t('Saved.'));
                break;
        }
        redirect('admin_mandi.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
if ($edit !== null) {
    $i = $edit === 'new' ? ['grp' => 'veg', 'sort' => 500] : mandi_item((int)$edit);
    layout_header(t($edit === 'new' ? 'Add item' : 'Edit item'));
    echo admin_tabs('admin_mandi.php'), '<h1>', e(t($edit === 'new' ? 'Add item' : 'Edit item')), '</h1><p><a href="admin_mandi.php">', e(t('Back to Mandi')), '</a></p>';
    if (!$i) echo '<p class="error" role="alert">' . e(t('Not found.')) . '</p>';
    else {
        $v = $_POST ?: $i;
        $box = function (string $name, string $label, int $max, string $attrs = '') use ($v): string {
            return '<label>' . e($label) . ' <input name="' . $name . '" maxlength="' . $max . '"' . $attrs . ' value="' . e((string)($v[$name] ?? '')) . '"></label>';
        };
        $groups = array_combine(MANDI_GROUPS, array_map('mandi_group_name', MANDI_GROUPS));
        echo '<form class="fm" method="post">', form_error($error), csrf_field(), '<input type="hidden" name="action" value="item"><input type="hidden" name="id" value="', e((string)$edit), '">',
            form_part(t('Item'), t('Lehar finds it by both names.'), $box('name_en', t('Name in English'), 60, ' required dir="ltr"') . $box('name_ur', t('Name in Urdu'), 60, ' required dir="rtl" lang="ur"')
                . '<label>' . e(t('Group')) . ' <select name="grp">' . options($groups, (string)$v['grp']) . '</select></label>'
                . '<label>' . e(t('Place in its group (small numbers first)')) . ' <input type="number" name="sort" min="0" max="9999" dir="ltr" value="' . e((string)$v['sort']) . '"></label>'),
            form_part(t('Units'), t('For example kg, dozen or 40 kg. Leave a list empty if the item is not on it.'), $box('unit_en', t('Shop unit in English'), 20, ' dir="ltr"') . $box('unit_ur', t('Shop unit in Urdu'), 20, ' dir="rtl" lang="ur"')
                . $box('whole_unit_en', t('Sabzi Mandi unit in English'), 20, ' dir="ltr"') . $box('whole_unit_ur', t('Sabzi Mandi unit in Urdu'), 20, ' dir="rtl" lang="ur"')
                . ($error instanceof FieldException && $error->field === 'unit_sure' ? '<label class="full tick"><input type="checkbox" name="unit_sure" value="1"> ' . e(t('Delete the older prices of this item on that list')) . '</label>' : '')),
            form_part(t('Show or hide'), t('A hidden item keeps its prices.'), '<label class="full tick"><input type="checkbox" name="hidden" value="1"' . (empty($v['hidden']) ? '' : ' checked') . '> ' . e(t('Hide this item')) . '</label>'),
            '<div class="save"><button>', e(t('Save')), '</button></div></form>';
    }
    layout_footer();
    exit;
}
$fresh = [];
foreach (array_keys(MANDI_LISTS) as $l) $fresh[] = mandi_list_name($l) . ': ' . (($x = mandi_list($l)) ? mandi_when($x['date']) : t('no prices yet'));
$button = function (string $action, int $id, string $label, string $aria): string {
    return '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '"><button class="secondary sm" aria-label="' . e($aria) . '">' . e($label) . '</button></form>';
};
layout_header(t('Mandi rates'));
echo admin_tabs('admin_mandi.php');
?>
<div class="mandi">
<header class="ph"><div><h1><?= e(t('Mandi rates')) ?></h1><p><?= e(implode(' · ', $fresh)) ?></p></div><div class="phb"><a class="btn secondary" href="mandi.php"><?= e(t('View public page')) ?></a><a class="btn" href="post_rates.php"><?= e(t('Enter rates')) ?></a></div></header>
<h2 class="lab"><?= e(t('Helpers')) ?></h2>
<div class="sheet">
  <?php foreach (mandi_helpers() as $h): ?><div class="line"><div><b dir="auto"><?= e($h['name']) ?></b><small><bdi><?= e($h['email']) ?></bdi> · <?= e($h['last_day'] ? t('last entered for {date}', ['date' => fmt_date($h['last_day'])]) : t('nothing entered yet')) ?></small></div><?= $button('remove', (int)$h['id'], t('Remove'), t('Remove {name}', ['name' => $h['name']])) ?></div><?php endforeach; ?>
  <div class="line"><form method="post" class="find"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="email" name="email" required dir="ltr" placeholder="<?= e(t('Email of their Apna Dera account')) ?>" aria-label="<?= e(t('Email of their Apna Dera account')) ?>" value="<?= e((string)($_POST['email'] ?? '')) ?>"><button><?= e(t('Add helper')) ?></button></form></div>
</div>
<?= form_error($error) ?>
<p class="muted"><?= e(t('A helper enters today\'s prices only. They are public at once.')) ?></p>
<h2 class="lab"><?= e(t('Latest entries')) ?></h2>
<div class="sheet">
  <?php foreach ($entries = mandi_entries() as $r): ?><div class="line"><div><b><?= e(mandi_list_name($r['list'])) ?>, <?= e(fmt_date($r['rate_date'])) ?></b><small><?= e(t('Prices: {n}', ['n' => $r['n']])) ?> · <?= e((int)$r['saved_by'] === (int)$me['id'] ? t('by you') : ($r['name'] !== null ? t('by {name}', ['name' => $r['name']]) : t('name not saved'))) ?><?php if ($r['photo']): ?> · <a href="photo.php?f=<?= e($r['photo']) ?>" target="_blank"><?= e(t('photo of the list')) ?></a><?php endif; ?></small></div>
    <a class="act" href="post_rates.php?<?= e(http_build_query(['list' => $r['list'], 'date' => $r['rate_date']])) ?>"><?= e(t('Correct')) ?></a></div><?php endforeach; ?>
  <?php if (!$entries): ?><div class="line"><div><small><?= e(t('Rates have not been added yet.')) ?></small></div></div><?php endif; ?>
</div>
<h2 class="lab"><?= e(t('Items')) ?> <a href="admin_mandi.php?item=new"><?= e(t('Add item')) ?></a></h2>
<div class="sheet">
  <?php foreach (mandi_items() as $i): ?><div class="line"><div><b><?= e($i['name_en']) ?> · <bdi lang="ur"><?= e($i['name_ur']) ?></bdi></b><small><?= e(mandi_group_name($i['grp'])) ?> · <?= e(t('shop:')) ?> <bdi><?= e(mandi_unit($i) ?: t('not listed')) ?></bdi> · <?= e(t('mandi:')) ?> <bdi><?= e(mandi_unit($i, 'whole') ?: t('not listed')) ?></bdi></small></div>
    <?= $i['hidden'] ? status_dot('off', t('Hidden')) : '' ?><a class="act" href="admin_mandi.php?item=<?= (int)$i['id'] ?>" aria-label="<?= e(t('Edit {name}', ['name' => mandi_name($i)])) ?>"><?= e(t('Edit')) ?></a></div><?php endforeach; ?>
</div>
</div>
<?php layout_footer();
