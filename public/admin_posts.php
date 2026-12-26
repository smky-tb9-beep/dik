<?php
// Admin: every job and notice (live, waiting, taken down, expired), with edit and take down / restore.
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
[$editType, $editId] = array_pad(explode(':', (string)($_GET['edit'] ?? ''), 2), 2, '');
$editId = (int)$editId;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $type = ($_POST['type'] ?? '') === 'notice' ? 'notice' : 'job';
    $id = (int)($_POST['id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'save':
                $type === 'job' ? job_update($id, $_POST)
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
    return $p['status'] === 'removed' ? status_dot('off', t('Taken down by the poster')) : status_own($p);
};
layout_header(t('Jobs & notices'));
echo admin_tabs('admin_posts.php');

if ($editId && in_array($editType, ['job', 'notice'], true)) {
    $q = db()->prepare('SELECT * FROM ' . ($editType === 'job' ? 'jobs' : 'notices') . ' WHERE id = ?');
    $q->execute([$editId]);
    $p = $q->fetch();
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
<?= form_error($error) ?>
<form class="stack panel" method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="type" value="<?= e($editType) ?>"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
  <label><?= e(t('Title')) ?> <input name="title" required maxlength="150" dir="auto" value="<?= $v('title') ?>"></label>
  <?php if ($editType === 'job'): ?>
  <label><?= e(t('Employer or shop')) ?> <input name="employer" required maxlength="150" dir="auto" value="<?= $v('employer') ?>"></label>
  <label><?= e(t('Area / Mohalla')) ?> <input name="area" required maxlength="100" dir="auto" value="<?= $v('area') ?>"></label>
  <label><?= e(t('Description')) ?> <textarea name="description" required maxlength="3000" rows="5" dir="auto"><?= $v('description') ?></textarea></label>
  <label><?= e(t('How to apply')) ?> <input name="contact" required maxlength="150" dir="auto" value="<?= $v('contact') ?>"></label>
  <?php else: ?>
  <label><?= e(t('Notice text')) ?> <textarea name="body" required maxlength="2000" rows="5" dir="auto"><?= $v('body') ?></textarea></label>
  <?php endif; ?>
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
      <?= $p['status'] === 'removed' ? '' : ($p['status'] === 'rejected' ? $post('restore', $type, (int)$p['id'], t('Restore')) : $post('hide', $type, (int)$p['id'], t('Take down'))) ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php endforeach; ?>
<?php layout_footer();
