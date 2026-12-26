<?php
// Public photo of a live listing, or picture of a job, notice or official price list (the poster and admins also see it before and after it is live).
// Proof photos are kept elsewhere and never served here.
require __DIR__ . '/../src/app.php';
$f = (string)($_GET['f'] ?? '');
$q = db()->prepare("SELECT 1 FROM business_photos p JOIN businesses b ON b.id = p.business_id WHERE p.file = ? AND b.status = 'approved'");
$q->execute([$f]);
$listing = (bool)$q->fetch();
if (!proof_name_ok($f) || !($listing || job_photo_allowed($f, $me = current_user() ?? api_current_user()) || notice_photo_allowed($f, $me) || mandi_photo_allowed($f, $me)) || !is_file(PHOTO_DIR . "/$f")) {
    http_response_code(404);
    exit(t('Not found'));
}
header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($f, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize(PHOTO_DIR . "/$f"));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($listing ? 'public, max-age=604800' : 'private, max-age=600')); // a job or notice picture is private again when it closes
readfile(PHOTO_DIR . "/$f");
