<?php
// GET q -> JSON [{name, category, url}] for the home search dropdown. Read-only, public listings only.
require __DIR__ . '/../src/app.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
echo json_encode(listing_suggest(mb_substr((string)($_GET['q'] ?? ''), 0, 100)), JSON_UNESCAPED_UNICODE);
