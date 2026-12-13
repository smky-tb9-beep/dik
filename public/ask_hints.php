<?php
// Chat autocomplete list (JSON): built-in questions plus pinned answers. Same for everyone, read-only.
require __DIR__ . '/../src/app.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo json_encode(ask_hints(), JSON_UNESCAPED_UNICODE);
