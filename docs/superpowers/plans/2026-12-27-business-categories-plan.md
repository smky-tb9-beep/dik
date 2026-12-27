# Business Categories Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (or subagent-driven-development if the user picks it). Steps use checkboxes.

**Goal:** Better categories, a few checked details for each type of business, filters, a clearer business page, and Lehar answers from those details, on the website and in the app.

**Architecture:** One new file, `src/details.php`, holds the fixed list of details per category and every rule for reading, saving, filtering and wording them. `src/helpers.php` holds the listings helper's rights and list. Pages, API and Lehar only call these. Moves use `listing_moves`, helper phone numbers use `suggestions`, both existing.

**Tech stack:** PHP, MariaDB (port 3307), PHPUnit, Flutter. No new dependency.

**Spec:** `docs/superpowers/specs/2026-12-27-business-categories-design.md` (its table in section 2 is the list of details; the mockup beside it is the look).

## Global constraints
- Local commits only, to `main`. No push, no APK release until the user says "go live".
- Every visible text through `t()` with Urdu in `lang/ur.php`; `I18nTest` must pass. Visible names are Apna Dera and Lehar only.
- `schema.sql` runs twice safely. Back up `dis` to `storage/backups/dis-before-categories-2026-12-27.sql` before it touches the local database.
- An unknown detail is never shown or answered as "no". Nothing about a real business is made up; test data uses "Sample" names and never enters `dis`.
- Tests: `TEST_PART=n vendor/bin/phpunit <files>`; the full suite is split into 4 parts run side by side in one call (each part has its own database). Fewer parts if memory is short: this computer ran out once. Start the database only while working and stop only that process afterwards.

## Review focus (each has a test in the named task)
1. Urdu digits or "1,000" typed as a fee: saved as 1000 (Task 2).
2. A made-up filter in the address (`f_x=1`, or a detail of another category): ignored, normal list, no error (Task 4).
3. A helper opens the form, a claim is approved, then the helper saves: refused, nothing changed (Task 3).
4. `<details>` or HTML typed into a text detail: shown as plain text and cannot leave the AI's facts block (Tasks 2 and 6).
5. Shop open 6 pm to 2 am, checked at 1 am: counted as open now (Task 4).

---

## Part A: data and rules

### Task 1: Categories and moves
**Files:** `schema.sql`, `config.php` (CATEGORIES), `src/categories.php`, `src/i18n.php` only if needed, `public/style.css` (6 colours), `src/icons/` (Lucide: `party-popper`, `car`, `house`, `printer`, `solar-panel`, `dumbbell`), `src/assistant_lexicon.php`, `src/osm.php`, `src/overture.php`, `lang/ur.php`. Test: `tests/ListingMovesTest.php`, `tests/HeroAndColorsTest.php`, `tests/AssistantParseTest.php`.

**Produces:** slugs `hall`, `vehicle`, `property`, `printing`, `solar`, `fitness`; `transport` is named "Transport, Travel & Fuel".

- [ ] Failing tests: the 6 slugs exist with Urdu name, icon and colour; "shadi hall", "motorcycle repair", "property dealer", "photo studio", "solar", "gym" each parse to the new category; "car park" and "medical photo" do not change their present answer.
- [ ] Schema: insert the 6 categories (`INSERT IGNORE`), rename transport only while it still has the old name, add the 59 moves (ids, names and `other` as listed in the mockup, names exactly as in the database). Importers send matching new places to the new categories.
- [ ] Existing special handling of marriage halls inside "other" (`src/assistant.php:602`) is replaced by the category.
- [ ] Run schema twice on a copy of `dis` (`dis_copy`, dropped after): 388 published before and after, `other` = 63, 59 new rows in `listing_moves`, second run changes 0 rows.
- [ ] Commit `feat(categories): six new categories, 59 listings out of Other`.

### Task 2: The details
**Files:** create `src/details.php`; `schema.sql`; `tests/TestCase.php` (table list). Test: create `tests/DetailsTest.php`.

**Produces:**
- Table `business_details (business_id, field VARCHAR(20), value VARCHAR(100), PRIMARY KEY (business_id, field, value), INDEX (field, value))`, deleted with the business. Columns `businesses.checked_at DATETIME`, `checked_how ENUM('phone','visit','owner')`, `checked_by` (user, SET NULL).
- `const DETAILS`: category => field => `['type' => ticks|choice|money|count|text|phone|date, 'label', 'options' => [value => label], 'filter' => bool]`, exactly the spec's table. Doctor specialties come from `SPECIALTIES` plus `general`.
- `details_fields(string $category): array`
- `details_clean(string $category, array $post): array` returns field => list of values; throws `FieldException`. Form names are `d_<field>` and, for ticks, `d_<field>-<value>`.
- `details_save(int $id, array $clean): void` replaces only fields of the present category.
- `details_for(array $ids): array` id => field => values (one query).
- `details_rows(array $b, array $d): array` list of `[icon, label, text]` for the page; `details_tags(array $b, array $d, int $max = 4): array`.
- `details_checked_line(array $b): ?string`; `details_old(array $b): bool` (more than 6 months).
- `details_version(int $id): string` hash of phone, hours, address and details.

- [ ] Failing tests: `test_urdu_digits_and_commas_in_money` ("۱,۰۰۰" → "1000"); 0, 10000000 and "80-100" refused; guests 0 and 100000 refused; text of 101 characters refused; an option that is not listed refused; past admission date hidden; an empty form saves no rows; other category's details kept but not shown; text `<b>x</b></details>` comes back as the same plain text; exactly 6 months is not old, one day more is.
- [ ] Implement, run, commit `feat(details): details for each type of business`.

### Task 3: Who may save
**Files:** create `src/helpers.php`; `src/listings.php`, `src/admin.php`, `src/claims.php` (no change expected), `src/suggestions.php`, `src/auth.php`, `schema.sql` (`users.listings_helper`, `suggestions.user_id` SET NULL, `businesses.later_until DATE`). Test: create `tests/ListingHelpersTest.php`.

**Produces:**
- `listing_can_check(?array $user, array $business): bool`
- `listing_check_save(int $id, array $user, array $post): void`: `how` must be `phone` or `visit`, `version` must match, business published and without owner (locked with `FOR UPDATE`); saves hours, address and details; sets `source = 'admin'` on imported rows, as `listing_admin_update` does, so imports skip them; a helper's phone goes to `suggestion_create` when it differs; an admin's phone is saved.
- `listing_check_later(int $id, array $user): void` (7 days)
- `listings_to_check(array $user, string $tab, ?string $category, ?string $area, int $page): array` with tab `never|old|mine`
- `listing_helpers()`, `listing_helper_add(string $email)`, `listing_helper_remove(int $userId)`; the add/remove code is shared with the Mandi helpers rather than copied.
- `listing_owner_update` and `listing_admin_save` also save details; the owner's save sets `checked_how = 'owner'`.

- [ ] Failing tests: every cell of the spec's rights table; removed helper refused at once; claim approved between opening and saving is refused; stale version refused and nothing saved; missing `how` refused; phone change waits and shows the helper's name, address and hours are live; "later" for 7 days and back on day 8; import after a check returns `skipped` for both OSM and Overture; helper's deleted account leaves details, with `checked_by` NULL; `verified_at` never set by a helper; claim keeps details.
- [ ] Implement, run, commit `feat(details): helpers check businesses, owners keep control`.

### Task 4: Search and filters
**Files:** `src/listings.php` (`listing_search` gets a last parameter `array $filters = []`), `src/details.php`, `src/specialties.php`. Test: `tests/DetailsTest.php`.

**Produces:**
- `details_filters_from(?string $category, array $get): array` list of `[field, value]`, plus `['open', '1']`; names `f_<field>` and `f_<field>-<value>`.
- `details_filters_available(string $category): array` field => value => count, only details known for 5 or more published businesses.

- [ ] Failing tests: filter absent at 4 and present at 5 businesses; two filters must both match; unknown or foreign filter ignored; total and page 2 correct with filters; Near me and Featured order kept; Featured that does not match is left out; specialty by tick, and by name when there is no tick; tick wins over the name; open 18:00 to 02:00 counts at 01:00; unknown hours are left out.
- [ ] Implement (open now: read hours of the category in PHP, then `id IN`, as `specialty_ids` does), run, commit `feat(directory): filters by detail and open now`.

### Task 5: API
**Files:** `src/api.php`, `public/api/v1/listings.php`, `public/api/v1/auth.php`. Test: `tests/ApiTest.php`.

**Produces:** listing output adds `details` (`[{field, icon, label, text}]`), `tags`, `checked`, `checked_old`; list output adds `filters`; `GET ?fields=<category>` gives the form; `GET ?to_check=never|old|mine`; `POST action=check` and `action=later`; user adds `listings_helper`. `update`, `create` and `resend` accept details.

- [ ] Failing tests: every field that exists today is still there with the same value and type; helper and normal user on `check` (200, 403); the owner account, email and helper names are never in `to_check`; `checked_by` never sent.
- [ ] Implement, run, commit `feat(api): details, filters and checks`.

### Task 6: Lehar
**Files:** `src/assistant.php`, `src/paid.php`, `src/ai.php`, `src/assistant_lexicon.php`. Test: `tests/AssistantAnswerTest.php`, `tests/PaidTest.php`, `tests/UrgentTest.php`.

**Produces:** `assistant_detail_filters(string $norm, ?string $category): array` in the form Task 4 uses (words in English, Roman Urdu and Urdu); `shop_intro` answers fee, services and hours from details; `ai_format_place` includes details, cleaned as `facts` is.

- [ ] Failing tests: "bachon ka doctor abhi khula hai", "girls school with van", "home delivery pharmacy" use the filters; "Sample Clinic ki fees" gives Rs 1,000 with the date; unknown fee says it does not know and shows the phone; details over 6 months add "please call to confirm"; no match says none known, not "there is none"; paid shop is not placed first; free shop never gets full price-list answers from `facts`; hospital emergency answer still starts with the fixed numbers; `</details>` in a detail is removed from the AI text.
- [ ] Implement, then the full suite in 4 parts. Commit `feat(lehar): answers from checked details`.

## Part B: website

### Task 7: Pages for visitors
**Files:** `public/directory.php`, `public/business.php`, `public/search.js`, `public/style.css`, `lang/ur.php`.
- [ ] Directory: up to 4 tags, Open / Closed, filters as a normal GET form (applied at once with JavaScript, with an "Apply" button without it), the note about unknown businesses, "Clear filters".
- [ ] Business page in the spec's order; WhatsApp share as on Mandi; "Open in map" removed; one line when hours or details are missing.
- [ ] Commit `feat(site): directory filters and new business page`.

### Task 8: Forms, helper list, admin
**Files:** `src/forms.php` (`details_form(string $category, array $values, array $post): string`), `public/add.php`, `public/business_edit.php`, `public/admin_manage.php`, `public/my.php`, create `public/check.php`, `public/admin_categories.php` (helpers), `public/admin.php` (helper's name on phone changes), `public/privacy.php`, `public/forms.js`, `src/admin.php`. Test: `tests/AdminPagesTest.php`, `tests/AddBusinessTest.php`.
- [ ] Add form: details change with the category; without JavaScript they are asked after approval on the edit page.
- [ ] `check.php`: list with three tabs and the form; only helpers and admins (others 403); after an error everything typed stays.
- [ ] Tests: page rights, CSRF, a wrong fee shown beside its box.
- [ ] Commit `feat(site): details forms, businesses to check, listings helpers`.

### Task 9: Website check
- [ ] Back up `dis`, run `schema.sql`, compare counts as in Task 1.
- [ ] Full suite in 4 parts. Walk-through on a test database: visitor, owner, helper, admin.
- [ ] Every changed page: English and Urdu, light and dark, 390 and 1360 px, with and without JavaScript, no console errors; screenshots taken side by side and looked at.
- [ ] Commit. **The user tries the website.**

## Part C: app (after the user has tried Part B)

### Task 10: App
**Files:** create `mobile/lib/screens/business_screen.dart`, `mobile/lib/screens/check_screen.dart`; modify `directory_screen.dart`, `business_card.dart`, `entry_form.dart`, `account_screen.dart`, `ask_screen.dart`, `api_client.dart`. Test: create `mobile/test/business_screen_test.dart`.
- [ ] Failing tests: tags and filters shown from the API; unknown icon falls back to the shop icon; business page without details; a form error stays beside its box; Urdu layout.
- [ ] Implement; the form is drawn from `?fields=`, so a new detail later needs no new app.
- [ ] App tests, a run against a test server, one test APK. Commit. **The user tries the app.**

## Risks
- **Moving listings:** backup, tried on a copy, matched by name, reversible.
- **Wrong details are public at once:** date and source shown, helper kept for the admin, phone numbers wait.
- **Few details at first:** filters stay hidden and pages stay short until helpers have worked.
- **Import after a check:** a checked business no longer gets updates from the maps; the 6-month list brings it back to a person.
