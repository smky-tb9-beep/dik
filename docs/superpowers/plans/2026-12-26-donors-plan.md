# Plan: Section 4, blood donors

Spec: `docs/superpowers/specs/2026-12-26-donors-design.md`. Local only; commit after each part; nothing is pushed or released.

## Part A: data and rules
1. Back up the local database `dis`. The backup stays in `storage/backups/` (not in git).
2. `schema.sql`: donors get WhatsApp, best time, date confirmed, date of the ticks; new tables for number openings, reports and blood requests; users get "numbers stopped". Safe to run twice; tried on the test database first.
3. `src/donors.php`: one rule for "on the list", matching table, search with pages, opening a number with the daily limit, confirm, gave today, reports.
4. `src/blood.php`: requests (clean, save, resend, extend, found, take down, ask again, matching donors), reusing the notice helpers for contact, time and status.
5. `src/review.php`, `src/admin.php`, `src/auth.php` (account deletion), API for donors and requests, old app behaviour.
6. Tests for every rule; all server tests.

## Part B: website
7. Donors page, "Show number", report forms, request list, request page, request form, donor form.
8. My account: the 6-month question, requests you can help with, donor card, my requests.
9. Admin: review queue items, reports, request edit, donors page reasons.
10. Popup for matching donors (shared with notices), Lehar, home page, privacy page, Urdu.
11. Walk-through in a browser, with and without JavaScript; jobs and notices again; pages viewed in both languages, light and dark, phone and computer size. Local commit. **The user tries the website.**

## Part C: app (after the user has tried Part B)
12. Donor search with area, numbers one at a time, reports, requests, forms, My account, popup, Lehar cards.
13. App tests, run against a test server; one test build. Local commit. **The user tries the app.**

## Risks
- Health information: we keep only blood group, donation date and the date of the ticks.
- Hiding donors by date could empty a small list: existing donors start as confirmed, and the admin page says why someone is not shown.
- Phone numbers must not leak through any other road (Lehar, old app list, saved pages): each has a test.
- The popup and review queue are shared with notices and jobs: their tests and walk-throughs run again.
