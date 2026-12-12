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
        }
        flash($approve ? 'Approved.' : 'Rejected.');
    } catch (InvalidArgumentException $e) {
        flash($e->getMessage());
    }
    redirect('admin.php');
}
$q = admin_queue();
$buttons = function (string $type, int $id): string {
    $f = '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="type" value="' . $type . '">'
        . '<input type="hidden" name="id" value="' . $id . '">';
    return $f . '<button name="decision" value="approve">Approve</button></form> '
        . $f . '<button name="decision" value="reject" class="secondary">Reject</button></form>';
};
layout_header('Admin');
?>
<h1>Review queue</h1>
<p><a href="admin_listings.php">+ Add listings (one by one or from a spreadsheet)</a></p>

<h2>New businesses (<?= count($q['businesses']) ?>)</h2>
<div class="table-wrap"><table class="queue">
  <tr><th>Business</th><th>Submitted by</th><th>Proof</th><th></th></tr>
  <?php foreach ($q['businesses'] as $b): ?>
  <tr>
    <td><strong><?= e($b['name']) ?></strong><br><?= e(CATEGORIES[$b['category']] ?? $b['category']) ?> · <?= e($b['area']) ?><br><?= e($b['phone']) ?><br><?= e($b['address']) ?></td>
    <td><?= e($b['user_name']) ?><br><?= e($b['user_email']) ?></td>
    <td><?php if ($b['proof_photo']): ?><a href="proof.php?f=<?= e($b['proof_photo']) ?>" target="_blank"><img class="thumb" src="proof.php?f=<?= e($b['proof_photo']) ?>" alt="Proof photo for <?= e($b['name']) ?>"></a><?php endif; ?></td>
    <td><?= $buttons('business', (int)$b['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>

<h2>Claims (<?= count($q['claims']) ?>)</h2>
<div class="table-wrap"><table class="queue">
  <tr><th>Business</th><th>Claimed by</th><th>Their note</th><th></th></tr>
  <?php foreach ($q['claims'] as $c): ?>
  <tr>
    <td><a href="business.php?id=<?= (int)$c['business_id'] ?>" target="_blank"><?= e($c['business_name']) ?></a></td>
    <td><?= e($c['user_name']) ?><br><?= e($c['user_email']) ?></td>
    <td><?= nl2br(e($c['note'])) ?></td>
    <td><?= $buttons('claim', (int)$c['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>

<h2>Notices (<?= count($q['notices']) ?>)</h2>
<div class="table-wrap"><table class="queue">
  <tr><th>Notice</th><th>Posted by</th><th>Until</th><th></th></tr>
  <?php foreach ($q['notices'] as $n): ?>
  <tr>
    <td><strong><?= e($n['title']) ?></strong><br><?= nl2br(e($n['body'])) ?></td>
    <td><?= e($n['user_name']) ?><br><?= e($n['user_email']) ?></td>
    <td><?= e($n['expires_at']) ?></td>
    <td><?= $buttons('notice', (int)$n['id']) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php layout_footer();
