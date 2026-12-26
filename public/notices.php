<?php
// Notice board: search, filters, and what a poster does with a live notice (from My account).
require __DIR__ . '/../src/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = require_login();
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'remove': notice_remove($id, $user); flash(t('Removed.')); break;
            case 'solve': notice_solve($id, (int)$user['id']); flash(t('Marked as solved.')); break;
            case 'extend': notice_extend($id, (int)$user['id'], $_POST); flash(t('The last date is changed.')); break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect(($_POST['from'] ?? '') === 'my' ? 'my.php' : 'notices.php');
}
$f = array_intersect_key($_GET, array_flip(['q', 'type', 'area', 'tab']));
$page = max(1, (int)($_GET['page'] ?? 1));
$r = notices_search($f, $page);
$pages = (int)ceil($r['total'] / 20);
$tab = $f['tab'] ?? '';
$url = function (array $over) use ($f): string { return e('notices.php?' . http_build_query(array_filter($over + $f, 'strlen'))); };
$filtered = array_filter(array_diff_key($f, ['tab' => 1]), 'strlen');
$areas = notice_areas();
$tabs = ['' => t('All'), 'soon' => t('Today and tomorrow'), 'official' => t('Official'), 'lost' => t('Lost and found')] + ($tab === 'important' ? ['important' => t('Important')] : []);
layout_header(t('Notice board'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Notice board')) ?></h1><p role="status"><?= e($filtered ? t($r['total'] === 1 ? '{n} result' : '{n} results', ['n' => $r['total']]) : t('Power cuts, road closures, events, lost and found.')) ?></p></div><a class="btn" href="post_notice.php"><?= icon('plus') ?><?= e(t('Post a notice')) ?></a></header>
<form class="jf three" method="get" role="search">
  <?php if ($tab !== ''): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
  <input type="search" name="q" maxlength="100" value="<?= e($f['q'] ?? '') ?>" placeholder="<?= e(t('Search notices')) ?>" aria-label="<?= e(t('Search')) ?>">
  <select name="type" aria-label="<?= e(t('Type of notice')) ?>"><?= options(notice_types(), $f['type'] ?? '', t('All types')) ?></select>
  <select name="area" aria-label="<?= e(t('Area')) ?>"><?= options(array_combine($areas, $areas), $f['area'] ?? '', t('All areas')) ?></select>
  <button><?= e(t('Search')) ?></button>
</form>
<nav class="seg" aria-label="<?= e(t('Filter')) ?>">
<?php foreach ($tabs as $k => $label): ?>
  <a href="<?= $url(['tab' => $k]) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?><i><?= $r['counts'][$k ?: 'all'] ?></i></a>
<?php endforeach; ?>
</nav>
<?php if (!$r['items']): ?><div class="empty"><?= icon('megaphone') ?><p><?= e($filtered || $tab !== '' ? t('No live notice matches that right now.') : t('No notices right now.')) ?></p><?php if ($filtered || $tab !== ''): ?><a class="btn secondary" href="notices.php"><?= e(t('See all notices')) ?></a><?php endif; ?></div>
<?php else: ?><div class="sheet">
<?php foreach ($r['items'] as $n): [$ic, $color] = notice_look($n['type']); ?>
<a class="job" href="notice.php?id=<?= (int)$n['id'] ?>"><span class="ic <?= $color ?>"><?= icon($ic) ?></span>
  <span class="t"><b dir="auto"><?= e($n['title']) ?></b><span class="by"><?= e(notice_kind($n)) ?><?= notice_badge($n) . notice_important($n) ?><?php if ($n['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></span>
    <span class="meta"><span><?= e(notice_when($n)) ?></span><?php if ($n['area']): ?><span><bdi><?= e($n['area']) ?></bdi></span><?php endif; ?><?php if ($n['photos']): ?><span><?= e(t('Has a picture')) ?></span><?php endif; ?></span></span></a>
<?php endforeach; ?>
</div><?php endif; ?>
<?php if ($pages > 1): ?><nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="<?= $url(['page' => $page - 1]) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="<?= $url(['page' => $page + 1]) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</nav><?php endif; ?>
<?php layout_footer();
