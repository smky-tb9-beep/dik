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
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(SITE_NAME) ?></title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="top">
  <div class="top-in">
    <a class="brand" href="index.php">D.I. Khan <span>Directory</span></a>
    <nav aria-label="Main">
      <?= nav_link('directory.php', 'Directory') ?>
      <?= nav_link('notices.php', 'Notices') ?>
      <?= nav_link('add.php', 'Add business') ?>
      <?php if ($user): ?>
        <?= nav_link('my.php', 'My businesses') ?>
        <?php if ($user['is_admin']): ?><?= nav_link('admin.php', 'Admin') ?><?php endif; ?>
        <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link">Log out</button></form>
      <?php else: ?>
        <?= nav_link('login.php', 'Log in') ?>
      <?php endif; ?>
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
<footer>Directory data partly © OpenStreetMap contributors (ODbL).</footer>
</body>
</html>
<?php
}
