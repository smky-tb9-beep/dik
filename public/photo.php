<?php
// Public photo of a listing that is live. Proof photos are kept elsewhere and never served here.
require __DIR__ . '/../src/app.php';
$f = (string)($_GET['f'] ?? '');
$q = db()->prepare("SELECT 1 FROM business_photos p JOIN businesses b ON b.id = p.business_id WHERE p.file = ? AND b.status = 'approved'");
$q->execute([$f]);
if (!proof_name_ok($f) || !$q->fetch() || !is_file(PHOTO_DIR . "/$f")) {
    http_response_code(404);
    exit(t('Not found'));
}
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($f, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize(PHOTO_DIR . "/$f"));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=604800');
readfile(PHOTO_DIR . "/$f");
