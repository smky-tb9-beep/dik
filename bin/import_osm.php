<?php
// Usage: php bin/import_osm.php   — pulls named POIs in OSM_BBOX and upserts them.
require __DIR__ . '/../src/app.php';
$counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0];
foreach (osm_to_listings(osm_fetch()) as $row) $counts[listing_upsert_osm($row)]++;
echo "inserted {$counts['inserted']}, updated {$counts['updated']}, skipped {$counts['skipped']}\n";
