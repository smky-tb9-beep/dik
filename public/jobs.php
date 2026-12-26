<?php
require __DIR__ . '/../src/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { // buttons on My account and the job page
    $user = require_login();
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'remove': job_remove($id, $user); flash(t('Removed.')); break;
            case 'fill': job_fill($id, (int)$user['id']); flash(t('Marked as filled. It is no longer shown.')); break;
            case 'extend': job_extend($id, (int)$user['id'], (string)($_POST['expires_at'] ?? '')); flash(t('The last date is changed.')); break;
        }
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect(($_POST['from'] ?? '') === 'my' ? 'my.php' : 'jobs.php');
}
$f = array_intersect_key($_GET, array_flip(['q', 'type', 'area', 'time', 'tab']));
$page = max(1, (int)($_GET['page'] ?? 1));
$r = jobs_search($f, $page);
$pages = (int)ceil($r['total'] / 20);
$tab = $f['tab'] ?? '';
$url = function (array $over) use ($f): string { return e('jobs.php?' . http_build_query(array_filter($over + $f, 'strlen'))); };
$filtered = array_filter(array_diff_key($f, ['tab' => 1]), 'strlen');
$areas = job_areas();
layout_header(t('Jobs'), 'mid');
?>
<header class="ph"><div><h1><?= e(t('Jobs in D.I. Khan')) ?></h1><p role="status"><?= e($filtered ? t($r['total'] === 1 ? '{n} result' : '{n} results', ['n' => $r['total']]) : t('Local openings posted by shops, offices and families.')) ?></p></div><a class="btn" href="post_job.php"><?= icon('plus') ?><?= e(t('Post a job')) ?></a></header>
<form class="jf" method="get" role="search">
  <?php if ($tab !== ''): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
  <input type="search" name="q" maxlength="100" value="<?= e($f['q'] ?? '') ?>" placeholder="<?= e(t('Job, shop or office')) ?>" aria-label="<?= e(t('Search')) ?>">
  <select name="type" aria-label="<?= e(t('Type of work')) ?>"><?= options(job_types(), $f['type'] ?? '', t('All work')) ?></select>
  <select name="area" aria-label="<?= e(t('Area')) ?>"><?= options(array_combine($areas, $areas), $f['area'] ?? '', t('All areas')) ?></select>
  <select name="time" aria-label="<?= e(t('Job time')) ?>"><?= options(job_times(), $f['time'] ?? '', t('Any job time')) ?></select>
  <button><?= e(t('Search')) ?></button>
</form>
<nav class="seg" aria-label="<?= e(t('Filter')) ?>">
<?php foreach (['' => t('All'), 'government' => t('Government'), 'private' => t('Shops and private'), 'closing' => t('Closing this week')] as $k => $label): ?>
  <a href="<?= $url(['tab' => $k]) ?>"<?= $tab === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?><i><?= $r['counts'][$k ?: 'all'] ?></i></a>
<?php endforeach; ?>
</nav>
<?php if (!$r['items']): ?><div class="empty"><?= icon('briefcase') ?><p><?= e($filtered || $tab !== '' ? t('No live job matches that right now.') : t('No jobs posted right now.')) ?></p><?php if ($filtered || $tab !== ''): ?><a class="btn secondary" href="jobs.php"><?= e(t('See open jobs')) ?></a><?php endif; ?></div>
<?php else: ?><div class="sheet">
<?php foreach ($r['items'] as $j):
    [$left, $soon] = job_left($j);
    $n = count($j['posts']);
    $seats = array_sum(array_column($j['posts'], 'seats'));
    $meta = $n > 1 ? ['<strong>' . e(t('{n} posts', ['n' => $n])) . '</strong>'] : ($j['posts'][0]['pay'] ? ['<strong><bdi>' . e($j['posts'][0]['pay']) . '</bdi></strong>'] : []);
    if ($seats > 1) $meta[] = e(t('{n} needed', ['n' => $seats]));
    if (isset(job_times()[$j['job_time']])) $meta[] = e(job_times()[$j['job_time']]);
    $meta[] = '<bdi>' . e($j['area']) . '</bdi>'; ?>
<a class="job" href="job.php?id=<?= (int)$j['id'] ?>"><span class="ic <?= $j['kind'] === 'government' ? 'green' : 'blue' ?>"><?= icon($j['kind'] === 'government' ? 'landmark' : 'briefcase') ?></span>
  <span class="t"><b dir="auto"><?= e($j['title']) ?></b><span class="by"><bdi><?= e($j['employer']) ?></bdi><?= job_badge($j) ?><?php if ($j['sponsored']): ?> <span class="tag"><?= e(t('Sponsored')) ?></span><?php endif; ?></span>
    <span class="meta"><span><?= implode('</span><span>', $meta) ?></span><span class="<?= $soon ? 'soon' : 'until' ?>"><?= e($left) ?></span></span></span>
  <span class="end<?= $soon ? ' soon' : '' ?>"><?= e($left) ?></span></a>
<?php endforeach; ?>
</div><?php endif; ?>
<?php if ($pages > 1): ?><nav class="pager" aria-label="<?= e(t('Pages')) ?>">
  <?php if ($page > 1): ?><a class="btn secondary sm" href="<?= $url(['page' => $page - 1]) ?>"><?= e(t('Previous')) ?></a><?php endif; ?>
  <span class="muted"><?= e(t('Page {p} of {n}', ['p' => $page, 'n' => $pages])) ?></span>
  <?php if ($page < $pages): ?><a class="btn secondary sm" href="<?= $url(['page' => $page + 1]) ?>"><?= e(t('Next')) ?></a><?php endif; ?>
</nav><?php endif; ?>
<?php layout_footer();
