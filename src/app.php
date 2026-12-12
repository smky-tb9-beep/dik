<?php
// Single entry for pages, CLI scripts and tests: config, then every src file.
require_once __DIR__ . '/../config.php';
foreach (glob(__DIR__ . '/*.php') as $f) require_once $f;
if (PHP_SAPI !== 'cli') {
    $_GET = request_strings_only($_GET);
    $_POST = request_strings_only($_POST);
}
