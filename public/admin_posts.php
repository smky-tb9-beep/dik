<?php
// Admin: every job and notice (live, waiting, taken down, expired), with edit and take down / restore.
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
[$editType, $editId] = array_pad(explode(':', (string)($_GET['edit'] ?? ''), 2), 2, '');
$editId = (int)$editId;
$again = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $type = ($_POST['type'] ?? '') === 'notice' ? 'notice' : 'job';
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'save':
                if ($type === 'job' && $again = job_form_step($_POST)) break;
                $type === 'job' ? job_update($id, $_POST, $_FILES['photos'] ?? [])
                    : notice_update($id, (string)($_POST['title'] ?? ''), (string)($_POST['body'] ?? ''), (string)($_POST['expires_at'] ?? ''));
                post_promote($type === 'job' ? 'jobs' : 'notices', $id, (string)($_POST['promoted_until'] ?? ''));
                flash(t('Saved.'));
                redirect('admin_posts.php');
            case 'hide':
            case 'restore':
                $status = $_POST['action'] === 'hide' ? 'rejected' : 'approved';
                $type === 'job' ? job_set_status($id, $status) : notice_set_status($id, $status);
                flash($status === 'rejected' ? t('Taken down.') : t('Restored.'));
                redirect('admin_posts.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e;
        [$editType, $editId] = [$type, $id];
    }
}
$post = function (string $action, string $type, int $id, string $label): string {
    return '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '">'
        . '<input type="hidden" name="type" value="' . $type . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="secondary sm">' . e($label) . '</button></form>';
};
$statusLabel = function (array $p): string {
    if ($p['status'] === 'rejected') return status_dot('no', t('Not accepted'));
    if ($p['status'] === 'filled') return status_own($p);
    return $p['status'] === 'removed' ? status_dot('off', t('Taken down by the poster')) : status_own($p);
};
layout_header(t('Jobs & notices'));
echo admin_tabs('admin_posts.php');

if ($editId && in_array($editType, ['job', 'notice'], true)) {
    if ($editType === 'job') $p = job_get($editId);
    else {
        $q = db()->prepare('SELECT * FROM notices WHERE id = ?');
        $q->execute([$editId]);
        $p = $q->fetch();
    }
    if (!$p) {
        echo '<p class="error" role="alert">' . e(t('Not found.')) . '</p>';
        layout_footer();
        exit;
    }
    $v = function (string $k) use ($p): string { return e($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST[$k] ?? '') : (string)($p[$k] ?? '')); };
    $max = date('Y-m-d', strtotime('+60 days'));
    ?>
<h1><?= e($editType === 'job' ? t('Edit job') : t('Edit notice')) ?></h1>
<p><a href="admin_posts.php"><?= e(t('Back to jobs & notices')) ?></a></p>
<?php if ($editType === 'job'): $shops = job_shops((int)$p['user_id']); ?>
<form class="fm" method="post" enctype="multipart/form-data">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="type" value="job"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <?= job_form_parts(job_form_values($p, $again ?? $_POST, null), $shops, $p['photos']) ?>
  <?= form_part(t('Paid place'), t('Shown first and marked Sponsored.'), '<label>' . e(t('Promoted until')) . ' <input type="date" name="promoted_until" value="' . $v('promoted_until') . '"></label>') ?>
  <div class="save"><button><?= e(t('Save')) ?></button></div>
</form>
<?php layout_footer(); exit; endif; ?>
<?= form_error($error) ?>
<form class="stack panel" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="type" value="<?= e($editType) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <label><?= e(t('Title')) ?> <input name="title" required maxlength="150" dir="auto" value="<?= $v('title') ?>"></label>
  <label><?= e(t('Notice text')) ?> <textarea name="body" required maxlength="2000" rows="5" dir="auto"><?= $v('body') ?></textarea></label>
  <label><?= e(t('Show until')) ?> <input type="date" name="expires_at" required min="<?= date('Y-m-d') ?>" max="<?= $max ?>" value="<?= $v('expires_at') ?>"></label>
  <label><?= e(t('Promoted until (paid: shown first, marked Sponsored)')) ?> <input type="date" name="promoted_until" value="<?= $v('promoted_until') ?>"></label>
  <p class="muted"><?= e(t('The end date must be between today and 60 days from now.')) ?></p>
  <button><?= e(t('Save')) ?></button>
</form>
<?php
    layout_footer();
    exit;
}
?>
<h1><?= e(t('Jobs & notices')) ?></h1>
<?= form_error($error) ?>
<?php foreach (['job' => [t('Jobs'), admin_posts('jobs')], 'notice' => [t('Notices'), admin_posts('notices')]] as $type => [$heading, $rows]): ?>
<h2><?= e($heading) ?> <span class="muted">(<?= count($rows) ?>)</span></h2>
<?php if (!$rows): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue stackable">
  <tr><th><?= e(t('Title')) ?></th><th><?= e(t('Posted by')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Show until')) ?></th><th></th></tr>
  <?php foreach ($rows as $p): ?>
  <tr>
    <td dir="auto"><b><?= e($p['title']) ?></b><?php if (paid_active($p['promoted_until'])): ?><br><span class="tag"><?= e(t('Sponsored')) ?> · <?= e(fmt_date($p['promoted_until'])) ?></span><?php endif; ?></td>
    <td dir="auto"><?= e($p['user_name']) ?></td>
    <td><?= $statusLabel($p) ?><?php if ($p['reject_reason']): ?><br><small class="muted" dir="auto"><?= e(t($p['reject_reason'])) ?></small><?php endif; ?></td>
    <td><?= e(fmt_date($p['expires_at'])) ?></td>
    <td class="actions">
      <a class="btn secondary sm" href="admin_posts.php?edit=<?= $type ?>:<?= (int)$p['id'] ?>"><?= e(t('Edit')) ?></a>
      <?= in_array($p['status'], ['removed', 'filled'], true) ? '' : ($p['status'] === 'rejected' ? $post('restore', $type, (int)$p['id'], t('Restore')) : $post('hide', $type, (int)$p['id'], t('Take down'))) ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php endforeach; ?>
<?php layout_footer();
