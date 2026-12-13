# Changelog

Versions apply to both the JC Rentals plugin and the JC Properties theme.

## 1.1.0 (2026-12-13)

### Fixed
- **Date pickers stay open.** Picking a check-in date no longer closes the calendar, so check-out can be picked straight after. This applies to the search bar, the booking box and the quick-book pop-up. A **Done** button closes the calendar.
- Area names with "&" (e.g. *J&W Area*) showed as `J&amp;W Area` in the booking pop-up.
- Date search hid monthly homes for short months (e.g. a February stay is 28 nights, under a 30-night minimum). Search and booking now use the same rule.
- Error messages for monthly and yearly homes give the minimum stay in months or years, not nights.

### Long-term rentals
- **Per month** homes: visitors pick a move-in day, then how many months (1–24). The end date and total are worked out for them.
- **Per year** homes (new price option, *per year (long-term lease)*): no daily calendar. Visitors pick a move-in month from a month grid, then a lease of 1–5 years. Months without room for the minimum lease show as *Taken*.
- Nightly and weekly homes keep the check-in / check-out calendar.

### Viewings
- **Viewing hours** (Properties → Schedule → Viewing hours): set the days and times you do viewings, the length of each viewing, the notice you need and how far ahead people can book. You can also block days off or a few hours.
- Visitors pick a day from a calendar and one of the open times. A time that someone has requested disappears for everyone. Days when guests are staying are skipped for that home. The server re-checks the time, so two people can't take the same slot.
- Confirmation emails and the Requests list show the chosen time.

### Schedule (new admin page)
- **Properties → Schedule → Calendar**: a month view of rent due dates, move-ins, move-outs, viewing requests and confirmed viewings, plus the next 14 days. The dashboard widget shows the same list.
- **Rent due dates**: set *Rent due on day* and *Rent amount* on a tenant's booking in the Booking Calendar. Approving a monthly or yearly request fills them in automatically.
- **Reminders**: an optional daily email with today's and tomorrow's events and rent coming due, sent to a chosen address after a chosen time. A test button checks delivery.
- **Phone calendar**: a private link to add the schedule to Google Calendar or an iPhone.

### Navigation
- Separate **Rentals** (`/rentals/`) and **For Sale** (`/for-sale/`) pages, with tabs between them. `/properties/` still lists everything.
- The top menu shows **Rentals** and **For Sale** instead of **Properties**. Existing sites are switched over automatically when the plugin updates.
- The home page lists rentals and adds a **For sale** row when a sale listing is visible.
- A property page's back link goes to Rentals or For Sale to match the listing.
- The Elementor *Property Search + Map* widget has a *Show* option (rentals, sales or both). The `[jcr_explore]` shortcode takes `purpose="rent"` or `purpose="sale"`.

### Upgrade notes
- The bookings table gets three new columns (rent day, rent amount, viewing time). This happens automatically.
- The site's address rules are refreshed automatically so `/rentals/` and `/for-sale/` work. If they show "not found", go to **Settings → Permalinks** and click **Save**.

## 1.0.0 (2026-11-30)

- First version: properties with photos, map and availability; search by dates; booking and viewing requests by email; booking calendar; Airbnb calendar sync; import from the old site; Elementor widgets; JC Properties theme.
- Keep the whole booking box reachable on long property pages; **Duplicate** for properties.
