# Section 4: blood donors

Date: 2026-12-26. Design and look approved in conversation; look from `2026-12-26-donors-mockup.html`. Blood requests: choice B (shown after admin approval).

## Goal

A family finds people who can really give blood, quickly. Donors are not worn out by useless or bad calls. The admin keeps fake
requests and people asking for money out.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. Who is on the donor list

A donor is shown only when all of these are true: approved, not hidden by the admin, "available" is on, the last donation is 12
weeks (84 days) ago or more or was never given, and they confirmed within the last 6 months (180 days). The same rule is used on the
website, in the app, in Lehar and in the home page count.

- **I gave blood today** sets the last donation to today. The donor returns by themselves after 84 days.
- **Can you still give blood?** is asked in My account when 180 days have passed. "Yes, I can" confirms and shows the donor again; "Not now" switches "available" off. Saving the donor form also confirms.
- Existing donors count as confirmed on the day of the change, so nobody disappears at once.

## 2. Donor form

Blood group, last donation (optional), available, phone, WhatsApp (optional), area, best time to call (any time, day, evening).

- Two ticks are required from a new donor: "I am 18 to 60 years old, weigh 50 kg or more, and am in good health", and "I agree that my name, blood group and area are shown to everyone". Existing donors are asked when they next edit. We store only the date of the ticks, no health details.
- A changed blood group, phone or WhatsApp goes back to review, as blood group and phone do now. Other changes do not.

## 3. Finding a donor

- The visitor picks the **patient's** group. Donors with the same group come first, then other groups that can usually give red cells to it. O- comes last among those, because it is rare and needed for O- patients.

| Patient | Donors shown |
|---|---|
| O- | O- |
| O+ | O+, O- |
| A- | A-, O- |
| A+ | A+, A-, O+, O- |
| B- | B-, O- |
| B+ | B+, B-, O+, O- |
| AB- | AB-, A-, B-, O- |
| AB+ | all groups |

- Within a group: matching area first, then those who gave longest ago or never. 20 to a page. The exact donation date is replaced by month and year.
- The page, the app and Lehar always say: "The hospital always tests and decides."

## 4. Phone numbers

- Guests see no numbers. A logged-in person opens one donor at a time ("Show number"): phone, WhatsApp, best time to call.
- At most 20 different donors a day per account; opening the same donor again that day does not count. Admins have no limit.
- Every opening is saved (who, which donor, when), deleted after 90 days, and named in the privacy page. The donor sees only how many people opened the number in the last 30 days.
- The app does not keep donor numbers on the phone for use without internet.

## 5. Reports

- **Report a problem** on a donor whose number the person has opened: number does not work, not a donor, asked for money, other. One open report per person and donor.
- **Report a caller**, for donors: the caller's number, what happened (asked for money, rude, no real need, other) and a short note.
- Both arrive in the admin's review queue. For a donor report the admin can hide the donor or ignore it. For a caller report the admin sees which accounts with that number opened the donor's number, and can stop an account from opening numbers and asking for blood, or ignore it. The stop can be undone.

## 6. Asking for blood

| Field | Rule |
|---|---|
| Blood group | Required |
| Bags | 1 to 10 |
| Hospital, area | Required |
| Needed by | Date and time, later than now, at most 7 days ahead |
| Contact name, phone | Required; everyone sees them; the account phone is never filled in |
| WhatsApp, note (300 characters) | Optional |

- No patient name, illness or picture. The form says so.
- At most 2 waiting or live requests per person. The person needs an account with a phone, as for every other post.
- The form and the "sent" message tell the family to call matching donors now and to ask the hospital blood bank.

| Request is | The poster can |
|---|---|
| Waiting | Edit, take down |
| Not accepted | Read the reason, fix and resend |
| Live | Blood found, extend (within 7 days of now, no new review), take down |
| Ended, found or taken down | Ask again (needs approval, new time) |

- A request ends at its minute. Closed requests are deleted after 30 days.
- **Order everywhere:** needed soonest first. Requests are never sold a better place.
- **Request page** (`blood.php?id=`): group, bags, hospital, time, note, who can usually give, contact, WhatsApp share, and "Giving blood is free. Never pay for blood and never ask for money." A closed, waiting or unknown one shows only "This request has ended".

## 7. Telling matching donors

- An approved donor who is on the list (section 1) and whose group can help sees the request in My account, and once as a popup on the public pages and when opening or returning to the app.
- Only one popup at a time: a blood request comes before an important notice. Seen requests are remembered on the device only. Nobody sees a popup for their own request.
- Anyone else gets no popup. The two most urgent requests are shown at the top of the donors page.

## 8. Admin

- Blood requests come first in the review queue, soonest needed first, then urgent notices, then the rest. Each shows "Urgent: needed by …" and a tip to call the contact or the hospital first.
- A warning appears when the note mentions money (English, Urdu, Roman Urdu). It never blocks.
- Ready-made reasons: "We could not reach the contact number", "Do not write the name or illness of the patient", "Blood cannot be sold or bought".
- The admin can edit a request, and take down a live one. The donors page also shows why a donor is not on the list (gave recently, not confirmed, not available).

## 9. Lehar

- "O+ donor chahiye", "khoon chahiye" and similar: donors for that patient's group, marked same group or can usually give, without numbers; each leads to the donors page. Then open requests, if any.
- "Who needs blood" shows open requests as links.
- Lehar never says who may safely receive blood beyond the table above, and always adds the hospital line.

## 10. The app and older apps

- The app gets the donor search with area, "Show number", reports, the request list, page and form, My account actions, the popup, and request cards in Lehar's answers.
- App 1.2.x keeps working: its list still holds phone numbers for logged-in people, but only for up to 20 donors a day, counted like "Show number". Existing donors can still save. A **new** donor there is told to update the app, because the two ticks cannot be asked.

## 11. Not in this section

Alerts on a closed phone (needs Firebase; decided when preparing to go live), SMS, checking a phone number by code, blood bank
stock, donation certificates, distance on a map.

## 12. Before go-live

A local blood bank or doctor should check the 12 weeks, the age and weight line, and the table in section 3. Sources: Punjab Blood
Transfusion Authority (12 weeks; ages 16 to 60), WHO (50 kg). Someone who reads Urdu well should check the Urdu text.

## 13. Checks

Tests for every rule above: the table for all 8 groups, the day limits (day 83 and 84, day 180 and 181), the 20-a-day limit also through
the old app's list, guests never receiving a number, reports only after opening, the request limit and minute end, who can do what at each status,
the popup only for matching donors, account deletion removing openings, reports and requests, and the database change run twice. Every changed page viewed in
English and Urdu, light and dark, 390 px and 1360 px. The jobs and notices walk-throughs are run again where shared code changes.
