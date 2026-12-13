# Prayer times for three fiqh, live countdown and Islamic calendar — Design

Date: 2026-12-13 · Status: approved in chat, awaiting spec review

## Why
The site shows Hanafi prayer times only. D.I. Khan has large Hanafi (Deobandi and Barelvi), Shia and Ahl-e-Hadith
communities. The user wants live times for all of them and an Islamic (Hijri) calendar. The printed Jafaria
timetable never turned up, so the Jafaria times are calculated and the admin can adjust them.

## Decisions already made
- Three fiqh: Hanafi, Jafaria, Ahl-e-Hadith. All three are shown side by side on the home page (no picker).
- Times come from Aladhan, as now: three lookups a day, each cached by the existing `cached_json()`.
- Hijri dates are computed locally with the arithmetic (tabular) Islamic calendar. There is no `intl` and no
  API dependency. The admin's day setting aligns it with Ruet-e-Hilal.
- "Live" means a text countdown to the next prayer that updates every 30 s. No animation.
- Google sign-in comes later and is not part of this work.

## 1. Data and settings
- `schema.sql` appends `settings (k VARCHAR(64) PRIMARY KEY, v VARCHAR(255) NOT NULL)`, utf8mb4, idempotent.
  `setting_get(string $k, string $default): string` and `setting_set(string $k, string $v): void` go in `src/settings.php`.
- `src/widgets.php`:
  - `PRAYER_FIQH = ['hanafi' => ['method' => 1, 'school' => 1], 'ahle_hadith' => ['method' => 1, 'school' => 0], 'jafaria' => ['method' => 0, 'school' => 0]]`.
  - `prayer_url(string $dmy, string $fiqh = 'hanafi')`.
  - `prayer_today(string $fiqh = 'hanafi', ?callable $fetch = null)`. Existing callers keep working unchanged.
    The fallback to yesterday stays. After the lookup it adds the admin's minute adjustments (setting keys
    `prayer_adj.<fiqh>.<Prayer>`, integers from −30 to 30), and times wrap within 00:00–23:59.
  - `prayer_all(): array` returns `fiqh => times|null`.
  - `next_prayer()` is unchanged and called once per fiqh.
- `src/hijri.php`:
  - `hijri_from_date(string $ymd, ?int $offset = null): array` returns `[day, month, year]`. It uses the tabular
    calendar via Julian Day, with leap years 2, 5, 7, 10, 13, 16, 18, 21, 24, 26 and 29 of the 30-year cycle.
    `$offset` defaults to the `hijri_offset` setting (−2 to 2) and is applied to the Gregorian date before
    converting.
  - `hijri_month_name(int $m): string` returns translation keys (English names; Urdu in the lexicon file).
  - `hijri_format(array $h): string` gives "3 Rajab 1448", and in Urdu "3 رجب 1448" (Western digits, like `fmt_date()`).
  - `ISLAMIC_DAYS` is keyed `"m-d"`:
    1-1 Islamic New Year · 1-9 9 Muharram · 1-10 Ashura · 2-20 Chehlum · 3-12 Eid Milad-un-Nabi ·
    7-27 Shab-e-Miraj · 8-15 Shab-e-Barat · 9-1 Ramadan begins · 9-21 Youm-e-Ali · 9-27 Shab-e-Qadr ·
    10-1 Eid ul-Fitr · 12-9 Day of Arafah · 12-10 Eid ul-Adha.
  - `hijri_next(string $key, string $fromYmd): array` returns `['date' => Y-m-d, 'days' => int]`, the next
    Gregorian date of that Islamic day (today counts as 0).

## 2. Home page and calendar page
- **Home "Today" strip:**
  - The heading carries today's Hijri date.
  - The prayer cell is a `<table>` with a caption: rows Hanafi, Jafaria ("calculated"), Ahl-e-Hadith, and
    columns Fajr, Dhuhr, Asr, Maghrib, Isha.
  - Each row marks its own next prayer (`aria-current`). A fiqh whose lookup failed shows "Not available right
    now" in its row.
  - Under the table: "Next: {prayer} in {h} h {m} min ({fiqh})", the soonest across the three rows.
  - On phones the table scrolls sideways inside its cell.
- **`public/prayer.js`** reads the times from `data-` attributes. Every 30 s it recomputes the current time in
  `Asia/Karachi` (via `Intl.DateTimeFormat`), updates the countdown text and moves the highlight. After Isha
  it counts to Fajr using today's Fajr time, which is at most a minute or two off. With JavaScript off, the
  server-rendered state is shown.
- **`public/calendar.php`** (header link "Calendar"):
  - `?m=YYYY-MM`, defaulting to the current month. Values that don't validate fall back to the current month.
  - The page shows a 7-column month table (`<table>` with day headers). Each cell has the Gregorian day,
    the Hijri day in small type, and the Hijri month name on day 1. Today is outlined, and an Islamic day gets
    a dot and an accessible label.
  - Previous and Next links.
  - Below the table: the list of this month's Islamic days with both dates, then a line of countdowns to
    Ramadan, Eid ul-Fitr and Eid ul-Adha, then the note "Islamic dates depend on moon sighting and can differ by
    a day."
  - Logical CSS only, so RTL mirrors. Every string goes through `t()`.

## 3. Assistant
- **Lexicon additions:**
  - Fiqh words: hanafi, deobandi, barelvi, jafaria, jafria, jafri, shia, ahle hadith, ahl-e-hadees, salafi,
    plus the Urdu forms (حنفی، جعفریہ، شیعہ، اہل حدیث).
  - Calendar words: islami tareekh, chand ki tareekh, hijri, ramzan, ramadan, eid, muharram, ashura, rabi ul
    awwal, shab e barat, اسلامی تاریخ، چاند، رمضان، عید، محرم.
- **Prayer intent:**
  - No fiqh word: show three rows plus the next prayer per fiqh.
  - A fiqh word: show that fiqh only. The "(Hanafi)" in the current answer becomes the fiqh's name.
- **New intent `calendar`:**
  - The answer is today's Hijri date, plus the countdown to the named day: "eid" gives both Eids, and no named
    day gives the next Islamic day.
  - Every answer ends with a link to `calendar.php` and the moon-sighting note.
  - The intent wins only when no listing, donor, mandi or other intent matched, so "eid pe pharmacy" stays a
    listing search.
- **AI system prompt:** "Never invent … prayer times" also covers Islamic dates. The calendar intent is
  answered locally, so the AI never gets those questions.

## 4. Admin
- **`public/admin_prayer.php`:** the tab "Prayer & calendar" is added to `admin_tabs()` between Mandi and
  Assistant. It has the existing admin check, and every POST has a CSRF check.
- **Hijri day setting:** a select from −2 to +2. Next to it is a preview: "Today will show as …".
- **Minute adjustments:** a 3×5 grid of number inputs (−30 to 30). Each shows the calculated time and the
  adjusted time.
- **Saving:** a value outside the range, or one that isn't an integer, rejects the whole save with a message,
  and nothing is written. "Reset to calculated" sets all 16 values to 0.
- **Effect:** changes apply on the next page view, with no cache clearing, because the adjustments are applied
  after the cache.

## Testing
- **PHPUnit:**
  - `hijri_from_date` against at least 6 known pairs taken from a published Pakistani Islamic calendar
    (1445–1446 AH: 1 Muharram, Ashura, 1 Ramadan, 1 Shawwal, 10 Dhul Hijjah). With offset 0 the tabular calendar matches 6 of 8, and the two 1 Ramadan dates are a day early, which is what the admin setting is for.
  - Offset moving across a Hijri month and year boundary.
  - `hijri_next` when today is the day, tomorrow, and next Hijri year.
  - `prayer_today` per fiqh with a fake fetch: the right URL per fiqh; adjustments applied, wrapping past
    midnight, and ignored when missing.
  - `setting_get` default.
  - Admin save: a value out of range writes nothing.
  - Parser: each fiqh word, each calendar word, mixed "eid pe pharmacy", and Urdu letter variants.
- **Real browser:**
  - Home page, calendar page and admin tab, at desktop and phone width, in English and Urdu.
  - The countdown changes after a prayer time passes, checked by setting a time a minute ahead through the
    admin adjustment.
  - No console errors.

## Out of scope
Per-mosque timetables, sehri and iftar tables, live moon-sighting data, reminders and notifications, other
cities, a fiqh picker, Google sign-in (later).
