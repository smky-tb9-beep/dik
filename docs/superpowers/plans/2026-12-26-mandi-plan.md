# Plan: Section 5, Mandi rates

Spec: `docs/superpowers/specs/2026-12-26-mandi-design.md`. Local only; commit after each part; nothing is pushed or released.

## Part A: data and rules
1. Back up the local database `dis` into `storage/backups/` (not in git).
2. `schema.sql`: items get group, units for each list and hidden; rates get the list and who saved them (key: item, list, day); a table for list photos; users get "rates helper"; new items. Safe to run twice; tried on the test database first.
3. `src/mandi.php`: latest prices with age and change, history, saving with the large-change question, items, helpers, photos, share text.
4. Lehar (`src/assistant.php`, `src/ai.php`), API (old app output kept separate), account deletion.
5. Tests for every rule; all server tests.

## Part B: website
6. Rates page, item page with chart, photo of the list.
7. Entry form for helpers and admin, link in My account, admin page (helpers, entries, items).
8. Home page, privacy page, Urdu.
9. Walk-through in a browser, with and without JavaScript; pages viewed in both languages, light and dark, phone and computer size. Local commit. **The user tries the website.**

## Part C: app (after the user has tried Part B)
10. Both lists, item page, search, share, entry form with photo, home page strip, Lehar.
11. App tests, run against a test server; one test build. Local commit. **The user tries the app.**

## Risks
- The key of the rates table changes: backup first, tried on the test database, row count compared before and after.
- A helper's wrong price is public at once: large-change question, name of the person kept, correction by the admin.
- Old prices looking new: the 7-day rule is in one function used by pages, app and Lehar, and has its own tests.
