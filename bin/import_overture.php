<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
// Usage: php bin/import_overture.php storage/overture_dik.json   — from bin/overture_extract.py. Safe to re-run.
require __DIR__ . '/../src/app.php';
$file = $argv[1] ?? '';
$places = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
if (!is_array($places)) {
    fwrite(STDERR, "Give the JSON written by bin/overture_extract.py\n");
    exit(1);
}
$counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'duplicate' => 0];
$rows = overture_to_listings($places);
foreach ($rows as $row) $counts[listing_upsert_overture($row)]++;
echo count($places) . ' places, ' . count($rows) . " usable: inserted {$counts['inserted']}, updated {$counts['updated']}, "
    . "skipped {$counts['skipped']} (owned or edited), duplicate {$counts['duplicate']} (already listed)\n";
