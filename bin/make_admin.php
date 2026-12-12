<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
// Usage: php bin/make_admin.php someone@example.com
require __DIR__ . '/../src/app.php';
$email = strtolower(trim($argv[1] ?? ''));
$q = db()->prepare('UPDATE users SET is_admin = 1 WHERE email = ?');
$q->execute([$email]);
echo $q->rowCount() ? "$email is now an admin\n" : "No user with email '$email' (register first)\n";
exit($q->rowCount() ? 0 : 1);
