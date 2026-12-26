<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
// Rewrites saved phones and opening hours into the one pattern the forms use. Re-runnable; anything unclear stays as it is.
require __DIR__ . '/../src/app.php';
$n = 0;
$up = db()->prepare('UPDATE businesses SET phone = ?, hours = ?, updated_at = updated_at WHERE id = ?');
foreach (db()->query('SELECT id, phone, hours FROM businesses')->fetchAll() as $b) {
    $new = [phone_tidy($b['phone']), hours_tidy($b['hours'])];
    if ($new === [$b['phone'], $b['hours']]) continue;
    $up->execute([$new[0], $new[1], $b['id']]);
    $n++;
}
echo "Tidied $n listing(s)\n";
