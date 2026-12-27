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
    foreach ($page === 'jobs' ? jobs_attach(posts_by_user($page, $uid)) : notices_attach(posts_by_user($page, $uid)) as $p) $posts[] = $p + ['page' => $page, 'look' => $page === 'jobs' ? $look : notice_look($p['type'])];
}
usort($posts, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
$asks = posts_by_user('blood_requests', $uid);
$help = blood_for_donor($user);
$donorState = $donor ? donor_state($donor) : '';
$maxNeed = date('Y-m-d\TH:i', strtotime('+' . BLOOD_MAX_DAYS . ' days'));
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
<?php if ($donorState === 'ask'): ?><div class="sheet chk"><p><b><?= e(t('Can you still give blood?')) ?></b><small><?= e(t('You last told us 6 months ago. Your name is hidden until you answer.')) ?></small></p>
  <form method="post" action="donor_edit.php"><?= csrf_field() ?><button name="action" value="yes"><?= e(t('Yes, I can')) ?></button><button class="secondary" name="action" value="no"><?= e(t('Not now')) ?></button></form></div><?php endif; ?>
<?php if ($help): ?><h2 class="lab"><?= e(t('Blood needed that you can help with')) ?></h2><?= blood_rows($help) ?><?php endif; ?>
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
  <?php else: ?><div class="sheet"><?php foreach ($posts as $p):
      $job = $p['page'] === 'jobs';
      $one = $job ? 'job' : 'notice';
      $live = $job ? job_live($p) : notice_live($p);
      $hidden = function (string $action) use ($p): string { return csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="from" value="my"><input type="hidden" name="id" value="' . (int)$p['id'] . '">'; };
      $ends = $job ? 'expires_at' : notice_extends($p); ?>
    <div class="line"><span class="ic <?= $p['look'][1] ?>"><?= icon($p['look'][0]) ?></span><div><b dir="auto"><?= $live ? '<a href="' . $one . '.php?id=' . (int)$p['id'] . '">' . e($p['title']) . '</a>' : e($p['title']) ?></b><small><?= e($job ? $p['look'][2] : notice_kind($p)) ?> · <?= e($job ? t('Show until') . ' ' . fmt_date($p['expires_at']) : notice_when($p)) ?></small><?= $reason($p) ?>
      <?php if (in_array($p['status'], ['pending', 'rejected'], true)): ?><p class="reason"><a href="post_<?= $one ?>.php?edit=<?= (int)$p['id'] ?>"><?= e($p['status'] === 'rejected' ? t('Fix and resend') : t('Edit')) ?></a></p>
      <?php elseif ($job ? job_closed($p) : notice_closed($p)): ?><p class="reason"><a href="post_<?= $one ?>.php?copy=<?= (int)$p['id'] ?>"><?= e(t('Post again')) ?></a></p>
      <?php elseif ($live): ?><div class="acts">
        <?php if ($job || $p['type'] === 'lost'): ?><form method="post" action="<?= $p['page'] ?>.php" class="inline"><?= $hidden($job ? 'fill' : 'solve') ?><button class="secondary sm"><?= e($job ? t('Mark as filled') : t('Found / solved')) ?></button></form><?php endif; ?>
        <?php if ($ends && $p['expires_at'] < $max): $time = $ends === 'ends_at'; $was = strtotime($p[$ends]); ?><details class="ext"><summary class="btn secondary sm"><?= e(t('Extend')) ?></summary><form method="post" action="<?= $p['page'] ?>.php"><?= $hidden('extend') ?>
          <label><?= e($time ? t('New end time') : t('New last date')) ?> <?php if ($time): ?><input type="datetime-local" name="ends_at" required min="<?= date('Y-m-d\TH:i', $was + 60) ?>" max="<?= $max ?>T23:59" value="<?= date('Y-m-d\TH:i', $was + 3600) ?>"><?php else: ?><input type="date" name="expires_at" required min="<?= date('Y-m-d', $was + 86400) ?>" max="<?= $max ?>" value="<?= $max ?>"><?php endif; ?></label><button class="sm"><?= e(t('Save')) ?></button></form></details><?php endif; ?>
        <form method="post" action="<?= $p['page'] ?>.php" class="inline"><?= $hidden('remove') ?><button class="secondary sm"><?= e(t('Take down')) ?></button></form></div><?php endif; ?></div><?= status_own($p) ?></div>
  <?php endforeach; ?></div><?php endif; ?>

  <?php if ($asks): ?><h2 class="lab"><?= e(t('My blood requests')) ?> <a href="post_blood.php"><?= e(t('Ask for blood')) ?></a></h2>
  <div class="sheet"><?php foreach ($asks as $r):
      $id = (int)$r['id'];
      $live = blood_live($r);
      $hidden = function (string $action) use ($id): string { return csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="from" value="my"><input type="hidden" name="id" value="' . $id . '">'; }; ?>
    <div class="line"><strong dir="ltr" class="blood"><?= e($r['blood_group']) ?></strong><div><b><?= $live ? '<a href="blood.php?id=' . $id . '">' . e(blood_title($r)) . '</a>' : e(blood_title($r)) ?></b><small><?= e(blood_when($r)) ?></small><?= $reason($r) ?>
      <?php if (blood_closed($r)): ?><p class="reason"><a href="post_blood.php?copy=<?= $id ?>"><?= e(t('Ask again')) ?></a></p>
      <?php elseif (!$live): ?><div class="acts"><a class="btn secondary sm" href="post_blood.php?edit=<?= $id ?>"><?= e($r['status'] === 'rejected' ? t('Fix and resend') : t('Edit')) ?></a><?php if ($r['status'] === 'pending'): ?><form method="post" action="blood.php" class="inline"><?= $hidden('remove') ?><button class="secondary sm"><?= e(t('Take down')) ?></button></form><?php endif; ?></div>
      <?php else: $was = strtotime($r['needed_at']); ?><div class="acts"><form method="post" action="blood.php" class="inline"><?= $hidden('found') ?><button class="secondary sm"><?= e(t('Blood found')) ?></button></form>
        <?php if (date('Y-m-d\TH:i', $was + 60) < $maxNeed): ?><details class="ext"><summary class="btn secondary sm"><?= e(t('Extend')) ?></summary><form method="post" action="blood.php"><?= $hidden('extend') ?><label><?= e(t('New end time')) ?> <input type="datetime-local" name="needed_at" required min="<?= date('Y-m-d\TH:i', $was + 60) ?>" max="<?= $maxNeed ?>" value="<?= min($maxNeed, date('Y-m-d\TH:i', $was + 86400)) ?>"></label><button class="sm"><?= e(t('Save')) ?></button></form></details><?php endif; ?>
        <form method="post" action="blood.php" class="inline"><?= $hidden('remove') ?><button class="secondary sm"><?= e(t('Take down')) ?></button></form></div><?php endif; ?></div><?= in_array($r['status'], ['pending', 'approved'], true) && blood_ended($r) ? status_dot('off', t('Expired')) : status_own($r) ?></div>
  <?php endforeach; ?></div><?php endif; ?>
</div>
<aside>
  <h2 class="lab"><?= e(t('My roles')) ?></h2>
  <div class="sheet">
    <div class="line"><?= icon('store') ?><div><b><?= e(t('Business owner')) ?></b><small><?= e(!empty($count['approved']) ? t('Approved shops: {n}', ['n' => $count['approved']]) : t('Each shop needs our approval')) ?></small></div>
      <?= !empty($count['approved']) ? status_dot('on', t('Approved')) : ($waiting ? status_dot('wait', t('Waiting for review')) : '<a class="act" href="add.php">' . e(t('Add business')) . '</a>') ?></div>
    <div class="line"><?= icon('droplet') ?><div><b><?= e(t('Blood donor')) ?></b><small><?= $donor ? '<span dir="ltr">' . e($donor['blood_group']) . '</span> · <a href="donor_edit.php">' . e($donor['status'] === 'rejected' ? t('Fix and resend') : t('Edit')) . '</a>' : e(t('Our team checks every donor')) ?></small><?= $donor ? $reason($donor) : '' ?>
        <?php if ($donor && $donor['status'] === 'approved' && !$donor['hidden']): ?><small><?= e(t('{n} people opened your number in the last 30 days.', ['n' => donor_open_count((int)$donor['id'])])) ?></small>
        <div class="acts"><form method="post" action="donor_edit.php" class="inline"><?= csrf_field() ?><?php if ($donorState === 'away'): ?><button class="sm" name="action" value="yes"><?= e(t('I can give blood again')) ?></button><?php elseif ($donorState !== 'rest'): ?><button class="secondary sm" name="action" value="gave"><?= e(t('I gave blood today')) ?></button><?php endif; ?></form>
          <?= report_form('caller', 'donor_edit.php', t('Report a caller'), '<input type="hidden" name="action" value="report"><label>' . e(t('The caller\'s number')) . ' ' . phone_input('') . '</label>') ?></div><?php endif; ?></div>
      <?= !$donor ? '<a class="act" href="donor_edit.php">' . e(t('Become a donor')) . '</a>' : donor_dot($donor) ?></div>
    <?php if (mandi_can_enter($user)): ?><div class="line"><?= icon('wheat') ?><div><b><?= e(t('Mandi rates')) ?></b><small><?= e(t('You help us keep the prices fresh')) ?></small></div><a class="act" href="post_rates.php"><?= e(t('Enter rates')) ?></a></div><?php endif; ?>
    <?php if (listing_is_helper($user)): ?><div class="line"><?= icon('store') ?><div><b><?= e(t('Businesses to check')) ?></b><small><?= e(t('Call or visit, and write what they tell you')) ?></small></div><a class="act" href="check.php"><?= e(t('Open')) ?></a></div><?php endif; ?>
    <div class="line"><?= icon('briefcase') ?><div><b><?= e(t('Hiring')) ?></b><small><?= e(t('Our team checks every job')) ?></small></div><a class="act" href="post_job.php"><?= e(t('Post a job')) ?></a></div>
  </div>
</aside>
</div>
<?php layout_footer();
