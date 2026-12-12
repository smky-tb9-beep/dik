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

function layout_header(string $title): void
{
    $user = function_exists('current_user') ? current_user() : null;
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
<header class="top">
  <a class="brand" href="index.php"><?= e(SITE_NAME) ?></a>
  <nav>
    <a href="directory.php">Directory</a>
    <a href="notices.php">Notices</a>
    <a href="add.php">Add business</a>
    <?php if ($user): ?>
      <a href="my.php">My businesses</a>
      <?php if ($user['is_admin']): ?><a href="admin.php">Admin</a><?php endif; ?>
      <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link">Log out</button></form>
    <?php else: ?>
      <a href="login.php">Log in</a>
    <?php endif; ?>
  </nav>
</header>
<main>
<?php if ($msg): ?><p class="flash"><?= e($msg) ?></p><?php endif; ?>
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
