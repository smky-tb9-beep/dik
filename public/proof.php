<?php
require __DIR__ . '/../src/app.php';
require_admin();
$f = (string)($_GET['f'] ?? '');
$path = PROOF_DIR . '/' . $f;
if (!proof_name_ok($f) || !is_file($path)) {
    http_response_code(404);
    exit(t('Not found'));
}
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[pathinfo($f, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);
