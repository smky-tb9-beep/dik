<?php
// Admin: the Lehar assistant — AI usage, questions it could not answer, and saved AI answers (fix = pin).
require __DIR__ . '/../src/app.php';
require_admin();
$error = null;
$adding = false;
$newQ = (string)($_POST['question'] ?? $_GET['q'] ?? '');
$editHash = (string)($_GET['edit'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $hash = (string)($_POST['hash'] ?? '');
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            ai_saved_update($hash, (string)($_POST['answer'] ?? ''));
            flash(t('Saved and pinned. Everyone asking this question now gets your answer.'));
        } elseif ($action === 'add') {
            ai_saved_add((string)($_POST['question'] ?? ''), (string)($_POST['answer'] ?? ''));
            flash(t('Saved and pinned. Everyone asking this question now gets your answer.'));
        } elseif ($action === 'pin') {
            ai_saved_pin($hash);
            flash(t('Pinned. It is kept for good and suggested in the chat.'));
        } elseif ($action === 'seed_faqs') {
            $n = ai_seed_faqs();
            flash(t('Loaded {n} verified D.I. Khan FAQ answers (0 tokens each).', ['n' => $n]));
        } else {
            ai_saved_delete($hash);
            flash(t('Deleted.'));
        }
        redirect('admin_assistant.php#saved');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $editHash = $hash;
        $adding = ($_POST['action'] ?? '') === 'add';
    }
}
$days = ai_usage_days(7);
$rlStats = rl_stats(30);
$rlFix = rl_needs_fixing(25);
$unanswered = assistant_unanswered(50);
$saved = ai_saved(100);
$demand = assistant_demand();
$listed = listing_category_counts();
layout_header(t('Assistant'));
echo admin_tabs('admin_assistant.php');
?>
<h1><?= e(t('Assistant')) ?></h1>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>

<h2><?= e(t('AI usage')) ?></h2>
<p><?= e(AI_TOKEN === '' ? t('AI answers are off (no Cloudflare token set). Saved answers are still shown.')
    : t('AI today: {n} of {cap} requests used, {r} saved answers reused. Resets at 5 am Pakistan time.', ['n' => $days[0]['calls'], 'cap' => AI_DAILY_CAP, 'r' => $days[0]['reused']])) ?></p>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Day')) ?></th><th><?= e(t('Requests to Cloudflare')) ?></th><th><?= e(t('Saved answers reused')) ?></th></tr>
  <?php foreach ($days as $d): ?><tr><td><?= e(fmt_date($d['day'])) ?></td><td><?= $d['calls'] ?></td><td><?= $d['reused'] ?></td></tr><?php endforeach; ?>
</table></div>

<h2><?= e(t('Feedback & learning (last 30 days)')) ?></h2>
<p><?= $rlStats['total'] > 0
    ? e(t('{rate}% helpful ({up} thumbs up, {down} thumbs down). Downvoted AI answers are automatically removed from cache; pin good ones yourself below.', $rlStats))
    : e(t('No visitor feedback yet. Thumbs up/down buttons appear on every Lehar reply.')) ?></p>
<?php if ($rlFix): ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Downvoted question')) ?></th><th><?= e(t('Thumbs up')) ?></th><th><?= e(t('Thumbs down')) ?></th><th><?= e(t('Last rated')) ?></th><th></th></tr>
  <?php foreach ($rlFix as $f): ?>
  <tr>
    <td dir="auto"><?= e($f['question']) ?></td>
    <td><?= (int)$f['up'] ?></td>
    <td><?= (int)$f['down'] ?></td>
    <td dir="ltr"><?= e(fmt_date(substr($f['last_at'], 0, 10))) ?></td>
    <td class="actions"><a class="btn secondary sm" href="admin_assistant.php?q=<?= e(rawurlencode($f['question'])) ?>#add"><?= e(t('Answer it')) ?></a></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2><?= e(t('What people ask Lehar for')) ?></h2>
<p class="muted"><?= e(t('Questions in the last 30 days, not people. Show this to owners in the same business.')) ?></p>
<?php if (!$demand['category'] && !$demand['specialty']): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Asked for')) ?></th><th><?= e(t('Questions')) ?></th><th><?= e(t('Places listed')) ?></th></tr>
  <?php foreach ($demand['category'] as $k => $n): ?><tr><td><?= e(category_label($k)) ?></td><td><?= $n ?></td><td><?= $listed[$k] ?? 0 ?></td></tr><?php endforeach; ?>
  <?php foreach ($demand['specialty'] as $k => $n): ?><tr><td><?= e(category_label('doctor')) ?>: <?= e(specialty_label($k)) ?></td><td><?= $n ?></td><td><?= count(specialty_ids($k)) ?></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2><?= e(t('Questions the assistant could not answer')) ?></h2>
<p class="muted"><?= e(t('Last 30 days. Add missing words to src/assistant_lexicon.php so it understands them next time.')) ?></p>
<?php if (!$unanswered): ?><p class="muted"><?= e(t('Nothing waiting.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Question')) ?></th><th><?= e(t('Times asked')) ?></th><th><?= e(t('AI answered')) ?></th><th><?= e(t('Last asked')) ?></th><th></th></tr>
  <?php foreach ($unanswered as $u): ?>
  <tr><td dir="auto"><?= e($u['question']) ?></td><td><?= (int)$u['n'] ?></td><td><?= e($u['ai'] ? t('Yes') : t('No')) ?></td><td dir="ltr"><?= e(fmt_date(substr($u['last_at'], 0, 10))) ?></td>
    <td class="actions"><a class="btn secondary sm" href="admin_assistant.php?q=<?= e(rawurlencode($u['question'])) ?>#add"><?= e(t('Answer it')) ?></a></td></tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2 id="add"><?= e(t('Add a question and answer')) ?></h2>
<p class="muted"><?= e(t('For questions people ask often. Your answer is pinned and costs no AI.')) ?></p>
<form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label><?= e(t('Question')) ?> <input name="question" maxlength="300" required dir="auto" value="<?= e($newQ) ?>"></label>
  <label><?= e(t('Answer')) ?> <textarea name="answer" rows="3" maxlength="1200" required dir="auto"><?= e($adding ? (string)($_POST['answer'] ?? '') : '') ?></textarea></label>
  <button><?= e(t('Save and pin')) ?></button>
</form>

<h2 id="saved"><?= e(t('Saved AI answers')) ?> <span class="muted">(<?= count($saved) ?>)</span></h2>
<form method="post" class="inline" style="margin-bottom:.75rem"><?= csrf_field() ?><input type="hidden" name="action" value="seed_faqs">
  <button class="secondary sm"><?= e(t('Load D.I. Khan FAQ Pack')) ?></button>
</form>
<p class="muted"><?= e(t('A repeated question gets its saved answer for free. Fix a wrong answer and it is pinned: kept for good. Others are removed after {d} days.', ['d' => AI_CACHE_DAYS])) ?></p>
<p class="muted"><?= e(t('Pinned questions are also suggested while visitors type in the chat.')) ?></p>
<?php if (!$saved): ?><p class="muted"><?= e(t('None yet.')) ?></p><?php else: ?>
<div class="table-wrap"><table class="queue">
  <tr><th><?= e(t('Question')) ?></th><th><?= e(t('Answer')) ?></th><th><?= e(t('Times asked')) ?></th><th><?= e(t('Saved')) ?></th><th></th></tr>
  <?php foreach ($saved as $s): $h = e($s['q_hash']); ?>
  <tr>
    <td dir="auto"><?= $s['question'] !== null ? e($s['question']) : '<span class="muted">' . e(t('Question not stored')) . '</span>' ?></td>
    <td dir="auto">
      <?php if ($editHash === $s['q_hash']): ?>
      <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="hash" value="<?= $h ?>">
        <label class="sr-only" for="ans-<?= $h ?>"><?= e(t('Answer')) ?></label>
        <textarea id="ans-<?= $h ?>" name="answer" rows="4" maxlength="1200" dir="auto"><?= e($_POST['answer'] ?? $s['answer']) ?></textarea>
        <button class="sm"><?= e(t('Save and pin')) ?></button></form>
      <?php else: ?><?= nl2br(e($s['answer'])) ?><?php endif; ?>
    </td>
    <td><?= (int)$s['n'] ?></td>
    <td><?= e(fmt_date(substr($s['created_at'], 0, 10))) ?><?php if ($s['pinned']): ?><br><span class="tag badge-verified"><?= e(t('Pinned')) ?></span><?php endif; ?></td>
    <td class="actions">
      <?php if (!$s['pinned']): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="pin"><input type="hidden" name="hash" value="<?= $h ?>"><button class="sm"><?= e(t('Pin')) ?></button></form><?php endif; ?>
      <a class="btn secondary sm" href="admin_assistant.php?edit=<?= $h ?>#saved"><?= e(t('Edit')) ?></a>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="hash" value="<?= $h ?>"><button class="secondary sm"><?= e(t('Delete')) ?></button></form>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php layout_footer();
