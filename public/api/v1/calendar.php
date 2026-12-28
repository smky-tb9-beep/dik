<?php
// ?m=YYYY-MM one month of the calendar; ?ramadan=1 the sehri and iftar tables.
require __DIR__ . '/../../../src/app.php';
api_init();
api_require_method('GET');
api_ok(isset($_GET['ramadan']) ? api_ramadan() : api_calendar_month($_GET['m'] ?? null));
