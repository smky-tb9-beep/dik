# Section 1: accounts, roles, and the new look

Date: 2026-12-26. Approved in conversation; look approved from `2026-12-26-accounts-redesign-mockup.html`.

## Goal

The admin can see who is registering and what is proven about them. People can see what happened to everything they
sent. The account, business and admin pages, and the public cards, get the approved look.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live". Website and app go live together.

## 1. Accounts and roles

One account can hold several roles. A tick is what the person says; an approval is what is proven.

| Role | What gives it | Approved by |
|---|---|---|
| Business owner | An approved business they own (new listing or claim) | Admin, per business |
| Blood donor | An approved donor entry | Admin |
| Hiring | Nothing at sign-up | Admin, per job |

- Sign-up adds a **phone** (Pakistani format, same check as elsewhere) and **"What will you use Apna Dera for?"**:
  own a business, donate blood, hire, just looking. At least one is required. "Just looking" cannot be combined with the others.
- After sign-up: one tick opens its form; several ticks, or "just looking", open My account, which lists the next steps. A `next` link, if present, wins.
- Name, area, phone and ticks can be changed any time and need no review.
- Removing a tick never removes an approved business or donor entry.
- The account phone is seen by the owner and admins only. The privacy page says so in English and Urdu.
- Phones are not verified by SMS. Two accounts may share a phone (families do); the admin sees the number.

**Accounts without a phone** (existing accounts, or sign-ups from app 1.2.x) can log in and browse. Before sending a business, claim,
donor entry, job or notice they must add one: the website opens the details form and returns them; the API answers 422 with a
clear message. The sign-up API accepts a missing phone and roles, so installed apps keep working.

## 2. Donor approval

- Donor entries get a status: pending, approved, rejected. Existing donors become approved.
- Only approved, available, not hidden donors appear on the website, in the app, in Lehar's answers and in the home page count.
- Changing blood group or phone returns the entry to pending. Changing area, last donation or availability does not.
- `hidden` stays as the admin's block: a hidden donor cannot return by saving again.

## 3. Review results

- Businesses, claims, donors, jobs and notices store an optional rejection reason (up to 300 characters). Approving or resending clears it.
- A post the owner takes down is **removed**, not rejected, so the two are never confused. The admin cannot restore a removed post.
- Rejected items show the reason and "Fix and resend", which returns them to the queue. A business keeps its photo unless a new one is added.
- Owners can edit their own waiting or rejected jobs and notices. A live one can be taken down but not edited.
- No emails or phone alerts in this section; results appear in My account.

## 4. Pages

- **My account** (`my.php`, menu label "My account"): details, roles, businesses, jobs and notices with statuses. Editing a business moves to its own page.
- **Review queue**: one list, oldest first, filtered by type. Each item shows the person's name, phone, ticks and proven roles:
  owner of an approved shop, approved donor, or individual. Reject opens the reason box with ready-made reasons.
  Corrections to listings stay in the queue as their own type.
- **Admin menu**: grouped side menu on wide screens, a swipeable row on phones.
- **Listings**: one panel for search, filters and table; rows become cards on phones. Hide moves to the edit page.
- **Forms**: sections with help beside them, errors under the field, send button always in view.
- The same components are used on every other admin page, the directory, and the job, notice and donor cards. Their fields do not change here; that is each section's own work.
- The Lehar orb is not shown on admin pages.
- Colours, font and icons stay. No decorative motion. English, Urdu (right to left), light, dark, 390 px and 1360 px must all work.
- Every page works without JavaScript, including reject with a reason.

## 5. App

Sign-up fields, account page with roles, statuses and reasons, fix and resend, donor status, and matching cards and forms.
API changes only add fields; nothing existing is renamed or removed.

## 6. Data

- `users`: `phone`, `uses` (set of business, donor, hire, look).
- `donors`: `status`, `reject_reason`.
- `businesses`, `claims`, `jobs`, `notices`: `reject_reason`.
- `jobs`, `notices`: status gains `removed`.
- `schema.sql` stays safe to run again on the live database. Marking existing donors approved must happen once only, never on later runs.
- Deleting an account still deletes all of this.

## 7. Build order

1. Data, rules and API, with tests.
2. New look and web pages.
3. App.

## 8. Tests

- Donor visibility by status in every place listed in section 2; what does and does not send an entry back to review.
- `schema.sql` run twice leaves a new pending donor pending.
- Phone needed for all five kinds of submission, on the website and the API; old-style API sign-up still works.
- Nobody can edit or resend another person's item; nobody but an admin sees an account phone.
- Reject reason saved, shown to the owner, cleared on approval and resend; removed posts cannot be restored.
- Every changed page looked at in both languages, both themes and both widths.

## Not included

SMS codes, Google sign-in, email verification (to be decided before going live), alerts, and new fields for jobs, notices,
donors, mandi, categories or the calendar.
