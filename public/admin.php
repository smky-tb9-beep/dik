<?php
require __DIR__ . '/../src/app.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $approve = ($_POST['decision'] ?? '') === 'approve';
    try {
        switch ($_POST['type'] ?? '') {
            case 'business': listing_set_status($id, $approve ? 'approved' : 'rejected'); break;
            case 'claim': claim_decide($id, $approve); break;
            case 'notice': notice_set_status($id, $approve ? 'approved' : 'rejected'); break;
            case 'job': job_set_status($id, $approve ? 'approved' : 'rejected'); break;
        }
        flash($approve ? t('Approved.') : t('Rejected.'));
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect('admin.php');
}
$q = admin_queue();
$buttons = function (string $type, int $id): string {
    $f = '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="type" value="' . $type . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
    return $f . '<button name="decision" value="approve">' . e(t('Approve')) . '</button></form> '
        . $f . '<button name="decision" value="reject" class="secondary">' . e(t('Reject')) . '</button></form>';
};
layout_header(t('Admin'));
echo admin_tabs('admin.php');
?>
<h1><?= e(t('Review queue')) ?></h1>
<p><a href="admin_listings.php"><?= e(t('+ Add listings (one by one or from a spreadsheet)')) ?></a> · <a href="admin_mandi.php"><?= e(t('Enter mandi rates')) ?></a></p>

<h2><?= e(t('New businesses ({n})', ['n' => count($q['businesses'])])) ?></h2>
<?php if (!$q['businesses']): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Business')) ?></th><th><?= e(t('Submitted by')) ?></th><th><?= e(t('Proof')) ?></th><th></th></tr>
  <?php foreach ($q['businesses'] as $b): ?>
  <tr>
    <td><strong><?= e($b['name']) ?></strong><br><?= e(category_label($b['category'])) ?> · <?= e($b['area']) ?><br><span dir="ltr"><?= e($b['phone']) ?></span><br><?= e($b['address']) ?></td>
    <td><?= e($b['user_name']) ?><br><?= e($b['user_email']) ?></td>
    <td><?php if ($b['proof_photo']): ?><a href="proof.php?f=<?= e($b['proof_photo']) ?>" target="_blank"><img class="thumb" src="proof.php?f=<?= e($b['proof_photo']) ?>" alt="<?= e(t('Proof photo for {name}', ['name' => $b['name']])) ?>"></a><?php endif; ?></td>
    <td><?= $buttons('business', (int)$b['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2><?= e(t('Claims ({n})', ['n' => count($q['claims'])])) ?></h2>
<?php if (!$q['claims']): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Business')) ?></th><th><?= e(t('Claimed by')) ?></th><th><?= e(t('Their note')) ?></th><th></th></tr>
  <?php foreach ($q['claims'] as $c): ?>
  <tr>
    <td><a href="business.php?id=<?= (int)$c['business_id'] ?>" target="_blank"><?= e($c['business_name']) ?></a></td>
    <td><?= e($c['user_name']) ?><br><?= e($c['user_email']) ?></td>
    <td><?= nl2br(e($c['note'])) ?></td>
    <td><?= $buttons('claim', (int)$c['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2><?= e(t('Notices ({n})', ['n' => count($q['notices'])])) ?></h2>
<?php if (!$q['notices']): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Notice')) ?></th><th><?= e(t('Posted by')) ?></th><th><?= e(t('Until')) ?></th><th></th></tr>
  <?php foreach ($q['notices'] as $n): ?>
  <tr>
    <td><strong><?= e($n['title']) ?></strong><br><?= nl2br(e($n['body'])) ?></td>
    <td><?= e($n['user_name']) ?><br><?= e($n['user_email']) ?></td>
    <td dir="ltr"><?= e($n['expires_at']) ?></td>
    <td><?= $buttons('notice', (int)$n['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<h2><?= e(t('Jobs ({n})', ['n' => count($q['jobs'])])) ?></h2>
<?php if (!$q['jobs']): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Job')) ?></th><th><?= e(t('Posted by')) ?></th><th><?= e(t('Until')) ?></th><th></th></tr>
  <?php foreach ($q['jobs'] as $j): ?>
  <tr>
    <td><strong><?= e($j['title']) ?></strong> · <?= e($j['employer']) ?> · <?= e($j['area']) ?><br><?= nl2br(e($j['description'])) ?><br><span dir="ltr"><?= e($j['contact']) ?></span></td>
    <td><?= e($j['user_name']) ?><br><?= e($j['user_email']) ?></td>
    <td dir="ltr"><?= e($j['expires_at']) ?></td>
    <td><?= $buttons('job', (int)$j['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php $unanswered = assistant_unanswered(50); $ai = ai_usage_today(); ?>
<h2 class="section"><?= e(t('Questions the assistant could not answer')) ?></h2>
<p><?= e(AI_TOKEN === '' ? t('AI answers are off (no Cloudflare token set).')
    : t('AI today: {n} of {cap} requests used, {r} saved answers reused. Resets at 5 am Pakistan time.', ['n' => $ai['calls'], 'cap' => AI_DAILY_CAP, 'r' => $ai['reused']])) ?></p>
<p class="muted"><?= e(t('Last 30 days. Add missing words to src/assistant_lexicon.php so it understands them next time.')) ?></p>
<?php if (!$unanswered): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Question')) ?></th><th><?= e(t('Times asked')) ?></th><th><?= e(t('Last asked')) ?></th></tr>
  <?php foreach ($unanswered as $u): ?>
  <tr><td dir="auto"><?= e($u['question']) ?></td><td><?= (int)$u['n'] ?></td><td dir="ltr"><?= e(fmt_date(substr($u['last_at'], 0, 10))) ?></td></tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php layout_footer();
