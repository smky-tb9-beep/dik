# Section 3: notices

Date: 2026-12-26. Design approved in conversation; look approved from `2026-12-26-notices-mockup.html`.

## Goal

People see news that matters to them in time, and can tell confirmed news from a member's word. Someone who finds a lost
thing can reach its owner. The admin can judge a notice quickly, the urgent ones first.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. A notice

Every notice has a type, a title (5 to 150 characters), details (10 to 2,000), an area, and up to 3 optional pictures.

| Type | Also asked | Ends |
|---|---|---|
| Power, gas or water | Start and end time (required), source | At the end time |
| Road or traffic | Start and end time (required), source | At the end time |
| Government or office | Source; date and time it is about (optional) | At the end of "show until" |
| Event | Place, start (required), end (optional) | At the end time, or at the end of the start day |
| Lost and found | Lost or found (required), contact (required) | At the end of "show until" |
| Death or funeral | Place, time of the prayer (required) | At the end of that day |
| Other | Nothing more | At the end of "show until" |

- No notice may end in the past or more than 60 days ahead. An end must be after its start. A cut that has already started can still be posted.
- **Proof:** power, road and government notices need a source or a picture.
- **Contact:** phone, WhatsApp or both. Optional except for lost and found. The account phone is never filled in or shown.
- For a found thing, the form advises keeping back one detail, so that the owner can prove it is theirs.
- Pictures follow the job rules: JPG, PNG or WebP, 5 MB each, location data removed, and private unless the notice is live. The poster and admins can always open them.

## 2. Official and important

- **Official** shows only when an admin ticks "I checked the source". It can be ticked only for power, road and government notices. Every other notice says "Shared by a member" with the poster's name, as now.
- **Important** is a separate admin tick. Only important notices pop up.
- Both ticks can be changed later under Jobs & notices. They are cleared when a poster edits and resends. A poster can never set them.

## 3. The popup

- Shown when a person opens any public page of the website, or opens or returns to the app. Not on forms, login or admin pages, where it would interrupt work.
- It shows the newest important live notice this device has not seen: title, time, first lines, type and label, with "Close" and "See notice".
- If there are more, one line says how many and leads to the list. All of them then count as seen, so nobody gets popups in a row.
- Seen notices are remembered on the device only; nothing about the visitor is stored on the server.
- The website popup can be closed by keyboard and is read out by screen readers. Without JavaScript, important notices are still first in the list.
- With no internet the app shows no popup: old news could be wrong.

## 4. Public pages

- **List:** search in title, details, area and place; filters for type and area; tabs for all, today and tomorrow, official, lost and found. 20 to a page.
- Order: important, then paid ("Sponsored", as now), then newest.
- **Notice page** (`notice.php?id=`): when and where, details, pictures, source, contact, WhatsApp share. A closed, waiting or unknown notice shows only "This notice has ended".
- The home page shows the first notice in the same order.

## 5. After posting

| Notice is | The poster can |
|---|---|
| Waiting | Edit, take down |
| Not accepted | Read the reason, fix and resend |
| Live | Extend, take down; lost and found also "Found / solved" |
| Ended, solved or taken down | Post again (needs approval) |

- **Extend** changes only the end, within 60 days, without a new review. It is offered for types with an end time or a "show until" date, not for a funeral.
- **Found / solved** is a new status and cannot be undone; "Post again" covers mistakes.

## 6. Admin

- Notices that start within 24 hours, or have already started, come first in the review queue and say so.
- A warning appears when a member's text looks like a sale or advert (English, Urdu, Roman Urdu). It never blocks.
- Ready-made reasons added: "Shop offers are not notices", "Please add the source", "The picture cannot be read".
- The admin can edit everything, including pictures. An admin's own notice also goes through the queue.

## 7. Lehar and the app

- Lehar uses the type and area in the question ("bijli kab jayegi Saddar mein") and says whether each notice is official.
- When nothing matches it says it has no such notice, not that there is no power cut, and shows the newest ones under their own heading.
- Results open the notice page, on the website and in the app.
- The app gets the same popup, list, filters, notice page, form, pictures and actions.

## 8. Existing data and older apps

- Existing notices become "Other" with no area and end as before.
- App 1.2.x keeps working: it still receives title, body, poster and date, and may still send title, body and date. Those arrive as "Other".

## 9. Not in this section

Alerts on a closed phone (needs a Firebase account; decided when preparing to go live), alerts by area, comments, and automatic
collection of notices from other websites.

## 10. Checks

Tests for every rule above, including who can open a picture at each status, a poster trying to set "Official" or "Important",
end times to the minute, old-app requests, account deletion, and running the database change twice. Every changed page viewed in
English and Urdu, light and dark, 390 px and 1360 px.
