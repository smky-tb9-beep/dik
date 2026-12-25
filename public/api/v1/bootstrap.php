<?php
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('GET');

$includeRemote = ($_GET['remote'] ?? '1') !== '0';
api_ok(api_bootstrap_data($includeRemote));
