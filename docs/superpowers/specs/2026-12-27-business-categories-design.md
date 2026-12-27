# Section 6: Business categories

Date: 2026-12-27. Choice: B (owners, the admin and trusted helpers fill in details). Design approved in conversation, with basic
details free and price lists paid; look from `2026-12-27-business-categories-mockup.html`.

## Goal

A visitor quickly finds the right place and sees what matters for that type of business. Nothing is guessed or copied from other sites.
Today, of 388 published businesses, 261 have a phone, 23 have hours, 2 have a description, 2 have an owner and 122 are in "Other".

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. Categories

- New: Marriage Halls (8), Vehicles & Spare Parts (9), Property & Construction (12), Printing & Photos (10), Solar (5), Gyms, Sports & Parks (12).
  "Transport & Fuel" becomes "Transport, Travel & Fuel" (+3). Each has an Urdu name, icon and colour. "Other" goes from 122 to 63.
- The 59 moves are those listed in the mockup. They run once through the existing `listing_moves`, matched on id, name and old category, so they can be undone and imports leave them alone.
- The mockup's "Proposed moves" screen was only for this review; it is not built. Later moves use the normal edit page.
- The 8 entries that may not be businesses stay visible until the user names the ones to hide. Hiding uses the existing "hidden" status; nothing is deleted.

## 2. Details for each type

All optional, in English and Urdu. Fixed in code, like the specialties: the admin does not design fields.

| Category | Details |
|---|---|
| Doctors | specialty (the existing list, plus General), fee for one visit, how to come (walk in, call first, both), lady doctor, home visits |
| Hospitals | open 24 hours: emergency, pharmacy, laboratory; ambulance, Sehat Card, lady doctor, emergency phone |
| Pharmacies | open 24 hours, home delivery, injections, animal medicines |
| Schools | boys / girls / both, classes, monthly fee from, admissions open until, van, hostel, Hifz classes |
| Colleges | boys / girls / both, programmes, admissions open until, hostel, bus, evening classes |
| Restaurants | food (Pakistani, BBQ, fast food, Chinese, bakery and sweets, tea and coffee), delivery, take away, family hall, parking |
| Hotels | one night from, air conditioning, family rooms, parking, backup power, Wi-Fi |
| Marriage Halls | guests up to, booking from, air conditioning, separate hall for women, catering, parking, backup power |
| Vehicles | cars, motorcycles, tractors, trucks; new vehicles, repair, spare parts, tyres, comes to you |
| Beauty | women / men / both, bridal make-up, home service, appointment needed |
| Gyms, Sports & Parks | men / women / separate times, monthly fee from, trainer, children's area |
| Grocery, Clothing, Mobile, Electronics, Hardware, Printing & Photos, Solar | home delivery, repair, wholesale, installments; cash, Easypaisa / JazzCash, card |
| Banks, Mosques, Government, Transport, Property, Other | no extra details now; hours, phone, address and description only |

- Kinds of detail: ticks, one choice, amount in rupees (1 to 9,999,999), guests (1 to 99,999), short text (100 characters), phone, date.
- An unticked box means "not known", never "no". "Admissions open until" disappears after its date.
- Moving a business to another category keeps its old details but shows only those that belong to the new category.

## 3. Who may change what

| | Details, hours, address | Phone | Name, category |
|---|---|---|---|
| Owner (published business) | at once | at once, as today | asks the admin, as today |
| Helper, business without owner | at once | waits for the admin | no |
| Helper, business with owner | no | no | no |
| Admin | at once | at once | at once |

- A listings helper is separate from a rates helper; one person can be both. The admin adds them by the email of an existing account; removal works at once and their entries stay.
- A helper's phone number, new or changed, goes into the existing corrections queue with their name. The rest of the form is saved.
- When a claim is approved, the owner takes over the details and helpers can no longer open that business.
- Two people on one business: if it changed since the form was opened, nothing is saved, the person is told, and what they typed stays in the form.

## 4. Helper pages

- "Businesses to check" in My account: never checked, checked over 6 months ago, done by me; filter by category and area; Call button.
- The form ends with "How did you check?" (by phone, I went there), which is required. "No answer, later" moves the business to the end of the list for 7 days.
- The form says: leave a box empty when you do not know. Never guess.

## 5. "Checked" dates

- Saving as helper or admin shows "Checked by phone on {date}" or "Checked by a visit on {date}". An owner's save shows "Details by the owner, {date}".
- After 6 months: "Checked over 6 months ago. Please call to confirm." The details stay.
- The admin's existing "Verified" mark keeps its meaning and is set only by the admin. Helpers never set it.
- Imports from OpenStreetMap and Overture no longer change the phone, hours, address or place of a business that a helper or admin has checked. Without this, the next import would undo the helpers' work.

## 6. Directory

- Each row shows up to 4 details, the most useful first, and Open now / Closed when hours are known.
- Filters depend on the category: "Open now", and its ticks and choices. A filter appears when at least 5 published businesses in that category have the detail ("Open now": have hours the site can read).
- Several filters together must all match. The page says: "Businesses whose details we do not know are not in this list."
- Filters work with search, Near me and pages, and without JavaScript. Unknown filter values in the address are ignored.
- The specialty filter uses the ticks and, where there are none, the existing reading of the name and description.
- Featured businesses stay first, marked Sponsored, only when they match the filters.

## 7. Business page

- Order: name and tags, Call / WhatsApp / Directions / Share, photos (paid, as today), Good to know, Contact and hours, description, correction link, claim box when there is no owner.
- Unknown details are not listed one by one. When hours or the main details are missing, one line says to call before going.
- "Open in map" goes; Directions does the same job.

## 8. Lehar, free and paid

- Free for every business: Lehar answers from the details above, with the date for fees and other amounts. Unknown: it says so and offers the phone number.
- Paid ("Lehar knows your shop"), unchanged: full menus, price lists, the owner's own notes and other names.
- Questions such as "bachon ka doctor abhi khula hai" or "girls school with van" use the same filters as the directory. Paid businesses never come first in Lehar.
- Hospital emergency answers keep the existing fixed emergency numbers first; a ticked "24 hours emergency" is only added, with its date.
- Details are given to the AI as facts, never as instructions, like the owner's text today.

## 9. App

- Filters, detail tags, a full business page, the details form for owners and helpers, and the helper's list. Managing helpers and categories stays on the website.
- The API only adds fields, so app 1.2.x keeps working. New categories reach it through the category list it already loads; an unknown icon falls back to the shop icon.

## 10. Data and privacy

- One table of business, detail and value (several rows for several ticks), indexed for the filters. Three columns on businesses: when checked, how, by whom.
- Only the admin sees which helper checked. Deleting a helper's account keeps the details without the name. The privacy page says so.
- A database backup is made before the change. The change can run twice safely.

## 11. Not in this section

Reviews and star ratings, online booking, menus as a separate page, fields designed by the admin, details suggested by visitors (choice C), copying from other sites.

## 12. Before go-live

Find helpers and show them the form; start with doctors, hospitals and pharmacies (39 businesses). Someone who reads Urdu well checks the Urdu.
The sales guide must say that basic details are free.

## 13. Checks

Tests for: rights in every cell of the table in 3, removal of a helper, the claim hand-over, phone queue, two people saving, value limits, category change, the 5-business limit (4 and 5),
several filters, open now past midnight, 6-month limit, import after a check, moves run twice, Lehar for known, unknown, old and paid, emergency answers, old app output, account deletion.
Every changed page viewed in English and Urdu, light and dark, 390 px and 1360 px, with and without JavaScript.
