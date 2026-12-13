# Prayer Times (Three Fiqh) and Islamic Calendar Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show Hanafi, Jafaria and Ahl-e-Hadith prayer times side by side with a live countdown, add a Hijri calendar page, teach the assistant both, and give the admin a page to align times and dates with local practice.

**Architecture:** Times come from Aladhan through the existing `cached_json()`, one URL per fiqh, with the admin's minute adjustments added after the cache. Hijri dates are computed locally (tabular calendar, integer Julian Day) with an admin day offset. Settings live in a new key/value `settings` table. Pages follow the existing `public/` + `src/` pattern.

**Tech Stack:** PHP 8.0 (XAMPP), MariaDB 10.4 on port 3307, PHPUnit 9 (`D:\xampp\php\php.exe vendor/bin/phpunit`), plain JS.

**Spec:** `docs/superpowers/specs/2026-12-13-prayer-calendar-design.md`

## Global Constraints
- PHP 8.0 only; prepared statements; `e()` on output; `csrf_check()` on every POST; admin pages start with `require_admin()`; POST-redirect-GET with `flash()`.
- Every user-visible string goes through `t()` with single quotes and an Urdu entry in `lang/ur.php` (`I18nTest::test_every_string_has_urdu`). Strings passed to `t()` from arrays (Hijri month names, Islamic day names, fiqh names) also need Urdu entries; Task 2 and Task 3 tests check them.
- Urdu uses Western digits, like `fmt_date()`.
- Design: minimal (see memory: one accent, 1px borders, no decorative motion). Logical CSS properties only; touch targets ≥ 44 px; visible focus.
- Fiqh keys are exactly `hanafi`, `jafaria`, `ahle_hadith`, in that display order. Prayer keys are `Fajr`, `Dhuhr`, `Asr`, `Maghrib`, `Isha` (plus `Sunrise` from the API, never adjusted or shown as a prayer).
- Limits: minute adjustment integer −30..30; Hijri offset integer −2..2.
- Schema stays re-runnable (`CREATE TABLE IF NOT EXISTS`). After editing: `D:\xampp\mysql\bin\mysql.exe -h127.0.0.1 -P3307 -uroot dis --default-character-set=utf8mb4 < schema.sql`.
- Commit straight to `main` after each task and push.

## Review Focus
1. "bakra eid kab hai": `bakra` is a mandi item word → must be the calendar intent with Eid ul-Adha, not mutton prices (Task 6 test `bakra eid`).
2. "eid pe pharmacy": calendar words must not swallow a listing search, and `pe` must not become a search term (Task 6 test `eid pe pharmacy`).
3. Adjustment pushes Isha past midnight or Fajr before 00:00 → time wraps to `00:xx` / `23:xx`, no negative or `24:xx` output (Task 3 test `test_adjustment_wraps_midnight`).
4. One fiqh's Aladhan lookup fails while the others work → its row says "Not available right now", the other rows and the countdown still render (Task 4 test `test_soonest_skips_missing_fiqh`).
5. `calendar.php?m=2026-13` or `?m=abc` → current month, no warning (Task 5 test `test_bad_month_falls_back`).

---

### Task 1: Settings table

**Files:**
- Modify: `schema.sql` (append), `tests/TestCase.php` (TRUNCATE list)
- Create: `src/settings.php`
- Test: `tests/SettingsTest.php`

**Interfaces:**
- Produces: `setting_get(string $k, string $default = ''): string`, `setting_set(string $k, string $v): void` (upsert), `setting_set_many(array $kv): void` (one transaction).

- [ ] **Step 1: Write the failing tests** (`class SettingsTest extends TestCase`)
  - `test_default_when_missing`: `setting_get('nope', 'x') === 'x'`.
  - `test_set_then_get_and_overwrite`: set `a`=`1`, then `a`=`2`; get returns `'2'`.
  - `test_set_many_is_atomic`: `setting_set_many(['a' => '1', 'b' => '2'])`; both readable.
- [ ] **Step 2: Run** `D:\xampp\php\php.exe vendor/bin/phpunit tests/SettingsTest.php` → FAIL (undefined function / missing table).
- [ ] **Step 3: Implement.** Schema: `CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v VARCHAR(255) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;`. Add `settings` to the TRUNCATE list. Upsert with `INSERT … ON DUPLICATE KEY UPDATE v = VALUES(v)`. `setting_get` caches nothing (pages call it a few times; keep it simple).
- [ ] **Step 4: Apply schema to the dev DB, run the tests** → PASS.
- [ ] **Step 5: Commit** `feat(prayer): settings table`.

### Task 2: Hijri calendar

**Files:**
- Create: `src/hijri.php`
- Modify: `lang/ur.php`
- Test: `tests/HijriTest.php`

**Interfaces:**
- Consumes: `setting_get('hijri_offset', '0')`.
- Produces:
  - `hijri_from_date(string $ymd, ?int $offset = null): array` → `[int $day, int $month, int $year]`. `null` offset reads the setting, clamped to −2..2.
  - `HIJRI_MONTHS` (12 English names, index 0 = Muharram): Muharram, Safar, Rabi al-Awwal, Rabi al-Thani, Jumada al-Ula, Jumada al-Akhirah, Rajab, Shaban, Ramadan, Shawwal, Dhul Qadah, Dhul Hijjah. Urdu: محرم، صفر، ربیع الاول، ربیع الثانی، جمادی الاول، جمادی الثانی، رجب، شعبان، رمضان، شوال، ذوالقعدہ، ذوالحجہ.
  - `hijri_format(array $h): string` → `"3 Rajab 1448"` / `"3 رجب 1448"`.
  - `ISLAMIC_DAYS` keyed `"m-d"` → English name (list in the spec, section 1).
  - `hijri_next(string $key, string $fromYmd): array` → `['date' => 'Y-m-d', 'days' => int]`; today counts as 0.
  - `hijri_upcoming(string $fromYmd): array` → `['key' => string, 'date' => …, 'days' => int]`, the soonest of `ISLAMIC_DAYS`.

- [ ] **Step 1: Write the failing tests**
  - `test_matches_pakistan_dates` with offset 0. These pairs were checked against the algorithm on 2026-12-13; their Pakistani dates are from memory, so confirm them against a published Ruet-e-Hilal calendar before relying on them: `2024-04-10` → `[1,10,1445]`, `2024-06-17` → `[10,12,1445]`, `2024-07-08` → `[1,1,1446]`, `2024-07-17` → `[10,1,1446]`, `2025-03-31` → `[1,10,1446]`, `2025-06-07` → `[10,12,1446]`, `2026-12-13` → `[3,7,1448]`.
  - `test_ramadan_needs_offset`: `2024-03-12` gives `[2,9,1445]` with offset 0 and `[1,9,1445]` with offset −1; same for `2025-03-02` → `[1,9,1446]` at −1.
  - `test_offset_crosses_year`: `hijri_from_date('2024-07-08', -1)` → month 12, year 1445.
  - `test_offset_from_setting_is_clamped`: `setting_set('hijri_offset', '9')` → same as offset 2. (This test class extends `TestCase` for the DB.)
  - `test_next_today_is_zero`: `hijri_next('1-10', '2024-07-17')` → `['date' => '2024-07-17', 'days' => 0]` (setting 0).
  - `test_next_rolls_to_next_year`: `hijri_next('1-10', '2024-07-18')['days']` is between 340 and 360.
  - `test_upcoming`: from `2024-07-12` the key is `1-9` with `days` 4.
  - `test_format_en_ur`: `[3,7,1448]` → `'3 Rajab 1448'`; with `set_lang('ur')` → `'3 رجب 1448'`; reset lang in `tearDown`.
  - `test_names_have_urdu`: every `HIJRI_MONTHS` value and every `ISLAMIC_DAYS` value is a key in `lang/ur.php`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** Gregorian → JD and JD → Hijri with integers (no `calendar` extension; the live host may not have it):

```php
$a = intdiv(14 - $M, 12); $y = $Y + 4800 - $a; $m = $M + 12 * $a - 3;
$jd = $D + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
$l = $jd - 1948440 + 10632; $n = intdiv($l - 1, 10631); $l = $l - 10631 * $n + 354;
$j = intdiv(10985 - $l, 5316) * intdiv(50 * $l, 17719) + intdiv($l, 5670) * intdiv(43 * $l, 15238);
$l = $l - intdiv(30 - $j, 15) * intdiv(17719 * $j, 50) - intdiv($j, 16) * intdiv(15238 * $j, 43) + 29;
$month = intdiv(24 * $l, 709); $day = $l - intdiv(709 * $month, 24); $year = 30 * $n + $j - 30;
```

  The offset is added to the Gregorian date (`date('Y-m-d', strtotime("$ymd $offset day"))`) before converting. `hijri_next` steps forward day by day for at most 400 days. Add the Urdu entries for months and Islamic days (Islamic New Year اسلامی نیا سال، 9 Muharram 9 محرم، Ashura یوم عاشور، Chehlum چہلم، Eid Milad-un-Nabi عید میلاد النبی، Shab-e-Miraj شب معراج، Shab-e-Barat شب برات، Ramadan begins آغاز رمضان، Youm-e-Ali یوم علی، Shab-e-Qadr شب قدر، Eid ul-Fitr عید الفطر، Day of Arafah یوم عرفہ، Eid ul-Adha عید الاضحی).
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(prayer): Hijri dates, Islamic days, admin offset`.

### Task 3: Prayer times per fiqh with adjustments

**Files:**
- Modify: `src/widgets.php`, `lang/ur.php`
- Test: `tests/PrayerFiqhTest.php`

**Interfaces:**
- Consumes: `setting_get()`.
- Produces:
  - `PRAYER_FIQH = ['hanafi' => [1, 1], 'jafaria' => [0, 0], 'ahle_hadith' => [1, 0]]` (method, school) and `PRAYERS = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha']`.
  - `fiqh_label(string $fiqh): string` → `t('Hanafi')`, `t('Jafaria')`, `t('Ahl-e-Hadith')` (Urdu: حنفی، جعفریہ، اہل حدیث).
  - `prayer_url(string $dmy, string $fiqh = 'hanafi'): string`. The Hanafi URL stays byte-identical to today's, so the existing cache file is reused.
  - `prayer_today(string $fiqh = 'hanafi', ?callable $fetch = null): ?array`. Same shape as now, with adjustments from the `prayer_adj.<fiqh>.<Prayer>` settings (missing → 0, clamped −30..30).
  - `prayer_all(?callable $fetch = null): array` → `['hanafi' => ?array, 'jafaria' => ?array, 'ahle_hadith' => ?array]`.
  - `prayer_shift(string $hm, int $min): string` wraps within the day.

- [ ] **Step 1: Write the failing tests** (`extends TestCase`; clear `CACHE_DIR/*.json` in `setUp`)
  - `test_url_per_fiqh`: the Hanafi URL contains `method=1&school=1`; Jafaria `method=0&school=0`; Ahl-e-Hadith `method=1&school=0`.
  - `test_fetch_uses_fiqh_url`: a fake fetch records the URL and returns `{"data":{"timings":{"Fajr":"05:50 (PKT)",…}}}`; `prayer_today('jafaria', $fake)['Fajr'] === '05:50'` and the recorded URL has `method=0`.
  - `test_adjustment_applied`: `setting_set('prayer_adj.jafaria.Maghrib', '3')` → `17:30` becomes `17:33`; Hanafi Maghrib unchanged.
  - `test_adjustment_wraps_midnight`: `prayer_shift('23:50', 15) === '00:05'`, `prayer_shift('00:10', -30) === '23:40'`.
  - `test_bad_setting_ignored`: setting `'abc'` → treated as 0; `'99'` → 30.
  - `test_sunrise_never_adjusted`.
  - `test_fiqh_labels_have_urdu`.
- [ ] **Step 2: Run** → FAIL. Also run `tests/WidgetsTest.php` and `tests/HomeHelpersTest.php` to record the baseline.
- [ ] **Step 3: Implement** in `src/widgets.php`. The existing "yesterday" fallback keeps working per fiqh.
- [ ] **Step 4: Run** the new tests plus WidgetsTest, HomeHelpersTest and Assistant* → all PASS (existing callers rely on the Hanafi default).
- [ ] **Step 5: Commit** `feat(prayer): Hanafi, Jafaria and Ahl-e-Hadith times with admin adjustments`.

### Task 4: Home page: three-fiqh table, Hijri date, live countdown

**Files:**
- Modify: `public/index.php`, `public/style.css`, `src/widgets.php`, `lang/ur.php` (`index.php` adds `<script src="prayer.js" defer></script>` after its content; the home page is the only page that needs it)
- Create: `public/prayer.js`
- Test: `tests/HomeHelpersTest.php`

**Interfaces:**
- Consumes: `prayer_all()`, `next_prayer()`, `fiqh_label()`, `hijri_from_date()`, `hijri_format()`.
- Produces: `prayer_soonest(array $all, string $now): ?array` → `['fiqh' => string, 'prayer' => string, 'minutes' => int]`, the soonest upcoming prayer across the fiqh that have times (after the last Isha it's the earliest Fajr, minutes counted across midnight); `null` when all are missing.

- [ ] **Step 1: Write the failing tests**
  - `test_soonest_across_fiqh`: with Hanafi Asr 15:36 and Ahl-e-Hadith Asr 14:55, at `14:00` → Ahl-e-Hadith Asr, 55 minutes.
  - `test_soonest_after_isha_is_fajr_tomorrow`: at `23:00` with Fajr 05:40 and 05:50 → Hanafi Fajr, 400 minutes.
  - `test_soonest_skips_missing_fiqh`: Jafaria `null` → still answers from the others; all `null` → `null`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement `prayer_soonest`, then the markup.**
  - `index.php`: the today-strip heading adds `· {hijri}`. The prayer cell becomes a `<table class="prayer-table">` with `<caption>` "Prayer times today", a header row of prayer names and one row per fiqh (`<th scope="row">`; Jafaria's label adds a `<small>` "calculated"). The next prayer cell per row gets `class="next" aria-current="true"`. A missing fiqh row is one `<td colspan="5">` "Not available right now".
  - Below the table: `<p class="countdown" aria-live="off" data-times='…json…'>` with the server text `t('Next: {prayer} in {h} h {m} min ({fiqh})')` (and `t('Next: {prayer} in {m} min ({fiqh})')` under an hour). The JSON holds the three fiqh's times plus the translated strings, labels and prayer names the JS needs.
  - `prayer.js` (about 40 lines): every 30 s it gets the Karachi `HH:MM` via `new Intl.DateTimeFormat('en-GB', {timeZone: 'Asia/Karachi', hour: '2-digit', minute: '2-digit', hour12: false})`, recomputes the soonest prayer the same way as `prayer_soonest`, rewrites the countdown text, and moves `.next` / `aria-current` per row. It does nothing if the element is missing.
  - CSS: `.prayer-table` uses tabular numbers, the `.next` style matches the old `.prayers span.next`, and the table sits in a wrapper with `overflow-x:auto` for phones. Remove the unused `.prayers` rules.
- [ ] **Step 4: Run** the full suite → PASS (I18nTest included).
- [ ] **Step 5: Browser check.** Home page, desktop and phone width, en/ur: the table mirrors in RTL, there's no horizontal page scroll, and there are no console errors. The countdown text updates after 30 s.
- [ ] **Step 6: Commit** `feat(prayer): three-fiqh table, Hijri date and live countdown on the home page`.

### Task 5: Calendar page

**Files:**
- Create: `public/calendar.php`
- Modify: `src/hijri.php`, `src/view.php` (`$sections` gains `['calendar.php', t('Calendar'), 'calendar']` after Mandi; add a `calendar` icon to `src/icons` if it's missing, in the same style), `public/style.css`, `lang/ur.php`
- Test: `tests/HijriTest.php`

**Interfaces:**
- Consumes: Task 2 functions.
- Produces: `calendar_month(?string $ym, string $today): array` → `['ym' => 'Y-m', 'prev' => 'Y-m', 'next' => 'Y-m', 'weeks' => list of 7-item lists of null|['ymd', 'g' => int, 'h' => [d, m, y], 'today' => bool, 'day' => ?string key]]`, with weeks starting Monday. `$ym` must match `/^\d{4}-(0[1-9]|1[0-2])$/`, otherwise the month of `$today` is used.

- [ ] **Step 1: Write the failing tests**
  - `test_month_grid_shape`: `calendar_month('2026-12', '2026-12-13')`: 5 weeks; the first cell is null (1 Dec 2026 is a Tuesday) and the second has `g` 1; the cell for 13 Dec has `today` true and `h` `[3,7,1448]`.
  - `test_islamic_day_marked`: in `2024-07` the cell for 17 Jul has `day` `'1-10'`.
  - `test_bad_month_falls_back`: `'2026-13'`, `'abc'` and `null` all give `ym` `'2026-12'`.
  - `test_prev_next_wrap_year`: `'2026-12'` → prev `'2026-11'`, next `'2027-01'`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement `calendar_month`, then `calendar.php`.**
  - Title: month name with `fmt_date`-style Urdu months, plus the Hijri month(s) the month spans ("Rajab – Shaban 1448").
  - `<table class="cal">` with weekday `<th>`s (Mon…Sun, translated). Each cell shows the Gregorian day, the Hijri day in `<small>`, and the Hijri month name when the Hijri day is 1.
  - Today gets `aria-current="date"`. An Islamic day gets a dot (`<span class="dot" aria-hidden="true">`) and `<span class="visually-hidden">` with its name, or reuse the existing hidden-text class.
  - Previous and Next links are `<a class="btn secondary sm">` (44 px).
  - Below the table: a `<ul>` of this month's Islamic days with both dates; then the countdown line built from `hijri_next('9-1')`, `hijri_next('10-1')` and `hijri_next('12-10')` (`t('Ramadan in {n} days')`, `t('Eid ul-Fitr in {n} days')`, `t('Eid ul-Adha in {n} days')`; 0 days → `t('{name} is today')`); then the moon-sighting note.
- [ ] **Step 4: Run** the full suite → PASS.
- [ ] **Step 5: Browser check** of `calendar.php`, desktop and phone, en/ur, with prev/next and a bad `?m=`.
- [ ] **Step 6: Commit** `feat(prayer): Islamic calendar page`.

### Task 6: Assistant: fiqh-aware prayer answers and calendar questions

**Files:**
- Modify: `src/assistant_lexicon.php`, `src/assistant.php`, `src/ai.php` (prompt line 44), `lang/ur.php`
- Test: `tests/AssistantParseTest.php`, `tests/AssistantAnswerTest.php`

**Interfaces:**
- Consumes: `prayer_all()`, `prayer_today()`, `fiqh_label()`, `hijri_*`.
- Produces: `assistant_parse()` output gains `'fiqh' => ?string` and `'days' => list<string>` (Islamic day keys), and the new intent `'calendar'`.

**Lexicon** (already-normalised forms; check them with `assistant_normalize()` in the tests):
- `'fiqh' => ['hanafi' => ['hanafi', 'deobandi', 'barelvi', 'حنفی', 'دیوبندی', 'بریلوی'], 'jafaria' => ['jafaria', 'jafria', 'jafri', 'shia', 'fiqh jafria', 'جعفریہ', 'جعفری', 'شیعہ'], 'ahle_hadith' => ['ahle hadith', 'ahl e hadith', 'ahle hadees', 'ahl e hadees', 'salafi', 'wahabi', 'اہل حدیث', 'سلفی']]`.
- `'calendar_days'` (longest phrase first): `'10-1' => ['eid ul fitr', 'choti eid', 'meethi eid', 'عید الفطر', 'چھوٹی عید']`, `'12-10' => ['eid ul adha', 'bakra eid', 'baqra eid', 'bari eid', 'qurbani', 'عید الاضحی', 'بقرہ عید', 'بڑی عید', 'قربانی']`, `'10-1,12-10' => ['eid', 'عید']`, `'9-1' => ['ramzan', 'ramadan', 'roza', 'رمضان', 'روزہ']`, `'1-10' => ['muharram', 'ashura', 'محرم', 'عاشورہ']`, `'3-12' => ['rabi ul awwal', 'milad', '12 rabi ul awwal', 'ربیع الاول', 'میلاد']`, `'8-15' => ['shab e barat', 'shabe barat', 'شب برات']`, `'2-20' => ['chehlum', 'چہلم']`.
- `'calendar' => ['islami tareekh', 'islamic date', 'hijri', 'chand ki tareekh', 'chand', 'اسلامی تاریخ', 'ہجری', 'چاند']`.
- `stop` gains `pe`.

**Parse rules:**
- Calendar day phrases are matched and removed **before** mandi items. This is the "bakra eid" case.
- The fiqh is detected with `assistant_find` but only removed from the text when the prayer intent wins, so "shia masjid" still searches.
- Intent order: `calendar` goes after `notices` and before `listings`, but only when `terms` is empty and no category matched.

- [ ] **Step 1: Write the failing parse tests** (add to the data provider)
  - `'namaz jafaria'` → intent `prayer`, fiqh `jafaria`.
  - `'shia namaz time'` → `prayer`, `jafaria`.
  - `'اہل حدیث نماز'` → `prayer`, `ahle_hadith`.
  - `'namaz ka waqt'` → `prayer`, fiqh `null`.
  - `'eid kab hai'` → `calendar`, days `['10-1', '12-10']`.
  - `'bakra eid kab hai'` → `calendar`, days `['12-10']`, item `null`.
  - `'ramzan kab hai'` → `calendar`, `['9-1']`.
  - `'عید کب ہے'` → `calendar`.
  - `'aaj islami tareekh'` → `calendar`, days `[]`.
  - `'eid pe pharmacy'` → `listings`, category `pharmacy`, terms `''`.
  - `'shia masjid'` → `listings`, category `mosque`.
  - `'chicken rate'` → still `mandi` (regression).
- [ ] **Step 2: Write the failing answer tests** in AssistantAnswerTest, following its existing prayer test style with a primed cache or fake data:
  - The prayer answer with no fiqh contains all three fiqh labels.
  - The Jafaria answer contains "Jafaria" and not "Hanafi".
  - The calendar answer contains today's `hijri_format`, `calendar.php` and the moon-sighting note.
  - The `eid` answer names both Eids.
- [ ] **Step 3: Run** → FAIL.
- [ ] **Step 4: Implement** the lexicon, parse and answers.
  - The prayer answer uses `t('Next prayer: {name} at {time} ({fiqh}).')`, which replaces the "(Hanafi)" string (keep its Urdu entry updated). It renders one `a-rates` list per fiqh shown.
  - The calendar answer uses `t('Today is {date}.')`, then one line per day (`t('{name} is in {n} days ({date}).')` or `t('{name} is today.')`). With no days asked, it uses `hijri_upcoming`. Then `assistant_more('calendar.php', t('Open the calendar'))` and the note.
  - Add "Islamic dates" to the "never invent" list in the AI system prompt.
- [ ] **Step 5: Run** the full suite → PASS. Then `D:\xampp\php\php.exe bin/ask.php "bakra eid kab hai"` and `"namaz shia"` print sensible answers.
- [ ] **Step 6: Commit** `feat(assistant): prayer times per fiqh and Islamic calendar questions`.

### Task 7: Admin "Prayer & calendar" tab

**Files:**
- Create: `public/admin_prayer.php`
- Modify: `src/admin.php` (`admin_tabs` inserts `'admin_prayer.php' => t('Prayer & calendar')` after Mandi), `tests/AdminPagesTest.php` (`PAGES` constant), `lang/ur.php`
- Test: `tests/AdminPrayerTest.php`

**Interfaces:**
- Consumes: `setting_set_many()`, `prayer_all()`, `hijri_from_date()`, `PRAYER_FIQH`, `PRAYERS`.
- Produces: `prayer_settings_save(array $post): void` reads `hijri_offset` and `adj[<fiqh>][<Prayer>]`. It throws `InvalidArgumentException(t('Adjustments must be whole minutes from -30 to 30, and the Hijri offset from -2 to 2.'))` on any value that isn't an integer string or is out of range, and in that case writes nothing. A missing field counts as `0`. `prayer_settings_reset(): void` sets all 16 values to `'0'`.

- [ ] **Step 1: Write the failing tests**
  - `test_save_valid`: offset `-1` and `adj[jafaria][Maghrib]` `3` are stored.
  - `test_out_of_range_writes_nothing`: one `31` among valid values → throws, and `setting_get('prayer_adj.hanafi.Fajr', 'unset') === 'unset'`.
  - `test_non_integer_rejected`: `'2.5'` and `'abc'` throw.
  - `test_reset`: everything becomes `'0'`.
  - In `AdminPagesTest`, add `admin_prayer.php` to `PAGES` so the guest 403 checks cover it.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement the save/reset functions** (in `src/admin.php` or a new `src/prayer_admin.php`, whichever keeps `admin.php` focused; a new file is fine), **then the page.**
  - `require_admin()`. A POST runs `csrf_check()`, then save or reset according to the button, then `flash` and `redirect`. On an exception, flash the message.
  - The form has a select for −2..2 with the preview `t('Today will show as {date}')`. The grid is a `<table>` with rows = fiqh and columns = prayers. Each cell has `<input type="number" min="-30" max="30" step="1">` with a visible label for screen readers, plus the line "calculated 17:30 → 17:33".
  - Buttons: Save and Reset to calculated.
- [ ] **Step 4: Run** the full suite → PASS.
- [ ] **Step 5: Browser check.** Log in as admin and set Jafaria Maghrib +3: the home page shows the new time. Set the offset to −1: the home and calendar pages move by a day. Try `31`: the error appears and nothing changes. Check desktop and phone, en/ur.
- [ ] **Step 6: Commit** `feat(admin): prayer and calendar settings`.

### Task 8: Final check

- [ ] Full PHPUnit suite → PASS, with the count noted.
- [ ] Browser pass over home, calendar, admin tab and the chat ("namaz shia", "eid kab hai"), desktop and phone, en/ur, with no console errors.
- [ ] Countdown rollover: set an admin adjustment so a prayer falls one minute ahead, wait for it to pass, and confirm the highlight and text move without a reload. Then reset the adjustments.
- [ ] Push `main`.
