# Build plan: Section 3, notices

Rules: `docs/superpowers/specs/2026-12-26-notices-design.md`. Look: `docs/superpowers/specs/2026-12-26-notices-mockup.html`.
Everything stays on this computer. No push and no app release until the user says "go live". Tests are written before the code in each step.

## Part A: data and rules
1. Back up database `dis`. `schema.sql`: on `notices` type, lost, area, place, starts_at, ends_at, phone, whatsapp, source, official,
   important; status `solved`; table `notice_photos` (removed with its notice). `expires_at` stays and is always the last day.
2. Move the picture saving, copying and clean-up out of `job_save` into helpers both jobs and notices use. The job tests must keep passing unchanged.
3. `src/notices.php`: check, create, edit, resend, extend, solve, copy, search and filters, popup choice, warnings, one "is it live" rule used everywhere.
4. `src/auth.php`: account deletion also removes notice picture files. `public/photo.php`: notice pictures.
5. `public/api/v1/notices.php` and `auth.php`: new fields, filters, `important` list and actions; the old request shape still accepted.

## Part B: website
6. `post_notice.php`: the new form; `forms.js` shows only the fields of the chosen type. Without JavaScript all fields show and the server ignores those that do not belong.
7. `notices.php` and new `notice.php`.
8. The popup in `src/view.php`, on public pages only.
9. `my.php`: solved, extend, post again. `admin.php`, `admin_posts.php`: all fields, pictures, two ticks, warnings, urgent first.
10. `src/assistant.php`, `src/ai.php`: notices by type and area, with links and the official label.
11. Urdu for all new text; privacy page: notice pictures and contact details are public while the notice is live.
12. Full tests, a walk-through from posting to solved, all page views. Local commit. **The user tries the website.**

## Part C: app (after the user has tried Part B)
13. API client, popup, list with filters, notice page, form with pictures, actions in My account, notice cards in Lehar's answers.
14. App tests, run against a test server; one test build. Local commit. **The user tries the app.**

## Risks
- Step 2 touches finished Jobs code: the existing job tests and walk-through are run again.
- "Live" now ends at a minute, not a day: list, page, pictures, Lehar and the app must share one rule.
- The database change touches the user's local notices: backup first, and it must be safe to run twice.
