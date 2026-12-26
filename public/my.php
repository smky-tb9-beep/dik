<?php
// My account: roles, businesses, claims, jobs and notices, each with the result of its review.
require __DIR__ . '/../src/app.php';
$user = require_login();
$uid = (int)$user['id'];
$mine = listings_owned_by($uid);
$claims = claims_open($uid);
$donor = donor_get($uid);
$posts = [];
foreach (['jobs' => ['briefcase', 'blue', t('Job')], 'notices' => ['megaphone', 'amber', t('Notice')]] as $page => $look) {
    foreach ($page === 'jobs' ? jobs_attach(posts_by_user($page, $uid)) : posts_by_user($page, $uid) as $p) $posts[] = $p + ['page' => $page, 'look' => $look];
}
usort($posts, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
$stats = listing_stats(array_column($mine, 'id'));
$demand = $mine ? assistant_demand()['category'] : [];
$max = date('Y-m-d', strtotime('+60 days')); // the latest last date of a job
$count = array_count_values(array_column($mine, 'status'));
$waiting = ($count['pending'] ?? 0) + count(array_filter($claims, function ($c) { return $c['status'] === 'pending'; }));
$reason = function (array $row): string { return $row['status'] === 'rejected' && $row['reject_reason'] ? '<p class="reason">' . e(t('Reason:')) . ' <span dir="auto">' . e(t($row['reject_reason'])) . '</span></p>' : ''; };
layout_header(t('My account'), 'mid');
?>
<header class="me"><span class="avatar xl" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
  <div><h1 dir="auto"><?= e($user['name']) ?></h1><p><bdi><?= e($user['area']) ?></bdi><?php if ($user['phone']): ?> · <span dir="ltr"><?= e($user['phone']) ?></span><?php endif; ?></p></div>
  <a class="btn secondary" href="account.php"><?= e(t('Edit details')) ?></a></header>
<?php if (!$user['phone']): ?><p class="claim"><?= e(t('Add your phone number first. Only our team sees it, to check what you send.')) ?> <a href="account.php"><?= e(t('Add phone number')) ?></a></p><?php endif; ?>
<div class="acc">
<div>
  <h2 class="lab"><?= e(t('My businesses')) ?> <a href="add.php"><?= e(t('Add business')) ?></a></h2>
  <?php if (!$mine && !$claims): ?><div class="empty"><?= icon('store') ?><p><?= e(t('You have no businesses yet.')) ?></p><a class="btn secondary" href="directory.php"><?= e(t('Find yours in the directory and claim it')) ?></a></div><?php endif; ?>
  <?php foreach ($mine as $b): $live = $b['status'] === 'approved'; ?>
  <article class="biz">
    <header><span class="ic <?= category_class($b['category']) ?>"><?= category_icon($b['category']) ?></span><div><h3 dir="auto"><?= e($b['name']) ?></h3><small><?= e(category_label($b['category'])) ?></small></div><?= status_own($b) ?></header>
    <?= $reason($b) ?>
    <?php if ($live): $st = $stats[$b['id']]; ?>
    <dl class="nums">
      <div><dt><?= e(t('Button taps this month')) ?></dt><dd><?= $st['now'][0] ?><small><?= e(t('Last month: {n}', ['n' => $st['last'][0]])) ?></small></dd></div>
      <div><dt><?= e(t('Shown by Lehar this month')) ?></dt><dd><?= $st['now'][1] ?><small><?= e(t('Last month: {n}', ['n' => $st['last'][1]])) ?></small></dd></div>
      <div><dt><?= e(t('Questions about {category}', ['category' => category_label($b['category'])])) ?></dt><dd><?= (int)($demand[$b['category']] ?? 0) ?><small><?= e(t('Last 30 days')) ?></small></dd></div>
    </dl>
    <?php endif; ?>
    <footer><a class="btn sm" href="business_edit.php?id=<?= (int)$b['id'] ?>"><?= e($b['status'] === 'rejected' ? t('Fix and resend') : t('Edit business')) ?></a>
      <?php if ($live): ?><a class="btn secondary sm" href="business.php?id=<?= (int)$b['id'] ?>"><?= e(t('View public page')) ?></a><a class="btn secondary sm" href="post_job.php?shop=<?= (int)$b['id'] ?>"><?= e(t('Post a job')) ?></a><?php endif; ?></footer>
  </article>
  <?php endforeach; ?>
  <?php if ($claims): ?><h2 class="lab"><?= e(t('My claims')) ?></h2><div class="sheet"><?php foreach ($claims as $c): ?>
    <div class="line"><span class="ic <?= category_class($c['category']) ?>"><?= category_icon($c['category']) ?></span><div><b dir="auto"><?= e($c['business_name']) ?></b>
      <?php if ($c['status'] === 'rejected' && $c['owner_id'] !== null): ?><p class="reason"><?= e(t('This business already has an owner.')) ?></p>
      <?php elseif ($c['status'] === 'rejected'): ?><?= $reason($c) ?><p class="reason"><a href="claim.php?id=<?= (int)$c['business_id'] ?>"><?= e(t('Fix and resend')) ?></a></p><?php endif; ?></div><?= status_own($c) ?></div>
  <?php endforeach; ?></div><?php endif; ?>

  <h2 class="lab"><?= e(t('My jobs and notices')) ?><?php if ($posts): ?> <span><a href="post_job.php"><?= e(t('Post a job')) ?></a> <a href="post_notice.php"><?= e(t('Post a notice')) ?></a></span><?php endif; ?></h2>
  <?php if (!$posts): ?><div class="empty"><?= icon('megaphone') ?><p><?= e(t('Nothing posted yet.')) ?></p><a class="btn secondary" href="post_job.php"><?= e(t('Post a job')) ?></a> <a class="btn secondary" href="post_notice.php"><?= e(t('Post a notice')) ?></a></div>
  <?php else: ?><div class="sheet"><?php foreach ($posts as $p): $open = in_array($p['status'], ['pending', 'rejected'], true); ?>
    <div class="line"><span class="ic <?= $p['look'][1] ?>"><?= icon($p['look'][0]) ?></span><div><b dir="auto"><?= $p['page'] === 'jobs' && job_live($p) ? '<a href="job.php?id=' . (int)$p['id'] . '">' . e($p['title']) . '</a>' : e($p['title']) ?></b><small><?= e($p['look'][2]) ?> · <?= e(t('Show until')) ?> <?= e(fmt_date($p['expires_at'])) ?></small><?= $reason($p) ?>
      <?php if ($open): ?><p class="reason"><a href="post_<?= rtrim($p['page'], 's') ?>.php?edit=<?= (int)$p['id'] ?>"><?= e($p['status'] === 'rejected' ? t('Fix and resend') : t('Edit')) ?></a></p>
      <?php elseif ($p['page'] === 'jobs' && job_closed($p)): ?><p class="reason"><a href="post_job.php?copy=<?= (int)$p['id'] ?>"><?= e(t('Post again')) ?></a></p>
      <?php elseif ($p['status'] === 'approved' && $p['expires_at'] >= date('Y-m-d')): ?><div class="acts"><?php if ($p['page'] === 'jobs'): ?>
        <form method="post" action="jobs.php" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="fill"><input type="hidden" name="from" value="my"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="secondary sm"><?= e(t('Mark as filled')) ?></button></form>
        <?php if ($p['expires_at'] < $max): ?><details class="ext"><summary class="btn secondary sm"><?= e(t('Extend')) ?></summary><form method="post" action="jobs.php"><?= csrf_field() ?><input type="hidden" name="action" value="extend"><input type="hidden" name="from" value="my"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
          <label><?= e(t('New last date')) ?> <input type="date" name="expires_at" required min="<?= date('Y-m-d', strtotime($p['expires_at'] . ' +1 day')) ?>" max="<?= $max ?>" value="<?= $max ?>"></label><button class="sm"><?= e(t('Save')) ?></button></form></details><?php endif; ?><?php endif; ?>
      <form method="post" action="<?= $p['page'] ?>.php" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="from" value="my"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="secondary sm"><?= e(t('Take down')) ?></button></form></div><?php endif; ?></div><?= status_own($p) ?></div>
  <?php endforeach; ?></div><?php endif; ?>
</div>
<aside>
  <h2 class="lab"><?= e(t('My roles')) ?></h2>
  <div class="sheet">
    <div class="line"><?= icon('store') ?><div><b><?= e(t('Business owner')) ?></b><small><?= e(!empty($count['approved']) ? t('Approved shops: {n}', ['n' => $count['approved']]) : t('Each shop needs our approval')) ?></small></div>
      <?= !empty($count['approved']) ? status_dot('on', t('Approved')) : ($waiting ? status_dot('wait', t('Waiting for review')) : '<a class="act" href="add.php">' . e(t('Add business')) . '</a>') ?></div>
    <div class="line"><?= icon('droplet') ?><div><b><?= e(t('Blood donor')) ?></b><small><?= $donor ? '<span dir="ltr">' . e($donor['blood_group']) . '</span> · <a href="donor_edit.php">' . e($donor['status'] === 'rejected' ? t('Fix and resend') : t('Edit')) . '</a>' : e(t('Our team checks every donor')) ?></small><?= $donor ? $reason($donor) : '' ?></div>
      <?= !$donor ? '<a class="act" href="donor_edit.php">' . e(t('Become a donor')) . '</a>' : ($donor['hidden'] ? status_dot('off', t('Hidden by our team')) : ($donor['status'] === 'approved' ? status_dot('on', t('Approved')) : status_own($donor))) ?></div>
    <div class="line"><?= icon('briefcase') ?><div><b><?= e(t('Hiring')) ?></b><small><?= e(t('Our team checks every job')) ?></small></div><a class="act" href="post_job.php"><?= e(t('Post a job')) ?></a></div>
  </div>
</aside>
</div>
<?php layout_footer();
