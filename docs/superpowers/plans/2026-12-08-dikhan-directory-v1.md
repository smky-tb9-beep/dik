# D.I. Khan Directory (v1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A local business directory and community site for D.I. Khan city. The directory starts filled from OpenStreetMap. Owners can add or claim their business, uploading a photo as proof, and an admin approves everything by hand. The site also has a live weather and prayer-time card and a notice board.

**Architecture:** Plain PHP 8.0 pages served by XAMPP's Apache from `public/`. Shared logic lives in small function files in `src/`, which the pages `require`. There is no framework and no router. All data goes through one PDO connection to MySQL. External APIs (Overpass, Open-Meteo, AlAdhan) are called server-side and cached to files.

**Tech Stack:** PHP 8.0.30 (XAMPP), MySQL/MariaDB (XAMPP), PDO, PHPUnit 9.6 via Composer, vanilla HTML/CSS/JS. No other dependencies.

**Spec:** No separate spec exists. Scope comes from the Dec 7 2026 research into districtpaharpur.com, summarized here:
- **In v1:**
  - Directory seeded from OpenStreetMap
  - Search and filter by category
  - Business detail page
  - Email/password accounts
  - "Add your business" with a proof photo
  - "Claim this business"
  - Owner editing of their own listing
  - Notice board
  - Weather card and Hanafi prayer-time card
  - Admin review queue
- **Out of v1:**
  - Google sign-in
  - Jafaria timetable (needs the printed timetable typed in)
  - Premium/payments
  - Reviews and points
  - Jobs, mandi rates and blood donors
  - Urdu UI. Urdu *data* must still work.
  - PWA install

## Global Constraints

- PHP **8.0** only: no enums, no `readonly`, no `never` return type, no first-class callable syntax (all PHP 8.1+).
- DB charset `utf8mb4`, collation `utf8mb4_unicode_ci`, on every table and on the PDO DSN (`charset=utf8mb4`).
- Every SQL query uses PDO prepared statements. No string-built SQL with user input.
- Every output of user or OSM data goes through `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
- Every POST form carries a CSRF token, checked with `csrf_check()` before any write.
- Passwords use `password_hash(PASSWORD_DEFAULT)` and `password_verify` only.
- Proof photos are stored in `storage/proofs/`, outside `public/`, and are only served to admins via `public/proof.php`.
- Timezone `Asia/Karachi` (set in `config.php` via `date_default_timezone_set`).
- City centre coordinates: `DIK_LAT = 31.8313`, `DIK_LNG = 70.9017`. OSM import bbox (south, west, north, east): `31.75, 70.80, 31.92, 71.00`.
- Do not copy districtpaharpur.com's data, text or branding. Do not scrape Google Maps.
- Site name placeholder: `DIS — D.I. Khan Directory` (constant `SITE_NAME` in `config.php`).
- App URL during development: `http://localhost/DIS/public/`.

## Review Focus

1. **Re-running the OSM import:** this must not create duplicates or overwrite a listing an owner has claimed or edited. Update only rows where `source='osm' AND owner_id IS NULL` (test in Task 2).
2. **Overpass, Open-Meteo or AlAdhan down or slow:** the home page must still load. Use a 5 s timeout, fall back to the stale cache, then hide the card (test in Task 4).
3. **Uploaded "photo" that is not an image** (a `.php` renamed to `.jpg`, an oversized file, an empty upload): reject it. Never write it under `public/` (test in Task 6).
4. **Same user claiming twice, or claiming a listing that already has an owner:** reject with a clear message. When an admin approves one claim, the other pending claims on that business become rejected (tests in Tasks 7 and 9).
5. **Urdu names and search terms:** they must store, search and display unmangled (test in Task 3).

---

## File Structure

```
DIS/
  composer.json            phpunit dev-dep, autoload "files" for src/*.php
  config.php               DB creds (env-overridable), constants above
  schema.sql               all tables, idempotent (CREATE TABLE IF NOT EXISTS)
  .gitignore               vendor/, storage/
  src/
    db.php                 db(): PDO
    view.php               e(), layout_header(), layout_footer(), flash()
    auth.php               users, sessions, CSRF, require_login/admin
    phone.php              normalize_phone()
    osm.php                Overpass query + mapping to listing rows
    listings.php           search, get, create, upsert_osm, owner update
    upload.php             store_proof_photo()
    claims.php             claim create/approve/reject
    notices.php            notice create/list/approve
    widgets.php            cached_json(), weather_now(), prayer_today()
  bin/
    import_osm.php         CLI: fetch + upsert
    make_admin.php         CLI: php bin/make_admin.php email@x
  public/
    style.css
    index.php              home: weather + prayer + search box + latest notices
    directory.php          search results / category filter
    business.php           detail + "Claim this business" link
    add.php                add-business form
    claim.php              claim form
    my.php                 owner: list + edit own businesses
    notices.php            list + post notice
    login.php register.php logout.php
    admin.php              review queues
    proof.php              admin-only proof image streamer
  storage/proofs/  storage/cache/   (git-ignored, created at runtime)
  tests/
    bootstrap.php          uses DB `dis_test`, reloads schema.sql, truncates
    *Test.php
```

## Data Model (`schema.sql`)

| table | columns |
|---|---|
| `users` | `id` PK AI, `name` varchar(100), `email` varchar(190) UNIQUE, `password_hash` varchar(255), `area` varchar(100), `is_admin` tinyint default 0, `created_at` datetime default CURRENT_TIMESTAMP |
| `businesses` | `id` PK AI, `name` varchar(200), `category` varchar(50), `area` varchar(100) NULL, `phone` varchar(30) NULL, `phone_norm` varchar(15) NULL INDEX, `address` varchar(255) NULL, `lat` decimal(9,6) NULL, `lng` decimal(9,6) NULL, `hours` varchar(255) NULL, `description` text NULL, `owner_id` FK users NULL, `status` enum('pending','approved','rejected') default 'pending', `source` enum('osm','owner','admin'), `osm_id` varchar(30) NULL UNIQUE, `proof_photo` varchar(100) NULL, `created_at`, `updated_at` datetime ON UPDATE CURRENT_TIMESTAMP; FULLTEXT is **not** used (it handles Urdu poorly), so search uses `LIKE` |
| `claims` | `id`, `business_id` FK, `user_id` FK, `note` text, `status` enum('pending','approved','rejected') default 'pending', `created_at`; UNIQUE(`business_id`,`user_id`) |
| `notices` | `id`, `user_id` FK, `title` varchar(150), `body` text, `status` enum('pending','approved','rejected') default 'pending', `expires_at` date, `created_at` |

Categories (constant `CATEGORIES` in `config.php`, key ⇒ English label): `doctor, hospital, pharmacy, school, college, bank, restaurant, grocery, clothing, mobile, electronics, hardware, beauty, mosque, government, transport, hotel, other`.

---

### Task 1: Scaffold, config, schema, DB connection

**Files:**
- Create: `composer.json`, `config.php`, `schema.sql`, `.gitignore`, `src/db.php`, `src/view.php`, `tests/bootstrap.php`, `phpunit.xml`
- Test: `tests/DbTest.php`

**Interfaces:**
- Produces: `db(): PDO` (singleton, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, utf8mb4). `e(?string $s): string`. `layout_header(string $title): void`, `layout_footer(): void`. `flash(?string $msg = null): ?string` (set when an argument is given, else read-and-clear from the session).
- `config.php` reads `getenv('DB_NAME') ?: 'dis'` (and likewise host `127.0.0.1`, user `root`, pass `''`), starts the session if none is active, and defines the constants in Global Constraints plus `CATEGORIES`.
- `tests/bootstrap.php`: `putenv('DB_NAME=dis_test')`, creates the DB if missing, runs `schema.sql`, and gives `tests/TestCase.php` a `setUp()` that truncates all tables (FK checks off).

- [ ] **Step 1:** `git init`, then `composer require --dev phpunit/phpunit:^9.6`. Set the autoload `files` list to every `src/*.php`.
- [ ] **Step 2: Write the failing test.** `DbTest::test_tables_exist` asserts that `SHOW TABLES` contains `users, businesses, claims, notices`. `DbTest::test_utf8mb4_roundtrip` inserts the user name `'ڈیرہ اسماعیل خان'` and reads back the identical string.
- [ ] **Step 3:** Run `vendor/bin/phpunit`. Expected: FAIL.
- [ ] **Step 4:** Implement the files above.
- [ ] **Step 5:** Run `vendor/bin/phpunit`. Expected: PASS. Also run `mysql -u root < schema.sql` against DB `dis`.
- [ ] **Step 6:** Commit: `feat: scaffold, schema, db connection`.

### Task 2: OSM import

**Files:**
- Create: `src/phone.php`, `src/osm.php`, `bin/import_osm.php`. Modify: `src/listings.php` (create).
- Test: `tests/PhoneTest.php`, `tests/OsmTest.php`, `tests/fixtures/overpass_sample.json` (hand-written, about 6 elements)

**Interfaces:**
- Produces:
  - `normalize_phone(?string $raw): ?string`. Returns 11-digit `03XXXXXXXXX` for mobiles and digits-only for landlines, or `null` if fewer than 7 digits.
  - `osm_query(): string`. Builds the Overpass QL string.
  - `osm_fetch(): array`. Does the HTTP POST to `https://overpass-api.de/api/interpreter` with a 60 s timeout and throws `RuntimeException` on failure.
  - `osm_to_listings(array $overpassJson): array`. Pure function that returns a list of rows with keys `osm_id, name, category, phone, address, lat, lng, hours`.
  - `listing_upsert_osm(array $row): string`. Returns `'inserted' | 'updated' | 'skipped'`.
- Overpass query: within the bbox, `nwr` that has `name` and one of `amenity`, `shop`, `healthcare`, `office`, `craft`, with `out center tags;`.
- `osm_id` = `"{type}/{id}"` (e.g. `node/123`). Lat/lng come from `lat/lon`, or from `center` for ways and relations.
- Map the category from tags in this order: `healthcare|amenity=doctors|clinic`→doctor, `amenity=hospital`→hospital, `amenity=pharmacy`→pharmacy, `amenity=school`→school, `amenity=college|university`→college, `amenity=bank`→bank, `amenity=restaurant|cafe|fast_food`→restaurant, `shop=supermarket|convenience|general`→grocery, `shop=clothes|tailor|fabric`→clothing, `shop=mobile_phone`→mobile, `shop=electronics`→electronics, `shop=hardware|doityourself`→hardware, `shop=beauty|hairdresser`→beauty, `amenity=place_of_worship`→mosque, `office=government|amenity=townhall|police`→government, `amenity=bus_station|fuel`→transport, `tourism=hotel|guest_house`→hotel, else `other`.
- The name prefers `name:en`, then `name`. Phone is `phone` or `contact:phone`. Address joins `addr:street` and `addr:city`. Hours come from `opening_hours`.
- Upsert: insert with `source='osm', status='approved'`. If the `osm_id` exists **and** `source='osm' AND owner_id IS NULL`, update; otherwise skip.

- [ ] **Step 1: Write failing tests:**
  - `PhoneTest`: `'+92 300 1234567'`→`'03001234567'`, `'0300-1234567'`→`'03001234567'`, `'923001234567'`→`'03001234567'`, `'0966 712345'`→`'0966712345'`, `'12'`→`null`, `null`→`null`.
  - `OsmTest::test_maps_fixture`: the fixture yields the expected count. A node pharmacy maps to `category='pharmacy'`, `osm_id='node/…'`. A way uses `center` lat/lng. An element with no name is excluded.
  - `OsmTest::test_upsert_idempotent`: upserting the same row twice gives `'inserted'` then `'updated'`, and the row count stays 1.
  - `OsmTest::test_upsert_skips_owned`: after setting `owner_id`, an upsert returns `'skipped'` and the name is unchanged.
- [ ] **Step 2:** Run the tests. Expected: FAIL.
- [ ] **Step 3:** Implement. `bin/import_osm.php` prints `inserted N, updated N, skipped N`.
- [ ] **Step 4:** Run the tests. Expected: PASS. Then run `php bin/import_osm.php` once for real and check the output has `inserted` > 0.
- [ ] **Step 5:** Commit: `feat: OSM import`.

### Task 3: Directory pages

**Files:**
- Modify: `src/listings.php`. Create: `public/style.css`, `public/directory.php`, `public/business.php`
- Test: `tests/ListingsTest.php`

**Interfaces:**
- Produces:
  - `listing_search(?string $q, ?string $category, int $page = 1, int $perPage = 20): array`. Returns `['items' => array, 'total' => int]`. Only `status='approved'`, ordered by `name`. `$q` matches `name`, `area` or `address` via `LIKE %q%`. An unknown category is ignored.
  - `listing_get(int $id): ?array`. Returns approved listings only, or `null`.
- `business.php` shows the fields, an OpenStreetMap link `https://www.openstreetmap.org/?mlat=..&mlon=..#map=18/..` and a `tel:` link. If `owner_id` is null, it shows "Is this your business? Claim it" linking to `claim.php?id=`.

- [ ] **Step 1: Write failing tests:**
  - `test_search_by_name`
  - `test_filter_category`
  - `test_pending_hidden` (a pending row is absent from search and `listing_get` returns null)
  - `test_pagination` (25 rows, page 2 has 5 items, total is 25)
  - `test_urdu_search` (name `'شفا میڈیکل اسٹور'`, query `'شفا'`, found)
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement the functions and pages. Use a mobile-first, single-column layout in `style.css`.
- [ ] **Step 4:** Run the tests. Expected: PASS. Open `http://localhost/DIS/public/directory.php?q=` and check that results render.
- [ ] **Step 5:** Commit: `feat: directory search and detail`.

### Task 4: Weather and prayer widgets, home page

**Files:**
- Create: `src/widgets.php`, `public/index.php`
- Test: `tests/WidgetsTest.php`

**Interfaces:**
- Produces:
  - `cached_json(string $url, int $ttlSeconds, ?callable $fetch = null): ?array`. Caches to `storage/cache/` with filename `sha1($url).json`. The default `$fetch` is a curl GET with a 5 s timeout that returns a string, or `null` on failure. Logic:
    - fresh cache → return it
    - otherwise fetch and save on success → return the new data
    - fetch fails → return the stale cache if one exists
    - no cache either → `null`
  - `weather_now(): ?array`. Returns `['temp' => float, 'code' => int, 'label' => string]`. The URL is `https://api.open-meteo.com/v1/forecast?latitude=31.8313&longitude=70.9017&current=temperature_2m,weather_code&timezone=Asia/Karachi` with a TTL of 1800.
  - `prayer_today(): ?array`. Returns `['Fajr','Sunrise','Dhuhr','Asr','Maghrib','Isha']` mapped to `'HH:MM'`. The URL is `https://api.aladhan.com/v1/timings/{d-m-Y}?latitude=31.8313&longitude=70.9017&method=1&school=1` with a TTL of 86400.
- Weather code labels: 0 Clear, 1–3 Partly cloudy, 45/48 Fog, 51–67 Rain, 71–77 Snow, 80–82 Showers, 95–99 Thunderstorm, else "—".
- `index.php` shows the cards (each hidden when its value is null), a search box posting to `directory.php`, the category grid, and the 5 latest approved notices (the notices query comes in Task 8, so leave a placeholder call guarded by `function_exists`).

- [ ] **Step 1: Write failing tests** (inject `$fetch`, use a temp cache dir via the constant `CACHE_DIR` overridable in bootstrap):
  - `test_fresh_cache_skips_fetch` (the fetch closure counts calls and is called 0 times)
  - `test_stale_cache_used_when_fetch_fails`
  - `test_null_when_no_cache_and_fetch_fails`
  - `test_weather_label` (code 2 → `'Partly cloudy'`)
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests. Expected: PASS. Load `index.php` and check that both cards show real values. Then set an invalid host in the URL and check that the page still loads.
- [ ] **Step 5:** Commit: `feat: weather and prayer cards, home page`.

### Task 5: Accounts

**Files:**
- Create: `src/auth.php`, `public/register.php`, `public/login.php`, `public/logout.php`, `bin/make_admin.php`
- Test: `tests/AuthTest.php`

**Interfaces:**
- Produces:
  - `user_register(string $name, string $email, string $password, string $area): int`. Throws `InvalidArgumentException` with a user-facing message on these errors: invalid email, password < 8 chars, empty name or area, email already registered.
  - `user_login(string $email, string $password): bool`. Sets `$_SESSION['uid']` and calls `session_regenerate_id(true)`.
  - `user_logout(): void`.
  - `current_user(): ?array`.
  - `require_login(): array`. Redirects to `login.php?next=` and exits if there is no user.
  - `require_admin(): array`. Responds 403 and exits if the user is not an admin.
  - `csrf_token(): string`. `csrf_field(): string` returns the hidden input HTML. `csrf_check(): void` responds 400 and exits on a mismatch, using `hash_equals`.
- `logout.php` is POST-only with CSRF.

- [ ] **Step 1: Write failing tests:**
  - `test_register_hashes_password` (the stored hash ≠ plain, and `password_verify` is true)
  - `test_duplicate_email_rejected` (the email check is case-insensitive: `A@x.com` vs `a@x.com`)
  - `test_short_password_rejected`
  - `test_login_wrong_password_false`
  - `test_login_sets_session`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Lower-case emails before storing.
- [ ] **Step 4:** Run the tests. Expected: PASS. Register in the browser, then run `php bin/make_admin.php you@example.com`.
- [ ] **Step 5:** Commit: `feat: accounts and csrf`.

### Task 6: Add a business

**Files:**
- Create: `src/upload.php`, `public/add.php`. Modify: `src/listings.php`
- Test: `tests/AddBusinessTest.php`, `tests/fixtures/tiny.jpg`, `tests/fixtures/fake.jpg` (PHP text renamed to .jpg)

**Interfaces:**
- Consumes: `require_login()`, `csrf_check()`, `normalize_phone()`.
- Produces:
  - `store_proof_photo(array $file): string`. The argument is a `$_FILES` entry. Returns the stored filename (`bin2hex(random_bytes(16)).{jpg|png|webp}`). Validates:
    - `UPLOAD_ERR_OK`
    - size ≤ 5 MB
    - `finfo` MIME in `image/jpeg, image/png, image/webp`
    - `getimagesize()` succeeds

    Throws `InvalidArgumentException` otherwise. In tests, use `rename` instead of `move_uploaded_file` behind the constant `UPLOAD_TEST_MODE`. Shortcut, noted in code.
  - `listing_find_by_phone(string $phoneNorm): ?array`. Returns any status except rejected.
  - `listing_create(array $data, int $ownerId, string $proofPhoto): int`. Inserts with `source='owner', status='pending'`. Required keys: `name`, `category` (must be a key of `CATEGORIES`), `area`, `phone`. Optional keys: `address`, `lat`, `lng`, `hours`, `description`.
- `add.php` is a single form, not the 7-step wizard (YAGNI). Fields: the keys above plus the proof photo. A "Use my location" button fills lat/lng via `navigator.geolocation`. If `listing_find_by_phone` matches, show "This number is already listed: {name}. Claim it instead" with a link, and do not insert. A user must have `area` set, which registration already guarantees.

- [ ] **Step 1: Write failing tests:**
  - `test_rejects_non_image` (`fake.jpg` throws)
  - `test_rejects_oversize` (`size` = 6 MB throws)
  - `test_accepts_jpeg` (the file exists in `storage/proofs/` and not under `public/`)
  - `test_create_is_pending` (absent from `listing_search`)
  - `test_find_by_phone_matches_normalized` (stored `0300-1234567`, lookup `normalize_phone('+923001234567')` finds it)
  - `test_invalid_category_rejected`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests. Expected: PASS. Submit the form in the browser with a real photo.
- [ ] **Step 5:** Commit: `feat: add business with proof photo`.

### Task 7: Claim a listing and edit owned listings

**Files:**
- Create: `src/claims.php`, `public/claim.php`, `public/my.php`. Modify: `src/listings.php`
- Test: `tests/ClaimsTest.php`

**Interfaces:**
- Produces:
  - `claim_create(int $businessId, int $userId, string $note): int`. Throws `InvalidArgumentException` when:
    - the business doesn't exist or isn't approved
    - the business already has an owner
    - the note is under 20 chars
    - this user already has a pending claim on it (the UNIQUE key; catch the duplicate and turn it into the message)
  - `claim_for_user(int $businessId, int $userId): ?array`.
  - `listings_owned_by(int $userId): array`.
  - `listing_owner_update(int $id, int $userId, array $data): void`. Allowed keys are `phone, hours, description, address` only. Throws if `owner_id ≠ $userId`.
- `claim.php` shows "Your claim is being reviewed" when a pending claim exists. `my.php` lists owned listings, each with an edit form.

- [ ] **Step 1: Write failing tests:**
  - `test_claim_created_pending`
  - `test_cannot_claim_owned`
  - `test_cannot_claim_twice`
  - `test_short_note_rejected`
  - `test_owner_update_changes_allowed_fields_only` (passing `name` leaves it unchanged)
  - `test_non_owner_update_throws`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: claim listing and owner edit`.

### Task 8: Notice board

**Files:**
- Create: `src/notices.php`, `public/notices.php`. Modify: `public/index.php` (remove the `function_exists` guard)
- Test: `tests/NoticesTest.php`

**Interfaces:**
- Produces:
  - `notice_create(int $userId, string $title, string $body, string $expiresAt): int`. Title is 5–150 chars and body 10–2000 chars. `expires_at` is a `Y-m-d` date between today and today + 60 days. Status is pending.
  - `notices_active(int $limit = 20): array`. Returns approved notices with `expires_at >= CURDATE()`, newest first, joined with the poster's name.

- [ ] **Step 1: Write failing tests:**
  - `test_pending_not_listed`
  - `test_expired_not_listed`
  - `test_expiry_over_60_days_rejected`
  - `test_newest_first`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: notice board`.

### Task 9: Admin review

**Files:**
- Create: `public/admin.php`, `public/proof.php`. Modify: `src/listings.php`, `src/claims.php`, `src/notices.php`
- Test: `tests/AdminTest.php`

**Interfaces:**
- Consumes: `require_admin()`, all earlier tasks.
- Produces:
  - `listing_set_status(int $id, string $status): void`. Status must be `approved|rejected`. On approve, a `source='owner'` listing gets `owner_id` = its creator, which `listing_create` already stores.
  - `claim_decide(int $claimId, bool $approve): void`. Runs in a transaction. Approve sets `businesses.owner_id`, sets the claim to approved, and sets every other pending claim on the same business to rejected. Reject sets only this claim to rejected.
  - `notice_set_status(int $id, string $status): void`.
  - `admin_queue(): array`. Returns `['businesses' => [...pending], 'claims' => [...pending with business name and user name/email], 'notices' => [...pending]]`.
- `admin.php` shows three tables, each row with Approve/Reject POST buttons (CSRF). Pending businesses show a proof thumbnail via `proof.php?f=`.
- `proof.php` calls `require_admin()` and validates `f` with `/^[a-f0-9]{32}\.(jpg|png|webp)$/` (no path traversal). It then streams the file with the correct `Content-Type`, or returns 404.

- [ ] **Step 1: Write failing tests:**
  - `test_approve_listing_makes_it_searchable`
  - `test_approve_claim_sets_owner_and_rejects_others` (two users claim, approve the first, the second becomes `'rejected'`)
  - `test_reject_claim_leaves_owner_null`
  - `test_approve_notice_lists_it`
  - `test_queue_contains_only_pending`
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the tests. Expected: PASS. Then check by hand:
  - as a non-admin, `admin.php` and `proof.php` both return 403
  - `proof.php?f=../config.php` returns 404
- [ ] **Step 5:** Commit: `feat: admin review queue`.

### Task 10: End-to-end smoke check

**Files:** none new, unless fixes are needed.

- [ ] **Step 1:** Run `vendor/bin/phpunit`. Expected: all PASS.
- [ ] **Step 2:** Walk through in the browser:
  - register user A, then add a business
  - as admin, approve it, and check it now shows in the directory
  - as user B, claim an OSM listing, then approve the claim as admin
  - as B, edit hours in `my.php` and check the change shows on `business.php`
  - post a notice, approve it, and check it shows on home
- [ ] **Step 3:** Load the pages with the browser-automation skill and check for no console errors and no PHP warnings in `D:\xampp\apache\logs\error.log`.
- [ ] **Step 4:** Commit: `chore: v1 smoke-tested`.
