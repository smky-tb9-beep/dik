<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
putenv('DB_NAME=dis_test');
define('CACHE_DIR', sys_get_temp_dir() . '/dis_test_cache');
define('PROOF_DIR', sys_get_temp_dir() . '/dis_test_proofs');
define('UPLOAD_TEST_MODE', true);
define('MAIL_LOG', sys_get_temp_dir() . '/dis_test_mail.log');
define('AI_TOKEN', ''); // tests never call the live AI, even if storage/secrets.php exists

$pdo = new PDO('mysql:host=127.0.0.1;port=' . (getenv('DB_PORT') ?: '3307') . ';charset=utf8mb4', 'root', '');
$pdo->exec('DROP DATABASE IF EXISTS dis_test');
$pdo->exec('CREATE DATABASE dis_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE dis_test');
$pdo->exec(file_get_contents(__DIR__ . '/../schema.sql'));

require __DIR__ . '/../src/app.php';
require __DIR__ . '/TestCase.php';
