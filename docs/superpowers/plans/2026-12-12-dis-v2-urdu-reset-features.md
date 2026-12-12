# DIS v2: Minimal UI, Urdu, Password Reset, Jobs, Blood Donors, Mandi Rates

> Executed inline (superpowers:executing-plans), committing straight to `main` (user's choice, 2026-12-12).

**Goal:** Make v1 ready for real local users. That means a polished minimal design, an Urdu/English switch, a way to recover a password, and three community features modelled on the Paharpur site: jobs, blood donors and mandi rates.

**Architecture:** Same as v1: plain PHP 8.0 pages in `public/`, functions in `src/`, PDO on MariaDB at 3307 (see `start-db.bat`). New tables are appended to `schema.sql` (idempotent). One new dependency, PHPMailer, because SMTP from scratch is not worth writing.

**Spec:** User answers 2026-12-12:
- forgot password + email
- Urdu version
- extra features
- "First we dont have to make our site sloppy, second we dont have to add extra ordinary motion graphics but yes Our UI/UX will be minimalist."

## Global Constraints
- All v1 constraints still hold:
  - PHP 8.0 only
  - utf8mb4
  - prepared statements
  - `e()` on output
  - CSRF on every POST
  - proofs outside the web root
- **Design:** minimal and polished.
  - One accent color, neutral greys, system font stack for English, and Noto Nastaliq Urdu for Urdu.
  - 4/8 px spacing scale, 1 border radius, no shadows heavier than 1px borders.
  - No decorative animation. The only transition allowed is a ≤150 ms color/background change on hover/focus.
  - Visible focus rings. Touch targets ≥ 44 px.
- RTL must work. Use CSS logical properties (`margin-inline-start`, `padding-inline`, `text-align: start`) and no left/right in new CSS.
- Every user-visible string goes through `t('key')`. Exception messages thrown from `src/` are translation keys or `t()` output.
- Phone numbers of blood donors are visible only to logged-in users. They are personal health-adjacent data.
- The Jafaria timetable is out of scope until someone has the printed timetable to type in. Google sign-in is out of scope.

## Review Focus
1. **Urdu pages:** no English left in shared chrome (header, footer, buttons, errors). Layout mirrors correctly in RTL (pager arrows, form labels, tables).
2. **Forgot-password page:** it must not reveal whether an email is registered, so the response is the same either way. A reset link works once and expires after 1 hour. The database stores only the token hash.
3. **Blood donor phone numbers:** not shown to guests and not in the page source. A donor can switch themselves off or delete their entry.
4. **Mandi rates:** entering today's rates twice updates the existing rows instead of duplicating them. An empty price means "not traded today" and is not shown as 0.
5. **Mail failure:** with SMTP misconfigured or offline, the reset request still shows the same message and logs the error. It never shows a PHP error.

---

### Task 1: Minimal design pass
- Rewrite `public/style.css` as a small design system:
  - CSS variables for color, space, radius and font
  - logical properties throughout
  - header with a compact nav (it wraps on mobile, with no hamburger JS)
  - consistent buttons, inputs, cards, tables, flash/error states and focus rings
- Restructure `layout_header()` markup:
  - `<a class="skip">` link
  - `<header>` with brand and nav
  - a language switch slot (filled in Task 2)
- Check every page in the browser at 375 px and 1280 px. No horizontal scroll, and no PHP warnings.

### Task 2: Urdu / English
- `src/i18n.php`:
  - `lang(): string` returns `'en'|'ur'`. It reads `?lang=`, which sets a 1-year cookie, then the cookie, then defaults to `'en'`.
  - `t(string $key, array $vars = []): string` looks up the key in `lang/{lang}.php` (a returned array), falls back to `en`, then to the key itself. `{name}` placeholders are replaced.
  - `dir(): string` returns `'rtl'|'ltr'`.
- `lang/en.php` and `lang/ur.php` hold all UI strings and category labels (`cat.pharmacy` …).
- `CATEGORIES` keeps keys. Labels come from `t('cat.'.$k)`, with a helper `category_label(string $k): string`.
- `<html lang dir>` is set from `lang()`. The header has a switch link (`اردو` / `English`) that keeps the current URL's query.
- Errors thrown in `src/` use `t()` keys.
- **Tests:**
  - `t()` returns Urdu when `lang` is `ur`
  - a missing Urdu key falls back to English
  - **every key in en.php exists in ur.php**
  - `{name}` substitution works
  - `lang()` ignores values other than `en` and `ur`

### Task 3: Forgot password + email
- New table `password_resets(id, user_id FK, token_hash CHAR(64), expires_at DATETIME, used_at DATETIME NULL, created_at)`.
- `src/mail.php` defines `send_mail(string $to, string $subject, string $text): bool`.
  - It uses PHPMailer SMTP when `MAIL_HOST` is set in config/env. Otherwise it appends to `storage/mail.log` (dev).
  - It catches every exception, logs it with `error_log`, and returns false.
- `src/auth.php` gains:
  - `reset_request(string $email): void`
    - silent if the email is unknown
    - at most 3 requests per user per hour
    - token = `bin2hex(random_bytes(32))`; only its sha256 is stored
    - emails the link `public/reset.php?token=`
  - `reset_complete(string $token, string $newPassword): bool`
    - the token must be unused, unexpired and valid
    - it marks the token used and sets the new password hash
    - it invalidates the user's other unused tokens
- Pages: `forgot.php` (always shows the same message) and `reset.php`. A "Forgot password?" link goes on the login page.
- **Tests:**
  - the stored hash ≠ the token
  - a token works once
  - an expired token fails
  - an unknown email creates no row and throws nothing
  - the 4th request in an hour creates no row
  - a short new password is rejected
  - the old password stops working

### Task 4: Jobs board
- New table `jobs(id, user_id FK, title, employer, area, description, contact, expires_at DATE, status pending/approved/rejected, created_at)`.
- `src/jobs.php`:
  - `job_create(int $userId, array $data): int`. Validation:
    - title 5–150
    - employer 2–150
    - area required
    - description 20–3000
    - contact 5–150
    - expiry from today up to today + 60 days
  - `jobs_active(int $limit = 50): array`
  - `job_set_status(int $id, string $status): void`
- Page `jobs.php` lists active jobs and has a form for logged-in users. Jobs join the admin queue as a 4th table.
- **Tests:**
  - a pending job is hidden
  - an expired job is hidden
  - validation works
  - the admin queue includes pending jobs

### Task 5: Blood donors
- New table `donors(id, user_id FK UNIQUE, blood_group ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-'), area, phone, available TINYINT default 1, last_donated DATE NULL, created_at, updated_at)`.
- `src/donors.php`:
  - `donor_save(int $userId, array $data): void` creates or updates the user's own entry and validates the phone via `normalize_phone`.
  - `donor_delete(int $userId): void`
  - `donors_search(?string $group, ?string $area): array` returns available donors only, ordered by area match and then the oldest `last_donated` first.
- Page `donors.php`:
  - filter by group and area
  - phone shown only to logged-in users; guests see "Log in to see the number"
  - an "I want to donate" form, and edit/remove for your own entry
- There is no admin approval: donors list themselves. Admins can remove entries via the admin page.
- **Tests:**
  - save and then update keeps one row per user
  - an invalid group is rejected
  - unavailable donors are hidden
  - the group filter works
  - delete works

### Task 6: Mandi rates
- New tables:
  - `mandi_items(id, name_en, name_ur, unit_en, unit_ur, sort)`, seeded with about 15 common items (tomato, onion, potato, wheat flour, sugar, ghee, rice, dal chana, chicken, beef, mutton, milk, eggs, apples, bananas)
  - `mandi_rates(item_id FK, rate_date DATE, price_min DECIMAL(8,2) NULL, price_max DECIMAL(8,2) NULL, PRIMARY KEY(item_id, rate_date))`
- `src/mandi.php`:
  - `mandi_save_day(string $date, array $prices): void`. `$prices` is `[item_id => ['min'=>, 'max'=>]]`. The function upserts. Empty values become NULL, and a row where both are empty is deleted. It rejects min > max and negative values.
  - `mandi_latest(): ?array` returns `['date' => ..., 'rows' => [...]]` for the latest date that has any rates.
- Page `mandi.php` is public and shows the latest rates. `admin_mandi.php` is an admin form for a date, prefilled with the latest values.
- The home page gets a small "Today's mandi" link when rates exist.
- **Tests:**
  - saving twice gives one row
  - empty values become NULL and are not shown
  - min > max is rejected
  - the latest date is picked correctly

### Task 7: Wrap-up
- All pages are checked in Urdu and English, and on mobile and desktop widths.
- The full suite passes. Then a fresh-reviewer pass on the diff, and fixes with tests.
- Commit and push to `main`.
