<?php
// Single entry for pages, CLI scripts and tests: config, then every src file.
require_once __DIR__ . '/../config.php';
if (is_file(__DIR__ . '/../vendor/autoload.php')) require_once __DIR__ . '/../vendor/autoload.php'; // PHPMailer
foreach (glob(__DIR__ . '/*.php') as $f) require_once $f;
if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), payment=(), usb=()');
    }
    $_GET = request_strings_only($_GET);
    $_POST = request_strings_only($_POST);
    set_lang(pick_lang($_GET['lang'] ?? null, $_COOKIE['lang'] ?? null));
    if (isset($_GET['lang']) && ($_COOKIE['lang'] ?? '') !== lang()) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie('lang', lang(), ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => $isHttps, 'samesite' => 'Lax']);
    }
}
