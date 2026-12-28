# App modules: one full screen for each module

Date: 2026-12-28. Look approved from `2026-12-28-app-modules-mockup.html`. App and API; the website keeps its pages.

## Goal

Each module stays easy to use with hundreds of notices or thousands of restaurants. Every module has its own screen, colour, submenu, search
and filters, and Lehar answers for the module you are in.

## What we know today (live site, 2026-12-28)

- 45 restaurants: 35 with a phone, 4 with hours, 0 with an area, 0 with a food type. So there are no restaurant filters to show yet.
- Explore asks for 40 businesses and never loads more. Jobs and Notices already load 20 at a time.
- City holds Mandi, Donors, Jobs and Notices as four small tabs.

## 1. One module screen

- One shared frame: coloured top with Back, title and Add; search; submenu; filters; list; "Ask Lehar"; the same bottom bar.
- Phone Back returns to the menu you came from, then to Home. A module keeps its search and place in the list while the app is open.
- Colours: Restaurants C2410C, Doctors and health 0369A1, Schools and colleges 6D28D9, Jobs 4338CA, Notices 92400E, Blood B91C1C,
  Mandi 3F6212, Calendar 0F766E. Other business types use the green already in the app. White text on each must pass 4.5:1; dark mode uses
  a light tint for text on dark cards. Colour is never the only sign: the title and icon always say where you are.
- Lehar and the bottom bar are the same in every module.

## 2. City

- The tabs become tiles: Jobs, Notices, Blood, Mandi rates, Calendar, and Ramadan while its page is open. Each tile has one live line
  ("18 open jobs"). With no internet or no answer, the line is left out, never shown as 0.
- Every link that opened a City tab (home, menu, Lehar) opens the module instead.

| Module | Submenu |
|---|---|
| Jobs | All, Government, Shops and private, Closing this week |
| Notices | All, Power cuts, Events, Lost and found, Funerals, Road, Office |
| Blood | Requests, Find donors |
| Mandi | the two price lists it has now |
| Calendar | Month, and Ramadan while its page is open |

- Notices: "Today and tomorrow", "Official" and area become filters. Important notices stay first.
- Adding a post, being a donor and "my posts" stay in My account; the Add button opens the right form there.

## 3. Explore and the business modules

- Explore opens on tiles for the business types with their counts, and one search across all of them.
- One screen serves every type. Submenu for Restaurants: All, Pakistani, BBQ, Fast food, Chinese, Bakery and sweets, Tea and coffee.
  Doctors: specialties. Schools: Boys, Girls. Types without a submenu show none.
- A submenu item shows only when at least one business matches, with its count.
- When a business has no food type entered, its name and description decide, as Lehar already does ("BBQ Night Corner" is under BBQ).
  An entered type always wins over the name. This is for the submenu only: the business page never shows a guessed type.
- "Open now" and the other filters keep the rule of 5 businesses with that detail. Hours that are not known are never called closed.
- "Near me" stays. There is no area filter for businesses until areas are filled in; search already finds a road in the address.
- The list loads 20 at a time while scrolling, without repeats. If a page fails, the list stays and "Try again" shows at the end.
- Sponsored stays labelled, and only at the top of browsing, as now.

## 4. Lehar inside a module

- `ask.php` takes an optional `module`: a business type, or `jobs`, `notices`, `blood`, `mandi`, `calendar`. Unknown values are ignored.
  Without it the answer is exactly what it is today, so the website and app 1.3.0 do not change.
- The module only helps when the question does not name a subject itself: "sasta?" or "Saddar mein?" in Restaurants means restaurants.
  "blood chahiye" in Restaurants is still answered with blood.
- A chip above the question box shows the module; its cross removes it.
- When there are more matches than shown, the answer carries `see_all` (module, search, submenu, filters, total) and the app shows
  "See all 14", which opens that list. The total and the list must agree.
- Lehar's order is never sold; `module` does not change that.

## 5. Order of work

1. API: submenu counts, names for food type, notices by type, `module` and `see_all`.
2. App: the frame and colours, City tiles, Jobs, Notices, Blood, Mandi, Calendar.
3. App: Explore tiles, the business screen, loading while scrolling.
4. App: Lehar chip and "See all".

One release at the end, as app 1.4.0. App 1.3.0 must keep working with the new API. No database change is planned.

## 6. Checks

- API tests: name against entered type, submenu counts equal the lists, `module` never beats a named subject, `see_all` total equals the
  list, unknown module ignored. The 114 saved Lehar questions give the same answers without `module`.
- App tests: every old City link opens its module, scrolling adds pages without repeats, a failed page keeps the list, Back order, Urdu.
- A made-up set of 3,000 restaurants and 500 notices on this computer: a page of the list answers within half a second.
- Seen in English and Urdu, light and dark, at large text size, and tapped through on a phone before release.

## Not now

A bottom-bar button for each module, a separate design for each type, new website pages, map view, an area filter for businesses.
