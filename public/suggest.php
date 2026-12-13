<?php
// Public: suggest a correction to a listing. Goes to the admin review queue; nothing changes until applied.
require __DIR__ . '/../src/app.php';
$b = listing_get((int)($_GET['id'] ?? 0));
if (!$b || $b['status'] !== 'approved') {
    http_response_code(404);
    exit(t('Business not found'));
}
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        if (!rate_ok('suggest', session_id(), $_SERVER['REMOTE_ADDR'] ?? '', 5, 20)) {
            throw new InvalidArgumentException(t('Too many corrections sent. Please try again later.'));
        }
        suggestion_create((int)$b['id'], $_POST);
        flash(t('Thank you! We will check it.'));
        redirect('business.php?id=' . (int)$b['id']);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$v = function (string $k): string { return e($_POST[$k] ?? ''); };
layout_header(t('Suggest a correction'), 'narrow');
?>
<h1><?= e(t('Suggest a correction')) ?></h1>
<p><?= e(t('For “{name}”. Fill in only what is wrong or missing. We check every suggestion before changing anything.', ['name' => $b['name']])) ?></p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form class="stack" method="post">
  <?= csrf_field() ?>
  <label><?= e(t('Phone')) ?> <input type="tel" dir="ltr" name="phone" maxlength="30" placeholder="<?= e($b['phone'] ?? '') ?>" value="<?= $v('phone') ?>"></label>
  <label><?= e(t('Opening hours')) ?> <input name="hours" maxlength="255" dir="auto" placeholder="<?= e($b['hours'] ?? '') ?>" value="<?= $v('hours') ?>"></label>
  <label><?= e(t('Address')) ?> <input name="address" maxlength="255" dir="auto" placeholder="<?= e($b['address'] ?? '') ?>" value="<?= $v('address') ?>"></label>
  <label class="check"><input type="checkbox" name="closed" value="1" <?= !empty($_POST['closed']) ? 'checked' : '' ?>> <?= e(t('This place has closed permanently')) ?></label>
  <label><?= e(t('Anything else? (optional)')) ?> <textarea name="note" maxlength="500" rows="3" dir="auto"><?= $v('note') ?></textarea></label>
  <button><?= e(t('Send correction')) ?></button>
</form>
<p><a href="business.php?id=<?= (int)$b['id'] ?>"><?= e(t('Back to {name}', ['name' => $b['name']])) ?></a></p>
<?php layout_footer();
