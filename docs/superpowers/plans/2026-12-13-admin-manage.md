# Admin Manage Pages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let the single admin edit, hide, verify and fix everything that is live, take visitor corrections, and check/fix the AI's saved answers.

**Architecture:** Plain PHP pages in `public/` with logic in `src/` (auto-loaded by `src/app.php`), same layout/CSRF/`require_admin()` pattern as `public/admin.php`. Schema changes are re-runnable lines in `schema.sql`. No new dependencies.

**Tech Stack:** PHP 8 (XAMPP), MariaDB 10.4 on port 3307, PHPUnit 9 (`D:\xampp\php\php.exe vendor/bin/phpunit`).

**Spec:** `docs/superpowers/specs/2026-12-13-admin-manage-design.md`

## Global Constraints
- Every admin page: `require_admin()` first; every POST: `csrf_check()`; then `flash()` + `redirect()` (POST-redirect-GET).
- Every user-visible string through `t()` with an Urdu entry in `lang/ur.php` (`I18nTest::test_every_string_has_urdu` enforces it).
- All output through `e()`; free text cells get `dir="auto"`.
- Hide, never hard-delete (except deleting a saved AI answer).
- Schema lines must stay safe to re-run: `CREATE TABLE IF NOT EXISTS`, `ALTER TABLE … ADD COLUMN IF NOT EXISTS`.
- New tables are added to the TRUNCATE list in `tests/TestCase.php`.
- Run the dev DB update after schema edits: `D:\xampp\mysql\bin\mysql.exe -h127.0.0.1 -P3307 -uroot dis --default-character-set=utf8mb4 < schema.sql`.
- Commit straight to `main` after each task, push.

## Review Focus
1. Admin edits an OSM listing, then the importer runs → the edit must stay (Task 2 test `test_edited_osm_listing_survives_reimport`).
2. Correction with only whitespace in every field → rejected, not saved as an empty suggestion (Task 4 test `test_blank_suggestion_rejected`).
3. Correction applied to a listing that was hidden meanwhile → still applies the fields, listing stays hidden (Task 4 test `test_apply_to_hidden_listing_keeps_it_hidden`).
4. Hidden donor asked for by the chat assistant → never shown (Task 6 test `test_hidden_donor_missing_from_assistant`).
5. Admin edits a saved answer to text with Hindi letters or empty text → rejected like a model answer (Task 7 test `test_saved_answer_edit_validates`).

---

### Task 1: Schema changes and shared rate limit

**Files:**
- Modify: `schema.sql` (append), `src/assistant.php` (`assistant_rate_ok`), `tests/TestCase.php`
- Create: `src/rate.php`
- Test: `tests/RateTest.php`

**Interfaces:**
- Produces: `rate_ok(string $scope, string $sessionKey, string $ip, int $perSession, int $perIp): bool` — hourly limits on `assistant_hits`, hashes `APP_SECRET|$scope|s|$sessionKey` and `APP_SECRET|$scope|i|$ip`; records the hit when allowed. `assistant_rate_ok($s, $ip)` becomes `rate_ok('ask', $s, $ip, 30, 100)` and keeps its existing tests' behaviour (its hashes may change; nothing persists across deploys that matters).
- Produces columns: `businesses.verified_at DATETIME NULL`, `donors.hidden TINYINT NOT NULL DEFAULT 0`, `assistant_log.ai TINYINT NOT NULL DEFAULT 0`, `ai_answers.question VARCHAR(300) NULL`, `ai_answers.pinned TINYINT NOT NULL DEFAULT 0`.
- Produces table `suggestions (id INT UNSIGNED AI PK, business_id INT UNSIGNED NOT NULL FK businesses, phone VARCHAR(30) NULL, hours VARCHAR(255) NULL, address VARCHAR(255) NULL, closed TINYINT NOT NULL DEFAULT 0, note VARCHAR(500) NULL, status ENUM('pending','applied','dismissed') NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX(status))`.

- [ ] **Step 1: Failing tests** `tests/RateTest.php`: `test_scopes_are_independent` (5 hits on scope `suggest` with limit 5 → 6th false; scope `ask` same session still true), `test_schema_rerun_is_safe` (running `schema.sql` again through PDO `exec` throws nothing and `SHOW COLUMNS FROM businesses LIKE 'verified_at'` returns one row).
- [ ] **Step 2: Run** `D:\xampp\php\php.exe vendor/bin/phpunit tests/RateTest.php` → FAIL (`rate_ok` undefined).
- [ ] **Step 3: Implement** the schema lines, `src/rate.php`, rewire `assistant_rate_ok`, add `suggestions` to the TRUNCATE list (before `businesses`). Update dev DB.
- [ ] **Step 4: Run full suite** → all pass (existing `AssistantEndpointTest` limits still 30/100).
- [ ] **Step 5: Commit** `feat(admin): schema for manage pages; shared rate_ok`.

### Task 2: Listing admin functions

**Files:**
- Modify: `src/admin.php`
- Test: `tests/AdminManageTest.php`

**Interfaces:**
- Produces:
  - `listing_admin_update(int $id, array $data): void` — validates only keys present among `name, category, area, phone, address, hours, description, lat, lng` via `listing_clean`; empty `phone` allowed (stores NULL, `phone_norm` NULL); sets `phone_norm`; sets `source='admin'` when it was `osm`. Unknown id → `InvalidArgumentException(t('Not found.'))`.
  - `listing_verify(int $id): void` — `verified_at = NOW()`.
  - `admin_listings(array $f, int $page = 1, int $perPage = 25): array` returns `['items' => rows, 'total' => int]`. Filters `$f`: `q` (LIKE on name/area/address, OR `phone_norm = normalize_phone(q)` when that is non-null), `category`, `status` (`live`=approved, `hidden`=rejected, `pending`), `source`, `no_phone` (truthy → phone NULL or ''), `unverified` (truthy → verified_at NULL). Order by name, id.
  - `admin_quality_counts(): array` → `['no_phone' => int, 'other' => int, 'unverified' => int, 'corrections' => int]`, counting live listings only; `corrections` = pending suggestions.
- [ ] **Step 1: Failing tests**: `test_update_validates_and_saves` (bad category → exception; good edit changes name/area), `test_update_partial_keys_only` (sending only `hours` leaves name), `test_empty_phone_clears_it`, `test_edited_osm_listing_survives_reimport` (row with `source='osm', osm_id='node/1'`; update name; `listing_upsert_osm([...'osm_id'=>'node/1','name'=>'Old'...])` returns `'skipped'`, name unchanged), `test_verify_sets_date`, `test_filters` (no_phone, unverified, source, status hidden, q by phone `0300 1234567` finds `03001234567`), `test_quality_counts`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** `tests/AdminManageTest.php` → PASS; full suite → PASS.
- [ ] **Step 5: Commit** `feat(admin): listing update, verify, filters, quality counts`.

### Task 3: Tabs, Listings page, verified badge

**Files:**
- Create: `public/admin_manage.php`
- Modify: `src/admin.php` (`admin_tabs`), `public/admin.php`, `public/admin_listings.php`, `public/admin_mandi.php` (call `admin_tabs`), `public/business.php` (badge), `public/style.css` (`.admin-tabs`, `.badge-verified`), `lang/ur.php`
- Test: `tests/AdminPagesTest.php`

**Interfaces:**
- Consumes: Task 2 functions.
- Produces: `admin_tabs(string $current): string` — `<nav class="admin-tabs" aria-label="Admin">` with links to `admin.php, admin_manage.php, admin_posts.php, admin_donors.php, admin_assistant.php, admin_listings.php, admin_mandi.php`; current gets `aria-current="page"`. (Tasks 5–7 create the remaining pages.)
- `admin_manage.php`: GET list with a filter form (q, category, status, source, no_phone, unverified checkboxes) and pager; `?edit=ID` shows the edit form; POST `action` ∈ `save | hide | restore | verify`.
- Badge copy: `✓ Verified · checked {date}` with `fmt_date`.
- [ ] **Step 1: Failing tests**: `test_admin_tabs_marks_current`; `test_guest_gets_403_on_admin_pages` (curl GET `http://localhost/DIS/public/{page}` for each of the 7 admin pages → 403; skip if Apache unreachable, as `AssistantWidgetTest` does).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** pages and badge; add Urdu strings.
- [ ] **Step 4: Run full suite** → PASS (incl. `test_every_string_has_urdu`).
- [ ] **Step 5: Commit** `feat(admin): tabs, listings manage page, verified badge`.

### Task 4: Suggest a correction

**Files:**
- Create: `src/suggestions.php`, `public/suggest.php`
- Modify: `public/business.php` (link), `public/admin.php` (quality card + Corrections section + actions), `lang/ur.php`
- Test: `tests/SuggestionsTest.php`

**Interfaces:**
- Consumes: `rate_ok`, `listing_admin_update`, `listing_set_status`, `admin_quality_counts`.
- Produces:
  - `suggestion_create(int $businessId, array $d): int` — fields `phone, hours, address, closed, note`; trimmed; at least one of phone/hours/address/closed/note required else `InvalidArgumentException(t('Please fill in at least one field.'))`; phone, when given, must pass `normalize_phone`; lengths 30/255/255/500; business must exist and be approved or `t('Not found.')`.
  - `suggestions_pending(): array` — rows joined with the business's current `name, phone, hours, address, status`.
  - `suggestion_apply(int $id): void` — `listing_admin_update` with only the non-empty fields of phone/hours/address; `closed` → `listing_set_status(…,'rejected')`; status `applied`. Not pending → `t('Not found.')`.
  - `suggestion_dismiss(int $id): void` — status `dismissed`.
- `suggest.php`: GET form for `?id=`; POST checks CSRF, `rate_ok('suggest', session_id(), REMOTE_ADDR, 5, 20)` (over → `t('Too many corrections sent. Please try again later.')`), then create, flash `t('Thank you! We will check it.')`, redirect to `business.php?id=`.
- [ ] **Step 1: Failing tests**: `test_blank_suggestion_rejected` (all fields `'  '`), `test_bad_phone_rejected`, `test_nothing_changes_until_applied`, `test_apply_copies_only_filled_fields` (suggest phone only → hours unchanged), `test_closed_hides_listing`, `test_dismiss_leaves_listing`, `test_apply_to_hidden_listing_keeps_it_hidden`, `test_counts_include_pending_corrections`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement**; Corrections section shows current → suggested per filled field with Apply / Dismiss buttons; quality card links: `admin_manage.php?no_phone=1&status=live`, `?category=other&status=live`, `?unverified=1&status=live`, `#corrections`.
- [ ] **Step 4: Run full suite** → PASS.
- [ ] **Step 5: Commit** `feat(admin): visitor corrections and data-quality card`.

### Task 5: Jobs & notices

**Files:**
- Create: `public/admin_posts.php`
- Modify: `src/jobs.php`, `src/notices.php`, `lang/ur.php`
- Test: `tests/AdminPostsTest.php`

**Interfaces:**
- Produces: `job_clean(array $d): array` (the rules now in `job_create`, returns title/employer/area/description/contact/expires_at); `job_update(int $id, array $d): void`; `notice_clean(string $title, string $body, string $expiresAt): array` (rules from `notice_create`); `notice_update(int $id, string $title, string $body, string $expiresAt): void`; `admin_posts(string $table): array` (all rows of `jobs` or `notices`, newest first, with `u.name AS user_name`). `job_create`/`notice_create` call the clean functions.
- Page: two tables (title, by, status, ends on, Edit, Take down/Restore via existing `job_set_status`/`notice_set_status`); `?edit=job:ID` / `?edit=notice:ID` form.
- [ ] **Step 1: Failing tests**: `test_job_update_uses_create_rules` (title of 3 chars → same message as create), `test_job_update_saves`, `test_notice_update_saves`, `test_admin_posts_lists_expired_and_hidden`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run full suite** → PASS (existing `JobsTest`, `NoticesTest` unchanged).
- [ ] **Step 5: Commit** `feat(admin): manage jobs and notices`.

### Task 6: Donors

**Files:**
- Create: `public/admin_donors.php`
- Modify: `src/donors.php`, `lang/ur.php`
- Test: `tests/AdminDonorsTest.php`

**Interfaces:**
- Produces: `donor_set_hidden(int $donorId, bool $hidden): void`; `donors_admin(): array` (all donors with `u.name`, ordered by name). `donors_search` adds `d.hidden = 0`.
- [ ] **Step 1: Failing tests**: `test_hidden_donor_missing_from_search`, `test_hidden_donor_missing_from_assistant` (`assistant_answer('O+ blood', null)` lacks the donor's area), `test_restore_shows_again`, `test_hiding_keeps_available_flag`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** page (table + Hide/Restore).
- [ ] **Step 4: Run full suite** → PASS.
- [ ] **Step 5: Commit** `feat(admin): hide and restore donors`.

### Task 7: Assistant admin

**Files:**
- Create: `public/admin_assistant.php`
- Modify: `src/ai.php`, `src/assistant.php` (`assistant_log`), `public/ask.php`, `public/admin.php` (remove unanswered section), `lang/ur.php`
- Test: `tests/AdminAssistantTest.php`

**Interfaces:**
- Produces:
  - `assistant_log(string $q, string $intent, bool $understood, bool $ai = false): void`; `assistant_unanswered()` rows gain `ai` (1 if any matching log row had ai=1).
  - `ask.php`: log after deciding the answer, passing `$ai = true` when the AI text was shown.
  - `ai_answer` stores `question` (scrubbed, max 300) on save; expiry cleanup skips `pinned = 1`.
  - `ai_saved(int $limit = 100): array` (question, answer, created_at, pinned, q_hash; pinned first, then newest).
  - `ai_saved_update(string $hash, string $answer): void` — trims; empty or Devanagari → `InvalidArgumentException(t('Please enter a valid answer.'))`; max 1200; sets `pinned = 1`.
  - `ai_saved_delete(string $hash): void`.
  - `ai_usage_days(int $days = 7): array` — `[['day' => 'Y-m-d', 'calls' => int, 'reused' => int], …]` newest first, missing days as zeros.
- [ ] **Step 1: Failing tests**: `test_ai_flag_logged_and_listed`, `test_question_stored_with_saved_answer`, `test_pinned_answer_survives_expiry`, `test_saved_answer_edit_validates`, `test_edit_pins_and_is_served` (after edit, `ai_answer` with a fake request returns the edited text and the fake is not called), `test_delete_removes`, `test_usage_days_fills_gaps`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** page: usage table, unanswered table with "AI answered" column, saved answers with inline edit form and Delete.
- [ ] **Step 4: Run full suite** → PASS.
- [ ] **Step 5: Commit** `feat(admin): assistant page — usage, unanswered, saved answers`.

### Task 8: Browser check

- [ ] **Step 1:** Log in in a headless browser session as a temporary admin `qa-admin@dis.local` created in the dev DB for this check and deleted afterwards (never touch the owner's `admin@dis.local`), visit every admin page plus `suggest.php` and a business page, desktop 1280 and phone 390 widths, English and `?lang=ur`. Screenshot each; fix overflow, broken layout or console errors.
- [ ] **Step 2:** Full suite → PASS. Commit any fixes `fix(admin): layout from browser check`.
