<?php
/** Form/URL values are strings; an array (?q[]=x) becomes '' so pages never hit a TypeError. */
function request_strings_only(array $in): array
{
    foreach ($in as $k => $v) {
        if (!is_string($v)) $in[$k] = '';
    }
    return $in;
}

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function nav_link(string $href, string $label): string
{
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '') === $href ? ' aria-current="page"' : '';
    return '<a href="' . e($href) . '"' . $current . '>' . e($label) . '</a>';
}

function layout_header(string $title): void
{
    $user = current_user();
    $msg = flash();
    $other = lang() === 'ur' ? 'en' : 'ur';
    ?><!DOCTYPE html>
<html lang="<?= lang() ?>" dir="<?= text_dir() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(t('D.I. Khan Directory')) ?></title>
<?php if (lang() === 'ur'): ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600&display=swap">
<?php endif; ?>
<link rel="stylesheet" href="style.css">
</head>
<body>
<a class="skip" href="#main"><?= e(t('Skip to content')) ?></a>
<header class="top">
  <div class="top-in">
    <a class="brand" href="index.php"><?= e(t('D.I. Khan')) ?> <span><?= e(t('Directory')) ?></span></a>
    <nav aria-label="<?= e(t('Main')) ?>">
      <?= nav_link('directory.php', t('Directory')) ?>
      <?= nav_link('notices.php', t('Notices')) ?>
      <?= nav_link('jobs.php', t('Jobs')) ?>
      <?= nav_link('donors.php', t('Blood donors')) ?>
      <?= nav_link('mandi.php', t('Mandi rates')) ?>
      <?= nav_link('add.php', t('Add business')) ?>
      <?php if ($user): ?>
        <?= nav_link('my.php', t('My businesses')) ?>
        <?php if ($user['is_admin']): ?><?= nav_link('admin.php', t('Admin')) ?><?php endif; ?>
        <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link"><?= e(t('Log out')) ?></button></form>
      <?php else: ?>
        <?= nav_link('login.php', t('Log in')) ?>
      <?php endif; ?>
      <a class="lang" href="<?= e(lang_switch_url($other)) ?>" lang="<?= $other ?>" hreflang="<?= $other ?>"><?= $other === 'ur' ? 'اردو' : 'English' ?></a>
    </nav>
  </div>
</header>
<main id="main">
<?php if ($msg): ?><p class="flash" role="status"><?= e($msg) ?></p><?php endif; ?>
<?php
}

function layout_footer(): void
{
    ?></main>
<footer><?= e(t('Directory data partly © OpenStreetMap contributors (ODbL).')) ?></footer>
</body>
</html>
<?php
}

/**
 * Sends $html to the browser and closes the connection, then runs $work. Used where how long the work takes
 * must not be visible to the visitor (e.g. whether a reset email was really sent).
 */
function respond_then(string $html, callable $work): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    ignore_user_abort(true);
    if (!headers_sent()) {
        header('Content-Length: ' . strlen($html));
        header('Connection: close');
        header('Content-Encoding: none'); // shortcut: assumes no output compression; revisit if mod_deflate is enabled
    }
    echo $html;
    while (ob_get_level() > 0) ob_end_flush();
    flush();
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    $work();
}
