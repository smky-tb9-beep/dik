# Calendar Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One trusted calendar for D.I. Khan: Islamic dates confirmed month by month, public holidays, town events and Ramadan times, on the website, in the app and in Lehar.

**Architecture:** `src/hijri.php` stays the only source of Islamic dates and learns about confirmed months. A new `src/calendar.php` joins dates, holidays and live event notices into days; a new `src/ramadan.php` builds the timetable from the existing prayer source. Pages, API and Lehar only read from these.

**Tech Stack:** PHP without a framework, MariaDB on port 3307, PHPUnit, Flutter. No new packages.

**Spec:** `docs/superpowers/specs/2026-12-28-calendar-design.md` (look: `2026-12-27-calendar-mockup.html`)

## Global Constraints

- Local commits on `main` only. No push and no APK release until the user says "go live".
- Every visible text goes through `t()` with Urdu in `lang/ur.php`; the names are Apna Dera and Lehar. App texts use the existing `ur ? … : …` way.
- `schema.sql` must run safely twice. Back up `dis` into `storage/backups/` before it runs there.
- Admin forms: `require_admin()`, `csrf_check()`, errors as `FieldException` shown beside their box.
- Never show a guessed prayer time, holiday or day off.
- Logical CSS only; no page wider than a 390 px screen; colour is never the only sign.
- Test suite runs in 4 parts at once; quick tests while building, the whole suite at the end of each part.

## Review Focus

1. The admin confirms Ramadan but had skipped Shaban: no month of 28 or 31 days may appear (Task 1).
2. It is the 30th and nobody has answered: the date is still shown, marked Expected (Task 1).
3. The prayer source is down on the first day of Ramadan: a clear message, no empty or wrong times, page still quick (Task 3).
4. An event notice is taken down or not yet approved: it is gone from page, API and Lehar at once (Task 2).
5. The app opens a saved month in the other language, or a saved table after Ramadan moved by a day: right language, and "saved copy" shown (Task 7).

---

## Part A: rules and data

### Task 1: Confirmed Islamic months

**Files:** Modify `schema.sql`, `src/hijri.php`, `src/prayer_admin.php`, `src/api.php`. Test: `tests/HijriMonthsTest.php` (new), `tests/HijriTest.php`, `tests/AdminPrayerTest.php`, `tests/ApiTest.php`.

**Interfaces (produces):**
- Table `hijri_months (hy SMALLINT UNSIGNED, hm TINYINT UNSIGNED, starts_on DATE NOT NULL UNIQUE, PRIMARY KEY (hy, hm))`
- `hijri_from_date(string $ymd, ?int $offset = null): array` — as now; with `null` it uses confirmed months, with a number it stays the plain calculation
- `hijri_month_start(int $hy, int $hm): array` → `['date' => Y-m-d, 'confirmed' => bool]`
- `hijri_confirmed(string $ymd): bool` — false for a 30th day while the next month is unconfirmed
- `hijri_question(string $today): ?array` → `['hy', 'hm', 'dates' => [Y-m-d, …]]`
- `hijri_confirm(int $hy, int $hm, string $ymd): void` (throws `FieldException('starts_on', …)`), `hijri_undo(): void`
- `hijri_today(): array` → `['day', 'month', 'year', 'label', 'confirmed']`, the function `api_bootstrap_data()` already calls

- [x] **Step 1: Write the failing tests**

| Test | Asserts |
|---|---|
| `test_confirmed_month_moves_later_ones` | Ramadan 1448 confirmed on 2027-02-09: 9 Feb is `[1,9,1448]`; Shawwal starts 2027-03-11 and is not confirmed |
| `test_confirmed_month_stays` | then Shawwal confirmed on 2027-03-10: 9 Feb is still 1 Ramadan, 9 Mar is 29 Ramadan |
| `test_skipped_month_keeps_29_or_30_days` | Rajab confirmed 2026-12-11, Ramadan 2027-02-09: Shaban has 29 or 30 days, and so has Rajab; the same for Ramadan 2027-02-07 |
| `test_refuses_impossible_dates` | a 28 or 31 day month, a date more than 2 days from the calculated one, `2027-02-30`, month 13: `FieldException`, nothing saved |
| `test_question_from_29th` | null on the 28th; on the 29th both dates (29 and 30 days); still asked on the 30th; null once answered |
| `test_thirtieth_is_expected` | Ramadan confirmed: day 29 confirmed, day 30 not; confirmed after Shawwal is set 30 days on |
| `test_undo_latest_only` | undo removes the newest row only; with no rows it does nothing |
| `test_year_change` | Muharram 1449 confirmed: the day before is in Dhul Hijjah 1448 |
| `test_old_offset_until_first_answer` | setting -1 is used with no rows and ignored after the first |
| `ApiTest::test_bootstrap_hijri_today` | `hijri_today.label` equals `hijri_format(hijri_from_date(today))` |
| `AdminPrayerTest` (changed) | saving or resetting minutes leaves `hijri_offset` as it was |

- [x] **Step 2:** Run PHPUnit on the four files. Expected: the new tests fail on missing functions.
- [x] **Step 3: Implement.** Confirmed rows are read once per request and forgotten after a save. Between two confirmed starts `A` and `B` that are `n` months apart, start `i` is the calculated chain date, held between `B − 30·(n−i)` and `B − 29·(n−i)`, and between `A + 29·i` and `A + 30·i`. After the last row, chain with calculated lengths. Before the first row, use the plain calculation shifted by the first row's difference.
- [x] **Step 4:** Run the same files. Expected: PASS, including all the old `HijriTest` pairs.
- [x] **Step 5:** Run `schema.sql` twice on the test database (expected: no error), commit `feat(calendar): Islamic months confirmed one by one`.

### Task 2: Holidays, events and the day list

**Files:** Modify `schema.sql`. Create `src/calendar.php`. Test: `tests/CalendarTest.php`.

**Interfaces:**
- Consumes: Task 1; `notice_live_sql()`
- Table `public_holidays (id, name_en VARCHAR(80), name_ur VARCHAR(80), starts_on DATE, ends_on DATE, INDEX (starts_on))`
- Produces: `holiday_save(?int $id, array $d): int`, `holiday_delete(int $id): void`, `holidays_between(string $from, string $to): array`, `holidays_usual(int $year): array` (rows with `have` => bool), `events_between(string $from, string $to): array`
- `calendar_days(string $from, string $to): array` → by date: `['ymd', 'h', 'confirmed', 'islamic' => ?name, 'holidays' => [], 'events' => [['id','title','when','place']]]`
- `calendar_coming(string $today): array` → `[['name', 'date', 'days', 'confirmed' => ?bool], …]`
- `calendar_month()` keeps its shape and moves here unchanged

- [x] **Step 1: Write the failing tests:** a holiday of 3 days is on all 3 and across a month end; end before start, 16 days, empty Urdu or English name refused with the right field; usual dates for 2027 are the 7 in the spec and one already saved has `have = true`; an approved event is on every day from start to end; pending, taken down, ended and funeral notices are on none; "coming up" is in date order, has 5 entries plus Ramadan and both Eids without repeats.
- [x] **Step 2:** Run. Expected: FAIL, functions missing.
- [x] **Step 3:** Implement. One query for holidays and one for events per range, not one per day.
- [x] **Step 4:** Run. Expected: PASS.
- [x] **Step 5:** Commit `feat(calendar): public holidays and town events`.

### Task 3: Ramadan times

**Files:** Create `src/ramadan.php`. Test: `tests/RamadanTest.php`.

**Interfaces:**
- Consumes: `cached_json()`, `prayer_shift()`, `prayer_adjustment()`, `PRAYER_FIQH`, `hijri_month_start()`
- Produces: `prayer_month(string $ym, string $fiqh, ?callable $fetch = null): ?array` (date => `['Fajr','Maghrib']`), `ramadan_window(string $today): array` → `['hy','starts','ends','open' => bool,'confirmed' => bool]`, `ramadan_table(int $hy, string $fiqh, ?callable $fetch = null): ?array` → rows `['day','date','sehri','iftar']`

- [x] **Step 1: Write the failing tests:** rows run over two normal months with the right dates; 29 or 30 rows as the month requires; minute changes applied; Hanafi and Ahl-e-Hadith share one download; one failed month gives null, not half a table, and the second download is not tried; open 30 days before, still open on Eid day, closed the day after; times equal `prayer_today()` for the same day, using the same sample answer.
- [x] **Step 2:** Run. Expected: FAIL.
- [x] **Step 3:** Implement with Aladhan `/v1/calendar/{year}/{month}`, kept for 30 days by `cached_json()`.
- [x] **Step 4:** Run. Expected: PASS. Then one real check: all three fiqh for one day of February 2027 from the month address against the day address. Expected: the same minutes.
- [x] **Step 5:** Commit `feat(calendar): Ramadan times`.

## Part B: website and Lehar

### Task 4: Public pages

**Files:** Modify `public/calendar.php`, `public/index.php`, `public/style.css`, `src/view.php`, `lang/ur.php`. Create `public/ramadan.php`, `public/ramadan.js`. Test: `tests/CalendarPagesTest.php`.

- [x] **Step 1: Write the failing tests:** `?m=2027-02&d=20` opens that day; a bad month or day opens today; an event title with `<script>` is escaped; every day is a link with a spoken label naming what is on it; the Ramadan link is on the home page only while the window is open; outside it the page gives the next expected date; with no times the page says they are not available.
- [x] **Step 2:** Run. Expected: FAIL.
- [x] **Step 3:** Build both pages as in the mockup. The fiqh is a normal link (`?f=`), remembered in a cookie. `ramadan.js` only runs the countdown, in Asia/Karachi time; without it the times still show. Print rules fit one A4 sheet.
- [x] **Step 4:** Run. Expected: PASS.
- [x] **Step 5:** Commit `feat(calendar): calendar and Ramadan pages`.

### Task 5: Admin

**Files:** Modify `public/admin_prayer.php`, `src/admin.php` (count of open questions beside the menu entry), `lang/ur.php`. Test: `tests/AdminPrayerTest.php`.

- [x] **Step 1: Write the failing tests:** a visitor and a normal member get no page and cannot post; confirming, undoing, adding, changing and deleting a holiday work; a refused holiday keeps what was typed and shows the message beside its box; ticking usual dates twice adds them once.
- [x] **Step 2:** Run. Expected: FAIL.
- [x] **Step 3:** Build as in the mockup, with the reminder to check the government's list. The "Days to add" box is removed.
- [x] **Step 4:** Run. Expected: PASS.
- [x] **Step 5:** Commit `feat(calendar): admin confirms months and keeps holidays`.

### Task 6: Lehar and the API

**Files:** Modify `src/assistant_lexicon.php`, `src/assistant.php`, `src/api.php`. Create `public/api/v1/calendar.php`. Test: `tests/CalendarLeharTest.php`, `tests/ApiTest.php`.

**Interfaces (produces):** `GET calendar.php?m=YYYY-MM` → `{month, title, hijri, today, days: […], coming: […]}`; `GET calendar.php?ramadan=1` → `{open, starts, confirmed, tables: {hanafi, jafaria, ahle_hadith}}`; `bootstrap.prayer.ramadan_open`.

- [x] **Step 1: Write the failing tests:** every question in the spec's Lehar table, in English, Roman Urdu and Urdu; "iftar ke liye restaurant", "eid pe pharmacy" and "chand medical store" stay business searches; an unlisted day says "I have no holiday listed for that day"; a Sunday is named; the API gives Urdu on request and a 405 for other methods.
- [x] **Step 2:** Run. Expected: FAIL.
- [x] **Step 3:** Save Lehar's present answers to the real questions, then implement. Existing `prayer`, `calendar` and `notices` answers are extended, not copied.
- [x] **Step 4:** Run. Expected: PASS. Compare old and new answers to the saved questions. Expected: changes only for calendar questions.
- [x] **Step 5:** Commit `feat(calendar): Lehar and app data`.

**End of Part B:** back up `dis`, run `schema.sql` there and compare row counts; whole suite; pages viewed in English and Urdu, light and dark, 390 and 1360 px; one review of all changes, and its important findings fixed with a failing test first. **The user tries the website.**

## Part C: app (after the user has tried Part B)

### Task 7: Calendar and Ramadan screens

**Files:** Create `mobile/lib/screens/calendar_screen.dart`, `mobile/lib/screens/ramadan_screen.dart`. Modify `mobile/lib/services/api_client.dart` (`calendar(String month)`, `ramadan()`), `prayer_screen.dart`, `dis_drawer.dart`, `home_screen.dart`. Test: `mobile/test/calendar_screen_test.dart`.

- [x] **Step 1: Write the failing tests:** the month shows and a tapped day opens its details; an event opens its notice; next and previous month load, and a late answer for the month before is ignored; without internet the saved month shows with "saved copy"; the saved copy is kept per language; the Ramadan table uses the fiqh from the Prayer screen (`dis_fiqh`); Urdu runs right to left; no overflow at 320 px with large text.
- [x] **Step 2:** Run `flutter test test/calendar_screen_test.dart`. Expected: FAIL.
- [x] **Step 3:** Build as in the mockup, using `OfflineCache` and the existing cards and colours.
- [x] **Step 4:** Run. Expected: PASS. Then all app tests and `dart analyze` on the changed files.
- [x] **Step 5:** View on the emulator in both languages, light and dark; build one test APK; commit `feat(app): calendar and Ramadan times`. **The user tries the app.**

## Risks

- A wrong moon date moves Ramadan and Eid for everyone: only possible dates are offered, and the latest answer can be undone.
- The times are calculated: the user compares them with a printed local timetable before Ramadan.
- Date code is used by the home page, prayer screen and Lehar: the old date tests stay and must keep passing.
