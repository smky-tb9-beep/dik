<?php
// Admin: when each Islamic month began, the public holidays (?holiday=one or new, ?usual=year), and prayer minutes.
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
$action = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    try {
        flash(calendar_admin($_POST));
        redirect('admin_prayer.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$today = date('Y-m-d');
$back = '<p><a href="admin_prayer.php">' . e(t('Back to Prayer & calendar')) . '</a></p>';
$edit = $action === 'holiday' ? ($_POST['id'] ?? '') : ($_GET['holiday'] ?? null);
if ($edit !== null) {
    $q = db()->prepare('SELECT * FROM public_holidays WHERE id = ?');
    $q->execute([(int)$edit]);
    $h = $edit === 'new' ? ['starts_on' => '', 'ends_on' => ''] : $q->fetch();
    $title = t($edit === 'new' ? 'Add holiday' : 'Edit holiday');
    layout_header($title);
    echo admin_tabs('admin_prayer.php'), '<h1>', e($title), '</h1>', $back;
    if (!$h) echo '<p class="error" role="alert">' . e(t('Not found.')) . '</p>';
    else {
        $v = $action === 'holiday' ? $_POST : $h;
        $box = function (string $name, string $label, string $attrs) use ($v): string {
            return '<label>' . e($label) . ' <input name="' . $name . '" ' . $attrs . ' value="' . e((string)($v[$name] ?? '')) . '"></label>';
        };
        echo '<form class="fm" method="post">', form_error($error), csrf_field(), '<input type="hidden" name="action" value="holiday"><input type="hidden" name="id" value="', e((string)$edit), '">',
            form_part(t('Name'), t('Shown on the calendar, in the app and by Lehar.'), $box('name_en', t('Name in English'), 'maxlength="80" required dir="ltr"') . $box('name_ur', t('Name in Urdu'), 'maxlength="80" required dir="rtl" lang="ur"')),
            form_part(t('Days off'), t('Leave the last day empty for a holiday of one day.'), $box('starts_on', t('First day'), 'type="date" required dir="ltr"') . $box('ends_on', t('Last day'), 'type="date" dir="ltr"')),
            '<div class="save"><button>', e(t('Save')), '</button></div></form>';
        if ($edit !== 'new') echo '<form method="post" class="inline">', csrf_field(), '<input type="hidden" name="action" value="holiday_delete"><input type="hidden" name="id" value="', (int)$edit, '"><button class="secondary danger">', e(t('Delete this holiday')), '</button></form>';
    }
    layout_footer();
    return;
}
$year = (int)($_GET['usual'] ?? 0);
if ($year >= 2020 && $year <= 2099) {
    $title = t('Usual holidays in {year}', ['year' => $year]);
    layout_header($title);
    echo admin_tabs('admin_prayer.php'), '<h1>', e($title), '</h1>', $back, '<form class="fm" method="post">', csrf_field(), '<input type="hidden" name="action" value="usual"><input type="hidden" name="year" value="', $year, '">';
    $ticks = '';
    foreach (holidays_usual($year) as $h) $ticks .= '<label class="full tick"><input type="checkbox" name="u_' . substr($h['starts_on'], 5) . '" value="1"' . ($h['have'] ? ' checked disabled' : '') . '> ' . e(holiday_name($h) . ' · ' . fmt_date($h['starts_on'])) . ($h['have'] ? ' <small class="muted">' . e(t('already in the list')) . '</small>' : '') . '</label>';
    echo form_part(t('Tick the days off'), t('Check the government list first: it can change from year to year.'), $ticks), '<div class="save"><button>', e(t('Add ticked days')), '</button></div></form>';
    layout_footer();
    return;
}
$ask = hijri_question($today);
$months = array_reverse(array_slice(hijri_rows(), -4, null, true), true);
$list = holidays_between(date('Y-01-01'), date('Y-12-31', strtotime('+1 year')));
$all = prayer_all();
$weekday = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')];
$short = function (string $ymd) use ($weekday): string { return $weekday[(int)date('N', strtotime($ymd)) - 1] . ' ' . fmt_date($ymd); };
layout_header(t('Prayer & calendar'));
echo admin_tabs('admin_prayer.php');
?>
<div class="mandi">
<header class="ph"><div><h1><?= e(t('Prayer & calendar')) ?></h1><p><?= e(t('Today shows as {date}', ['date' => hijri_format(hijri_from_date($today))])) ?></p></div><a class="btn secondary" href="calendar.php"><?= e(t('View public page')) ?></a></header>
<h2 class="lab"><?= e(t('Islamic months')) ?></h2>
<?php if ($action === 'month') echo form_error($error); ?>
<div class="sheet">
  <?php if ($ask): $name = hijri_month_name($ask['hm']) . ' ' . $ask['hy']; ?>
  <form method="post" class="line ask-month"><?= csrf_field() ?><input type="hidden" name="action" value="month"><input type="hidden" name="hy" value="<?= $ask['hy'] ?>"><input type="hidden" name="hm" value="<?= $ask['hm'] ?>">
    <div><b><?= e(t('When does {month} start?', ['month' => $name])) ?></b><small><?= e(t('Answer after the Ruet-e-Hilal announcement. Later dates move with it.')) ?></small></div>
    <span class="phb"><?php foreach ($ask['dates'] as $d): ?><button class="secondary" name="starts_on" value="<?= e($d) ?>"><?= e($short($d)) ?></button><?php endforeach; ?></span></form>
  <?php endif; ?>
  <?php foreach ($months as $i => $n): ?><div class="line"><div><b><?= e(hijri_month_name($i % 12 + 1) . ' ' . intdiv($i, 12)) ?></b><small><?= e(t('Began {date}', ['date' => $short(day_date($n))])) ?></small></div>
    <?php if ($i === array_key_first($months)): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="undo"><button class="secondary sm"><?= e(t('Undo')) ?></button></form><?php endif; ?></div><?php endforeach; ?>
  <?php if (!$ask && !$months): ?><div class="line"><div><small><?= e(t('Nothing confirmed yet.')) ?></small></div></div><?php endif; ?>
</div>
<h2 class="lab"><?= e(t('Public holidays')) ?> <span><a href="admin_prayer.php?usual=<?= date('Y') + (int)(date('n') > 10) ?>"><?= e(t('Add the usual fixed dates')) ?></a><a href="admin_prayer.php?holiday=new"><?= e(t('Add holiday')) ?></a></span></h2>
<div class="sheet">
  <?php foreach ($list as $h): ?><div class="line"><div><b><?= e($h['name_en']) ?> · <bdi lang="ur"><?= e($h['name_ur']) ?></bdi></b><small><?= e($short($h['starts_on']) . ($h['ends_on'] === $h['starts_on'] ? '' : ' – ' . $short($h['ends_on']))) ?></small></div>
    <a class="act" href="admin_prayer.php?holiday=<?= (int)$h['id'] ?>" aria-label="<?= e(t('Edit {name}', ['name' => holiday_name($h)])) ?>"><?= e(t('Edit')) ?></a></div><?php endforeach; ?>
  <?php if (!$list): ?><div class="line"><div><small><?= e(t('No holidays yet.')) ?></small></div></div><?php endif; ?>
</div>
<p class="muted"><?= e(t('Please check each date against the government list. Add Eid holidays when they are announced.')) ?></p>
</div>
<form method="post">
  <?= csrf_field() ?>
  <h2 class="lab"><?= e(t('Prayer time adjustments')) ?></h2>
  <p class="muted"><?= e(t('Minutes to add to the calculated time (-30 to 30), to match a local mosque or imambargah.')) ?> <?= e(t('Sehri and iftar use the Fajr and Maghrib minutes.')) ?></p>
  <?php if ($action === '' || $action === 'reset') echo form_error($error); ?>
  <div class="table-wrap"><table class="queue">
    <tr><th><?= e(t('Fiqh')) ?></th><?php foreach (PRAYERS as $p): ?><th><?= e(t($p)) ?></th><?php endforeach; ?></tr>
    <?php foreach ($all as $f => $times): ?>
    <tr>
      <th scope="row"><?= e(fiqh_label($f)) ?></th>
      <?php foreach (PRAYERS as $p): $adj = prayer_adjustment($f, $p); $name = prayer_adj_field($f, $p); ?>
      <td>
        <input class="adj" type="number" name="<?= e($name) ?>" min="-30" max="30" step="1" dir="ltr"
          value="<?= e($_POST[$name] ?? (string)$adj) ?>" aria-label="<?= e(t('{prayer} adjustment for {fiqh}', ['prayer' => t($p), 'fiqh' => fiqh_label($f)])) ?>">
        <?php if ($times): ?><small class="muted adj-time" dir="ltr"><?= e(prayer_shift($times[$p], -$adj)) ?><?= $adj ? ' → ' . e($times[$p]) : '' ?></small><?php endif; ?>
      </td>
      <?php endforeach; ?>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <p><button><?= e(t('Save')) ?></button> <button class="secondary" name="action" value="reset"><?= e(t('Reset to calculated')) ?></button></p>
</form>
<?php layout_footer();
