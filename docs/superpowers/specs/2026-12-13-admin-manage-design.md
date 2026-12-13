# Admin "Manage" pages, corrections and Assistant admin — Design

Date: 2026-12-13 · Status: approved in chat, awaiting spec review

## Why
The admin panel is only an inbox: it approves or rejects new submissions. Once something is live it cannot be
edited, hidden or checked. Only 7 of 77 listings have a phone number, so the admin also needs a way to find and
fill gaps, and visitors need a way to send corrections. The AI fallback (saved answers, daily cap) needs a page
where its answers can be checked and fixed.

## Decisions already made
- One admin: the site owner. No per-admin history, no Users tab.
- Hide, never hard-delete (everything can be restored). No merging: hide the duplicate.
- Do not import other directories' data (aqsacloud is Google Places data). Data grows through OSM, owners,
  visitor corrections and the admin's own checks.
- Saved AI answers store the question text (same privacy level as the 30-day unanswered log).
- Weekly automatic OSM import: later, on the live server.

## Navigation
`admin_tabs(string $current)` renders one tab row on every admin page:
Review queue (`admin.php`) · Listings (`admin_manage.php`) · Jobs & notices (`admin_posts.php`) ·
Donors (`admin_donors.php`) · Assistant (`admin_assistant.php`) · Add listings (`admin_listings.php`) ·
Mandi (`admin_mandi.php`). Every admin page keeps the existing admin check and CSRF check on POST.

## 1. Listings (`admin_manage.php`)
- Table: name, category, area, phone, source, status, verified date; 25 per page.
- Search box matches name, area, address or phone (digits normalized with `normalize_phone`).
- Filters (GET, combinable): category, status (live / hidden / pending), source (osm / owner / admin),
  `no_phone=1`, `unverified=1`.
- Row actions (POST): Edit (link), Hide / Restore, Mark verified.
- Edit page (`admin_manage.php?edit=ID`): all fields (name, category, area, phone, address, hours, description,
  lat, lng). Validation reuses `listing_clean`; phone is optional for the admin (as in `listing_admin_create`).
- `listing_admin_update(int $id, array $data)` validates and saves only the keys present in `$data`
  (full edit form sends all; a correction sends only its filled fields).
- **Edits survive re-import:** `listing_admin_update` sets `source = 'admin'` on rows that were `osm`.
  `listing_upsert_osm` already skips any row whose source is not `osm`.
- Hide = `status 'rejected'`; Restore = `status 'approved'` (existing `listing_set_status`).

## 2. Verified badge
- New column `businesses.verified_at DATETIME NULL`.
- "Mark verified" sets it to now. Editing does not clear it (the admin decides).
- Public business page shows "✓ Verified · checked {date}" when set (Urdu translation, Urdu date format).

## 3. Suggest a correction
- Business page gets a "Suggest a correction" link opening a form on `suggest.php?id=ID`: phone, hours, address,
  "This place has closed permanently" checkbox, note (max 500). At least one field must be filled.
- No login needed. CSRF token, plus limits of 5 per hour per session and 20 per hour per IP, using the
  existing hashed-hits table through a generalised `rate_ok($scope, $sessionKey, $ip, $perSession, $perIp)`
  (the assistant keeps its 30/100 limits through the same function).
- New table `suggestions` (business_id, phone, hours, address, closed, note, status pending/applied/dismissed,
  created_at). No IP or user stored.
- Review queue gets a "Corrections (n)" section: current value next to suggested value per field.
  Apply copies only the filled fields through `listing_admin_update` (so the same validation applies, and the
  listing becomes `admin`-sourced); `closed` hides the listing. Dismiss changes nothing on the listing.

## 4. Data-quality card
On top of the Review queue: counts of live listings with no phone, in category "other", not verified, and
pending corrections. Each count links to the matching filtered Listings view (or the Corrections section).

## 5. Jobs & notices (`admin_posts.php`)
- Two tables (all statuses, including expired): title, owner, status, ends on.
- Edit: same rules as `job_create` / `notice_create`, moved into `job_clean` / `notice_clean` so create and
  edit share them. Take down = `rejected`, Restore = `approved` (existing `*_set_status`).

## 6. Donors (`admin_donors.php`)
- Table: name, blood group, area, phone, available, last donated, hidden.
- New column `donors.hidden TINYINT NOT NULL DEFAULT 0`; Hide / Restore toggles it.
- `donors_search` (used by the donors page and the assistant) excludes hidden donors. The donor's own
  "available" setting is untouched.

## 7. Assistant (`admin_assistant.php`)
- Usage: today's requests of `AI_DAILY_CAP` and reused answers, plus the last 7 days (from `ai_usage`).
- Unanswered questions (moved here from the Review queue) with a new column "AI answered": new column
  `assistant_log.ai TINYINT NOT NULL DEFAULT 0`, set by `ask.php` when an AI answer was shown.
- Saved answers: question, answer, saved date, pinned. New columns `ai_answers.question VARCHAR(300) NULL`
  (old rows show "question not stored") and `ai_answers.pinned TINYINT NOT NULL DEFAULT 0`.
  - Edit answer → saves and pins it. Pinned answers never expire and are served like any saved answer.
  - Delete removes the row.

## Database changes
Added to `schema.sql` so it stays safe to re-run on an existing database (MariaDB `ADD COLUMN IF NOT EXISTS`;
MySQL 8 lacks this syntax, so check the live host is MariaDB before deploying, or run those ALTERs once by hand):
- `businesses.verified_at`, `donors.hidden`, `assistant_log.ai`, `ai_answers.question`, `ai_answers.pinned`
- new table `suggestions`

## Error handling
- Every POST: admin check, CSRF check, validation errors shown inline with the form values kept.
- Unknown IDs: a "Not found" message, no PHP warnings.
- All output escaped with `e()`; user text in tables uses `dir="auto"`.

## Testing
PHPUnit, one test file per area:
- listing edit saves and validates; an edited OSM listing is skipped by `listing_upsert_osm`; hide/restore;
  verify sets the date; filters (no phone, unverified, source) return the right rows.
- suggestion: needs one field; rate limits; changes nothing until applied; apply copies only filled fields;
  "closed" hides; dismiss leaves the listing unchanged.
- jobs/notices edit uses the same rules as create; take down/restore.
- hidden donors are missing from `donors_search` and from assistant answers.
- assistant: `ai` flag logged; question stored with saved answers; pinned answers survive the expiry cleanup;
  edit pins; delete removes.
- non-admin users get no access to any admin page (GET and POST).
Then a real-browser check (desktop and phone width, English and Urdu) of every new page.

## Out of scope
Users tab, merging, hard delete, per-admin history, map of all listings, WhatsApp/website links, district
expansion, scheduled OSM import, voice (separate spec, next).
