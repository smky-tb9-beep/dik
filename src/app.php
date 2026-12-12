<?php
// Single entry for pages, CLI scripts and tests: config, then every src file.
require_once __DIR__ . '/../config.php';
foreach (glob(__DIR__ . '/*.php') as $f) require_once $f;
