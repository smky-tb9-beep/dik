<?php
// The person's own details and what they use the site for. Changing them needs no review: a tick gives no role.
require __DIR__ . '/../src/app.php';
$user = require_login();
$error = null;
$next = (string)($_POST['next'] ?? $_GET['next'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        user_update((int)$user['id'], $_POST);
        flash(t('Saved.'));
        redirect($next !== '' ? safe_next($next) : 'my.php');
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$v = function (string $k) use ($user): string { return e($_POST[$k] ?? $user[$k] ?? ''); };
layout_header(t('Your details'), 'mid');
?>
<div class="ph"><div><h1><?= e(t('Your details')) ?></h1><?php if ((string)$user['phone'] === ''): ?><p><?= e(t('Add your phone number first. Only our team sees it, to check what you send.')) ?></p><?php endif; ?></div></div>
<form class="fm" method="post">
  <?= form_error($error) ?>
  <?= csrf_field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
  <?= form_part(t('About you'), t('Only our team sees this number. It is not shown on the site.'),
      '<label>' . e(t('Full name')) . ' <input name="name" dir="auto" required maxlength="100" autocomplete="name" value="' . $v('name') . '"></label>'
      . '<label>' . e(t('Area / Mohalla')) . ' <input name="area" dir="auto" required maxlength="100" value="' . $v('area') . '"></label>'
      . '<label>' . e(t('Phone')) . ' ' . phone_input($_POST['phone'] ?? $user['phone']) . '</label>') ?>
  <?= form_part(t('What you do here'), t('You can change this any time. A shop or donor entry still needs our approval.'), '<div class="full">' . uses_fields((string)$user['uses'], $_POST) . '</div>') ?>
  <div class="save"><button><?= e(t('Save')) ?></button></div>
</form>
<p class="muted" style="margin-block-start:var(--s5)"><a href="account_delete.php"><?= e(t('Delete my account')) ?></a></p>
<?php layout_footer();
