# App Modules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every module of the app has its own full screen, colour, submenu and filters, and Lehar answers for the module you are in.

**Architecture:** The API gains three additive things: `submenu` in listings, `module` in ask, `see_all` in the answer. In the app a shared
`ModuleFrame` wraps the lists that exist (`PostsTab`, `DonorsTab`, `RatesTab`, calendar), and one `BusinessModuleScreen` serves every business
type. City and Explore become tile menus.

**Tech Stack:** PHP 8 + MariaDB, PHPUnit; Flutter, flutter_test. No new packages, no database change.

**Spec:** `docs/superpowers/specs/2026-12-28-app-modules-design.md` (look: `2026-12-28-app-modules-mockup.html`)

## Global Constraints

- Commit to `main`, local only. A push updates the live site: push and release only when the user says so. App version at the end: 1.4.0+7.
- App 1.3.0 and the website keep working: without `module` and `sub`, every answer and list is what it is today.
- Colours (top bar, white text at least 4.5:1): restaurant C2410C; doctor, hospital, pharmacy 0369A1; school, college 6D28D9; jobs 4338CA;
  notices 92400E; blood B91C1C; mandi 3F6212; calendar 0F766E; every other type the app's green.
- All text in English and Urdu. Never "DIS" or "Ask AI" in visible text. Ads say "Sponsored". Lehar's order is never sold.
- A guessed food type is used for the submenu only, never shown as a fact.
- Quiet design: no new motion beyond the page change the app has.

## Review Focus

- A slow answer for the last submenu arrives after a new one was tapped: the new list must win (Task 4).
- The list changes between two pages: no business appears twice, and loading ends when a page brings nothing new (Task 4).
- A question that names another subject, or an emergency, inside a module: the module must not change the answer (Task 2).
- `see_all` opens a list with another total than Lehar said (Task 2).
- Large text and long Urdu names in the coloured top and tiles: nothing is cut off or overflows (Tasks 3 and 5).

---

### Task 1: Submenu and notice types in the API

**Files:** Modify `src/details.php`, `src/listings.php`, `src/notices.php`, `src/assistant_lexicon.php`, `public/api/v1/listings.php`; Test: `tests/ModulesTest.php` (new)

**Interfaces:**
- Produces: `const SUBMENU_FIELD = ['restaurant' => 'food', 'doctor' => 'specialty', 'school' => 'for', 'college' => 'for']`;
  `submenu_for(?string $category): array` of `['value' => 'bbq', 'label' => string, 'count' => int]`, only counts above 0;
  `submenu_filter(?string $category, string $sub): array` = `[]` or `[[field, sub, category]]` (the third part turns on names, as
  `details_filter_ids()` already supports).
- `GET listings.php?category=restaurant&sub=bbq` filters; page 1 answers also carry `submenu`. An unknown `sub` is ignored.
- `notices_search()` counts also carry `types` (type => live notices), and take `f['soon']` and `f['official']` as filters beside a type.

- [ ] **Step 1: Failing tests** in `ModulesTest`:
  - `testNameDecidesOnlyWithoutAnEnteredType`: "BBQ Night Corner" (nothing entered) is in `bbq`; "BBQ House" with `food = chinese` entered is
    in `chinese`, not in `bbq`.
  - `testSubmenuCountsEqualTheLists`: for each item, `count` equals `listing_search(..., submenu_filter())['total']`; empty kinds are absent.
  - `testBothCountsForBoysAndGirls`; `testNoSubmenuForOtherTypes` (`submenu_for('bank') === []`); `testUnknownSubIsIgnored`.
  - `testGuessIsNotShownOnTheBusiness`: `api_listing_format()` of "BBQ Night Corner" has no BBQ tag.
  - `testNoticeTypesAreCounted`; `testSoonAndOfficialCombineWithAType`.
- [ ] **Step 2:** Run `/d/xampp/php/php.exe vendor/bin/phpunit tests/ModulesTest.php`. Expected: FAIL, undefined function `submenu_for`.
- [ ] **Step 3:** Implement. Add to `DETAIL_WORDS` only words that are safe in names: `food-bbq` + `grill`, `shinwari`; `food-fast` + `fast food`,
  `broaster`, `broast`; `food-bakery` + `halwa`, `sohan halwa`; `food-tea` + `cafe`, `cafeteria`; new `food-pakistani`: `pulao`, `karahi`,
  `sobat`, `biryani`, `پلاؤ`, `کڑاہی`, `ثوبت`, `بریانی`.
- [ ] **Step 4:** Run `ModulesTest`, `DetailsLeharTest`, `DetailsTest`, `NoticeBoardTest`. Expected: PASS. New words that change a saved Lehar answer
  are looked at one by one; a worse answer means the word goes.
- [ ] **Step 5:** Commit `feat(api): submenus for business types and notices`.

### Task 2: Lehar knows the module

**Files:** Create `src/modules.php` (loaded in `src/app.php`); Modify `src/api.php` (`api_ask_structured`), `public/api/v1/ask.php`; Test: `tests/ModulesLeharTest.php`

**Interfaces:**
- Consumes: `submenu_filter()`.
- Produces: `module_question(string $q, string $module): string` gives the question with the module's own word in front, or `$q` unchanged.
  `api_ask_structured(..., array $history = [], string $module = '')`.
  Answer key `see_all`: `null` or `['module' => string, 'q' => string, 'sub' => string, 'filters' => string[], 'total' => int]`.
- Rule: unchanged when the module is unknown, or the question already has an intent or category in `assistant_parse()`, is about the calendar
  (`town_questions()`), urgent, small talk, refused, a follow-up (`followup_aspect()`), names a shop, or has more than 6 words. When the
  changed question finds nothing, the answer to the original question is used.

- [ ] **Step 1: Failing tests:**
  - `testBareQuestionUsesTheModule`: "bannu road" with `restaurant` returns only restaurants; with `jobs` it answers about jobs.
  - `testNamedSubjectWins`: "blood chahiye", "doctor", "eid kab hai", "gold rate" in `restaurant` equal the answers without a module.
  - `testUrgentIsNeverChanged`: "accident ho gaya" gives the same answer in every module.
  - `testUnknownModuleIsIgnored`; `testWithoutModuleNothingChanges` (same array except the new key `see_all`).
  - `testSeeAllTotalEqualsTheList`: 14 BBQ places, `see_all.total === 14`, and `listing_search()` with its values also gives 14.
  - `testNoSeeAllWhenAllAreShown`; `testSponsoredDoesNotMoveInsideAModule`.
- [ ] **Step 2:** Run it. Expected: FAIL, undefined function `module_question`.
- [ ] **Step 3:** Implement. `see_all` is made from the same search the answer used, never by reading the text.
- [ ] **Step 4:** Run `ModulesLeharTest`, then the 114 saved questions (scratchpad `lehar.php`). Expected: PASS, 0 answers changed.
- [ ] **Step 5:** Run the whole suite in 4 parts at the same time. Expected: all pass. Commit `feat(lehar): answers for the module you are in`.

### Task 3: The module frame and City

**Files:** Create `mobile/lib/theme/module_style.dart`, `mobile/lib/widgets/module_frame.dart`; Modify `community_screen.dart` (becomes the tiles),
`posts_tab.dart`, `jobs_screen.dart`, `notices_screen.dart`, `donors_screen.dart`, `rates_screen.dart`, `calendar_screen.dart`, `main.dart`; Test: `mobile/test/modules_test.dart`

**Interfaces:**
- Produces: `ModuleStyle moduleStyle(String module)` with `color`, `soft(bool dark)`, `ink(bool dark)`, `icon`, `title(bool ur)`.
  `ModuleFrame({module, isUr, submenu, selected, onSelect, search, onAdd, onAskLehar, bottomBar, child})`; submenu items are `(value, label, count?)`.
  `openModule(String module, {String sub, String q, Set<String> filters})` in `_DisShellState`: the one way into any module.
- `_openCommunity(int)` stays as a thin map onto it: 0 mandi, 1 blood, 2 jobs, 3 notices.
- Modules open inside the tab's own Navigator, so the bottom bar stays; phone Back closes the module, then goes to Home, then leaves the app.

- [ ] **Step 1: Failing tests:** each of the four old City links opens its module; Back returns to the tiles, then Home; a tile without a number
  shows no line (never "0"); Ramadan's tile only while it is open; notices submenu "Power cuts" asks the API for `type=cut`; Add opens the
  right account form; every colour has 4.5:1 with white; no overflow at text size 2.0 on a 320-wide screen in Urdu.
- [ ] **Step 2:** Run `flutter test test/modules_test.dart`. Expected: FAIL.
- [ ] **Step 3:** Implement. `PostsTab` keeps its loading and saving code and gives its search and tabs to the frame. Tile lines come from the
  `counts` and `total` the lists already return, and are asked for when City opens.
- [ ] **Step 4:** Run all app tests. Expected: PASS. Commit `feat(app): City tiles and full module screens`.

### Task 4: Explore and the business screen

**Files:** Create `mobile/lib/screens/business_module_screen.dart`; Modify `directory_screen.dart` (tiles and the search across all types), `api_client.dart`
(`listings(sub:)`), `main.dart`; Test: `mobile/test/business_module_test.dart`, `business_screen_test.dart`

**Interfaces:**
- Consumes: `ModuleFrame`, `openModule`, API `submenu` and `sub`.
- Produces: `BusinessModuleScreen({api, category, isUr, sub, q, filters, onAskLehar})`.

- [ ] **Step 1: Failing tests:** scrolling asks for page 2 and adds it; a business on both pages shows once; a page with nothing new ends loading; a
  failed page keeps the list and shows "Try again"; the newer submenu wins over a slower old answer; no submenu row when the API sends
  none; "Near me" keeps the submenu; saved lists open without internet and never say "Open now"; "Sponsored" is shown.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement: 20 a page, next page when 600 pixels remain. Move the list code out of `directory_screen.dart`; do not copy it.
- [ ] **Step 4:** Run all app tests. Expected: PASS. Commit `feat(app): a full screen for every business type`.

### Task 5: Lehar in the app

**Files:** Modify `ask_screen.dart`, `api_client.dart` (`ask(module:)`), `main.dart`; Test: `mobile/test/lehar_module_test.dart`

- [ ] **Step 1: Failing tests:** "Ask Lehar" in Restaurants opens Lehar with the chip and sends `module: restaurant`; the cross removes it and the next
  question sends none; opening Lehar from the bottom bar sends none; "See all 14" opens the module with the same submenu, search and filters;
  no button when `see_all` is null or missing.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. **Step 4:** Run all app tests. Expected: PASS. Commit `feat(app): Lehar answers for the module you are in`.

### Task 6: Size, look and the test app

- [ ] Make a separate local database `dis_big` with 3,000 made-up restaurants and 500 notices; measure page 1, page 100, the submenu, and `ask`. Expected:
  each list answer within 0.5 s. If names make it slow, fix the query, not the limit. Drop `dis_big` afterwards.
- [ ] Draw every module screen in English and Urdu, light and dark, and at text size 2.0; look at each picture.
- [ ] Whole website suite, all app tests, and app 1.3.0's calls against the new API. Expected: all pass.
- [ ] Set 1.4.0+7 (`pubspec.yaml` and the menu), build a test app for this computer's site, and tap through it on `ApnaDera_Phone` only.
- [ ] Give the user the test app. **Stop here:** no push and no release until the user says so.
