# Section 7: Calendar

Date: 2026-12-28. Choice: C (Islamic dates, public holidays, town events and Ramadan times). Design approved in conversation; look
from `2026-12-27-calendar-mockup.html`.

## Goal

People in D.I. Khan can trust the Islamic date, see holidays and events in one place, and find sehri and iftar times every day of Ramadan.
Ramadan 1448 is expected around 8 February 2027.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. Islamic months

- New table `hijri_months`: Islamic year, month, first day (a normal date). One row per confirmed month.
- The admin page asks "When does {month} start?" from the 29th of the current month until it is answered. It offers only the possible dates.
- A month has 29 or 30 days. A date that would break this, against any confirmed month before it, or that is more than 2 days from the calculated date, is refused.
- Months after the last confirmed one follow on from it with the calculated lengths. If a month was skipped, its start is fitted between the confirmed months around it.
- A confirmed month never moves when a later one is confirmed. Before the first confirmation ever, months are calculated; that first answer also lines up the older calculated months, by at most 2 days.
- The admin can undo the latest answer.
- **Confirmed** shows when the month's start is confirmed. Everything else says **Expected**, including a 30th day until the next month is confirmed.
- The old "Days to add" box goes away. Its saved value is still used until the first month is confirmed. Saving or resetting prayer minutes no longer touches it.
- The Islamic date changes at midnight, as now.

## 2. Public holidays

- New table `public_holidays`: English name, Urdu name, first day, last day.
- The admin can add, change and delete. An end before the start, more than 15 days, or a missing name is refused, with the message beside its box.
- "Add the usual fixed dates" opens a tick list for the chosen year: Kashmir Day 5 Feb, Pakistan Day 23 Mar, Labour Day 1 May, Youm-e-Takbeer 28 May, Independence Day 14 Aug, Iqbal Day 9 Nov, Quaid-e-Azam Day 25 Dec. Nothing is saved until the admin ticks and saves. Ones already in the list are not added twice.
- The page reminds the admin to check the government's list. Eid and other moon-based holidays are added when announced; the calendar never guesses that an Islamic day is a day off.

## 3. Town events

- Live notices of the type Event appear on every day from start to end. They leave by the notice's own rules, and open the notice page.
- Funerals and all other notice types never appear. Nothing new is stored.

## 4. Calendar page

- Month grid with both dates; labels on wide screens, coloured dots on phones. Colour is never the only sign: each day has a spoken label.
- Each day is a link (`?m=2027-02&d=20`), so it works without JavaScript, by keyboard, and can be shared. Today is open by default; in another month, the first day that has something, or else the 1st.
- The day panel shows both dates, Confirmed or Expected, holidays, Islamic days, events, and in Ramadan the sehri and iftar times.
- "Today" button. "Coming up" lists the next 5 Islamic days and holidays, and always includes Ramadan and both Eids.
- A wrong month or day in the address opens today.

## 5. Ramadan times

- New page `ramadan.php`: 30 rows (day, date, sehri ends, iftar), a choice of Hanafi, Jafaria or Ahl-e-Hadith that is remembered on the device, today's times and a countdown.
- Sehri ends at Fajr and iftar is Maghrib of that fiqh, from the source already used for prayer times, with the admin's existing minute changes. They always equal the prayer times shown on the home page.
- Whole months are fetched at once and kept. If a time cannot be fetched, the page says so. It never shows a guessed time.
- Links appear on the home page, the calendar and the app from 30 days before Ramadan until Eid ul-Fitr. At other times the page gives the expected date of the next Ramadan.
- Until Ramadan is confirmed the table says Expected, and it moves when the admin answers.
- While Ramadan is only expected, one extra day follows the 30 rows, because it may begin a day later. "Eid Mubarak" appears only when Ramadan or Shawwal is confirmed.
- After iftar the card shows tomorrow's fast. An old page kept by the browser says it is a saved copy.
- Always shown: "Calculated times. Please follow your local mosque or imambargah if it differs."
- The page prints cleanly on one A4 sheet.

## 6. The app

- New screens Calendar and Ramadan times, opened from the Prayer screen and the menu, in Urdu and English, light and dark. The fiqh is the one already chosen on the Prayer screen.
- New address `api/v1/calendar.php`: one month (`?m=`), or the Ramadan table (`?ramadan=1`).
- The last loaded month and the Ramadan table open without internet and say they are a saved copy, because dates and events may have changed.
- **Fault fixed:** the app never showed today's Islamic date, because the server called a function that did not exist. Apps already installed will also get it.

## 7. Lehar

| Question | Answer |
|---|---|
| "aaj iftar kab hai", "sehri ka waqt" | Today's or tomorrow's times for the fiqh named, or all three; all year, for other fasts too |
| "kal chutti hai?", "next holiday" | From the holiday list; says when it is a Sunday. If nothing is listed: "I have no holiday listed for that day", never "it is a working day" |
| "14 august", "eid kab hai", "ramzan kab hai" | Date and days left, with Expected or Confirmed |
| "is hafte koi event hai?" | Live events in those days, or that none are listed |

- Answered from our own data, not by the AI. Questions that name a business type stay business searches ("iftar ke liye restaurant", "eid pe pharmacy").

## 8. Not in this section

Sehri and iftar alarms, times for each mosque, personal reminders, collecting holidays or moon news from other websites, adding events straight to the calendar.

## 9. Checks

- Tests for every rule above: 29 and 30 day months, skipped months, refused dates, undo, year change, confirmed months staying put, running the database change twice, only live events shown, admin pages closed to others.
- Ramadan times compared with the home page's prayer times for the same day and fiqh; a failed fetch; Ramadan across two normal months.
- Lehar compared before and after on the saved real questions.
- Every changed page viewed in English and Urdu, light and dark, 390 px and 1360 px; the app screens on the emulator.
- By the user before Ramadan: sehri and iftar compared with a printed local timetable, and the Urdu wording read.
