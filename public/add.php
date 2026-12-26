<?php
require __DIR__ . '/../src/app.php';
$user = require_login();
require_phone($user);
$error = null;
$duplicate = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $norm = normalize_phone($_POST['phone'] ?? '');
        $duplicate = $norm ? listing_find_by_phone($norm) : null;
        if (!$duplicate) {
            listing_submit(hours_post($_POST), $_FILES['proof'] ?? [], (int)$user['id']);
            flash(t('Thank you! Your business was sent for review. We will publish it after checking.'));
            redirect('my.php');
        }
    } catch (InvalidArgumentException $e) {
        $error = $e;
    }
}
$v = function (string $k): string { return e($_POST[$k] ?? ''); };
layout_header(t('Add your business'), 'mid');
?>
<div class="ph"><div><h1><?= e(t('Add your business')) ?></h1><p><?= e(t('Our team checks every new business before it is published.')) ?></p></div></div>
<?php if ($duplicate): ?><p class="error" role="alert"><?= duplicate_phone_message($duplicate) ?></p><?php endif; ?>
<form class="fm" method="post" enctype="multipart/form-data">
  <?= form_error($error) ?>
  <?= csrf_field() ?>
  <?= business_form_parts($v, null, $_POST, false) ?>
  <div class="save"><span><?= e(t('A clear photo and a correct phone number help us approve it.')) ?></span><button><?= e(t('Send for review')) ?></button></div>
</form>
<?php layout_footer();
