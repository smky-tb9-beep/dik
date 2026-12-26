<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
$testDb = 'dis_test' . preg_replace('/\D/', '', (string)getenv('TEST_PART')); // TEST_PART=1, 2…: parts of the suite run side by side
putenv("DB_NAME=$testDb");
define('CACHE_DIR', sys_get_temp_dir() . "/{$testDb}_cache");
define('PROOF_DIR', sys_get_temp_dir() . "/{$testDb}_proofs");
define('PHOTO_DIR', sys_get_temp_dir() . "/{$testDb}_photos");
define('UPLOAD_TEST_MODE', true);
define('MAIL_LOG', sys_get_temp_dir() . "/{$testDb}_mail.log");
define('AI_TOKEN', ''); // tests never call the live AI, even if storage/secrets.php exists

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (getenv('DB_PORT') ?: '3307') . ';charset=utf8mb4', 'root', '');
$pdo->exec("DROP DATABASE IF EXISTS $testDb");
$pdo->exec("CREATE DATABASE $testDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE $testDb");
$pdo->exec(file_get_contents(__DIR__ . '/../schema.sql'));

require __DIR__ . '/../src/app.php';
require __DIR__ . '/TestCase.php';
