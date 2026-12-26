# Section 5: Mandi rates

Date: 2026-12-26. Choices: B (admin and trusted helpers enter rates), C (shop prices and wholesale prices). Design approved in
conversation, helpers' prices going live at once; look from `2026-12-26-mandi-mockup.html`.

## Goal

Anyone sees what food should cost in a shop and what it sells for at the Sabzi Mandi, and always how old a price is. Rates no longer depend on one person.

**Release rule:** local commits only. No push to `main` and no APK release until the user says "go live".

## 1. Two lists

- **Shop prices** come from the official price list for shops. **Sabzi Mandi** prices are wholesale auction prices.
- An item is on one list or both, with its own unit on each (Tomato: kg in shops, 10 kg crate at the mandi).
- Rates entered before this change become shop prices.

## 2. Items

- Name in English and Urdu, group (vegetables, fruit, grocery, meat/milk/eggs), unit in English and Urdu for each list, order, shown or hidden.
- Only the admin adds, edits or hides items. A hidden item keeps its old prices and can be shown again.
- Changing a unit makes old prices wrong to compare: the form says so and asks for a tick, then deletes that item's older prices on that list.
- About 10 more everyday items are added at the start. Their wholesale units are a first guess; the admin or a helper corrects them.

## 3. Entering prices

- **Who:** the admin and helpers. A helper is an existing account the admin adds by email. They get "Enter rates" in My account and no other admin page. Removing a helper works at once; their earlier prices stay.
- **Day:** helpers enter for today only (Pakistan time). The admin can choose any past day.
- **Form:** one list at a time. Boxes start empty, or with what was already saved for that day. The last earlier price stands beside each, with "Same as last".
- **Saving:** only filled items are saved. Clearing an item that was saved for that day removes it. One price alone is allowed. Prices are above 0 and at most 999,999; the lowest is not above the highest.
- **Large change:** when the middle price is more than 50% above or below the last one (not older than 30 days), nothing is saved until the person ticks "Yes, it is right" for that item. All typed prices stay in the form.
- Each price remembers who saved it last. Only the admin sees that.

## 4. Photo of the official list

- One optional picture per day, shop prices only, checked and cleaned like other pictures (location data removed).
- Visitors open it from the shop list. The newest is shown, with its date; not after 7 days. Pictures are deleted after 30 days.

## 5. What visitors see

- Each list shows the latest price of every shown item, if it is 7 days old or less. An item older than the list's newest day shows its age ("Yesterday", "2 days ago").
- **Change:** middle price now against the item's price before it, in rupees, with an arrow and the word up, down or same. The first price says "First price".
- **Age of the list:** "Updated today" or "Last updated {date}". When the newest price is 2 days old or more: "These rates are {n} days old. Prices may have changed."
- **After 7 days:** the list says only "No new rates since {date}." The home page of the website and app shows no prices then. "Today" is written only when the date is today.
- Search and group filter work at once on the page; without JavaScript the whole list is shown.
- **Item page:** both prices, and for each list a chart of the last 30 days with a table of the same numbers for people who cannot see the chart. A chart needs at least 2 prices.
- **Share:** WhatsApp text with the date, the list's name, up to 15 prices and the link.

## 6. Admin page

How fresh each list is; helpers (add, remove, last entry); the latest entries (day, list, how many prices, by whom, photo) with "Correct"; items.

## 7. Lehar

- Gives the shop price, or the wholesale price when asked ("mandi", "wholesale", "thok", "crate", "منڈی", "تھوک"). "Mandi rate" alone gives the shop list and a link to the other.
- Always with the date of each price. Older than 7 days: says there are no new rates since that date and gives no price.
- An item that is only on one list is answered from that list, named.
- New items are found by their English and Urdu names. The written AI answers get the same prices, list name and date.

## 8. The app and older apps

- The app gets both lists, item page, search, share and, for helpers and the admin, the entry form with photo. Managing items and helpers stays on the website.
- Without internet the app shows the saved lists with their true age.
- App 1.2.x: its screen writes one date for everything and "Today's" on its home page. It therefore gets only the shop prices of the newest day, and only when that is today or yesterday; otherwise nothing.

## 9. Account deletion and privacy

A deleted helper's prices stay, without the name. The privacy page says that we store who entered a price.

## 10. Not in this section

Phone alerts (decided at go-live), prices from the public, other cities, wholesale-to-retail conversion, buying or selling through the site.

## 11. Before go-live

Real helpers must be found and shown the form. Someone who knows the Ratta Kulachi Sabzi Mandi should check the wholesale units. Someone who reads Urdu well should check the Urdu text.

## 12. Checks

Tests for every rule above: day limits (1, 2, 7 and 8 days), helper rights (own page only, today only, stops at once when removed), large-change question at exactly 50% and above, clearing, unit change, photo rights,
old app output, Lehar for each list and for old rates, account deletion, the database change run twice. Every changed page viewed in English and Urdu, light and dark, 390 px and 1360 px, with and without JavaScript.
