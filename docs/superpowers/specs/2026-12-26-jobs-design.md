# Section 2: jobs

Date: 2026-12-26. Design approved in conversation; look approved from `2026-12-26-jobs-mockup.html`.

## Goal

A job seeker can find a suitable job and knows the pay, the requirements and how to apply. An employer can publish one
advertisement with one post or many, with pictures of a printed advertisement. The admin can judge it quickly.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. An advertisement

**Who is hiring** is one of:

| Choice | Employer name | Label shown |
|---|---|---|
| My shop | An approved business the person owns, chosen from a list | Approved shop, linked to its page |
| Another business or family | Typed | None |
| Government office | Typed office or department | Government |

- "My shop" appears only when the person owns an approved shop. If that shop is later hidden or changes owner, the label and link disappear.
- "Government" describes the job. It does not say that the office itself posted it.

**Posts:** 1 to 20. Each has a name and type of work (required), people needed (1 to 9,999, default 1), education
(default "Any"), requirements such as experience (optional), and pay (optional).

- Pay is text up to 60 characters, because advertisements say "25,000 to 30,000", "Scale 12" or "per day". An empty pay shows "To be discussed".
- Types of work: shop and sales, driver, teacher, medical, office and computer, security, cook and hotel, skilled trade, labour, home help, other.
- The advertisement's title is made from the post names: up to three names, then "and 2 more". Nobody types it.

**For all posts:** area; job time (full-time, part-time, daily wage, internship); open to (anyone, men, women);
details (20 to 3,000 characters, optional when there is a picture); last date (today to 60 days ahead).

**Pictures:** up to 3, JPG, PNG or WebP, 5 MB each. "Where is it from?" is optional.

- Before approval only the poster and admins can open a picture. After approval everyone can. When the job is no longer live it is private again.
- Location data saved inside a phone photo is removed.
- Pictures are deleted with the account, or when the poster replaces them.

**Applying:** at least one of phone, WhatsApp, address, website link (`https://` or `http://` only).

- A government advertisement also needs an official website or a picture, so the admin can check it.
- The phone is filled in from the chosen shop, never from the account, because the account phone is private.
- People apply directly. Apna Dera does not collect applications or CVs.

## 2. Public pages

- **Jobs list:** search over post names, employer, area and details; filters for type of work, area and job time; tabs for all,
  government, shops and private, closing this week. 20 to a page. Paid jobs come first with "Sponsored", as now.
- A filter matches when any post in the advertisement matches.
- **Job page** (`job.php?id=`): posts table, details, pictures, how to apply, last date, WhatsApp share, and "Never pay money to get a job".
- A job that is filled, expired or taken down shows "This job is closed" with a link to open jobs, and no contact details.
- The website link opens in a new tab and carries no endorsement (`nofollow`).

## 3. After posting

| Job is | The poster can |
|---|---|
| Waiting | Edit, take down |
| Not accepted | Read the reason, fix and resend |
| Live | Mark as filled, extend, take down |
| Filled, expired or taken down | Post again |

- **Mark as filled** is a new status, separate from taken down. It cannot be undone; "Post again" covers mistakes.
- **Extend** changes only the last date, to at most 60 days from today, and needs no review.
- **Post again** opens the form with the old details and pictures, as a new advertisement that needs approval.
- The words, posts and pictures of a live job cannot be changed by the poster, as decided in Section 1.

## 4. Admin

- The review queue shows every field, all posts and the pictures.
- A notice above the job appears when a government job is sent by someone who is not an admin, or when the text mentions a fee,
  deposit, advance or registration money (English, Urdu, Roman Urdu). It never blocks; the admin decides.
- The admin can edit everything, including posts and pictures. A job an admin posts still goes through the queue.
- Ready-made reasons added: "The picture cannot be read", "Asks for money", "Please add the official website".

## 5. Lehar and the app

- Lehar uses the type of work and area in the question: "driver job in Saddar" gives matching jobs. When none match it says so and
  shows the newest ones under their own heading. Each result links to the job page.
- The app gets the same list, filters, job page, form, pictures and actions. Pictures come from camera or gallery.

## 6. Existing data and older apps

- Every existing job becomes a private advertisement with one post: type "other", education "Any". Its contact text stays and is shown as written.
- App 1.2.x keeps working: it still receives title, employer, area, description and contact, and may still send those five fields and a date.

## 7. Not in this section

Applying inside Apna Dera, CVs, alerts for new jobs, reading text out of pictures, pay filters, and automatic collection of government jobs.

## 8. Checks

Tests for every rule above, including who can open a picture at each status, old-app requests, account deletion, running the
database change twice, and unsafe links. Every changed page viewed in English and Urdu, light and dark, 390 px and 1360 px.
