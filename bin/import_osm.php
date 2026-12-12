<?php
if (PHP_SAPI !== 'cli') exit; // command-line only, never via the web
// Usage: php bin/import_osm.php   — pulls named POIs in OSM_BBOX and upserts them. Safe to re-run.
require __DIR__ . '/../src/app.php';
try {
    $rows = osm_to_listings(osm_fetch());
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . " — Overpass is often busy; try again in a few minutes.\n");
    exit(1);
}
$counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
foreach ($rows as $row) $counts[listing_upsert_osm($row)]++;
echo "inserted {$counts['inserted']}, updated {$counts['updated']}, skipped {$counts['skipped']}\n";
