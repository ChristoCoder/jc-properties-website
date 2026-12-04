# JC Properties website (WordPress)

The new jcpropertiesbelize.com is a WordPress theme plus a plugin:

| Folder | What it is |
|---|---|
| `wp-content/themes/jc-properties/` | **JC Properties theme**: header, footer, home page layout, brand styling. Works with Elementor. |
| `wp-content/plugins/jc-rentals/` | **JC Rentals plugin**: properties, photos, map pins, availability calendar, booking requests, emails, Elementor widgets, import from the old site. |
| `dist/` | Ready-to-upload zip files of the two folders above. |
| `_dev/` | Local test copy of WordPress (PHP, SQLite, photos scraped from the old site). Not uploaded anywhere. |

The plugin holds all the data and booking logic, so the theme can be changed later without losing properties or bookings.

---

## 1. Installing on the live site

1. In WordPress go to **Plugins → Add New → Upload Plugin** and upload `dist/jc-rentals.zip`. Activate it.
2. Go to **Appearance → Themes → Add New → Upload Theme**, upload `dist/jc-properties.zip` and activate it.
3. (Optional) Install and activate **Elementor** from Plugins → Add New if it is not there already.
4. Go to **Properties → Settings**:
   - Check the phone, WhatsApp number and the email that should receive booking requests, then **Save**.
   - Click **Import old listings**. It copies the listings from the old site, with their photos, into WordPress. The photos are downloaded from the old Webflow site, so do this **before** cancelling Webflow. (If Webflow is already gone, first upload the contents of `_dev/legacy/images/` to `wp-content/uploads/jc-legacy/` by FTP and the importer will use those instead.)
   - Click **Create starter pages**. This makes Home, About Us and Contact Us pages, sets Home as the front page and builds the menu.
5. Go to **Settings → Permalinks** and click **Save** once. This refreshes the page addresses.
6. Open the site and check it.

> The import brings 12 listings. **Casa Franco was split into 3 bookable units** (Main House, Medium Casita, Small Casita) so each one has its own calendar. Rented homes come in marked **Currently rented** (blocked "until further notice"), and the two **for-sale** listings come in **hidden**. Map pins marked *approximate* need dragging to the exact spot (see 2.4).

### Please double-check after importing
These came from the old site but needed a judgement call:

- **Casa Franco units**: photos were split by their file names. "A" photos went to the *Small Casita*, "B" to the *Main House* and "C" to the *Medium Casita*. Bedroom counts were set to 3 / 1 / 1 (the old listing said 5 in total). Prices are US$250 / 150 / 100 per night, as on the old site.
- **Map pins**: Casa Franco and the Hibiscus Street house use the exact Google pins from the old listings. The others are placed roughly in their neighbourhood and show a yellow "approximate" note in the editor until moved.
- **Rented homes** (Mariposa, Hibiscus, Agricultura, both Golden Paradise apartments, Blue Hole Apt #4) are blocked "until further notice". Set real dates in the Booking Calendar when you know them.
- The **"Store"** page from the old site was not carried over.

---

## 2. Everyday tasks

### 2.1 Add a new property
**Properties → Add Property**

1. **Title**: e.g. "Cozy 2-bedroom house in Las Flores".
2. **Main text box**: describe the home. You can add headings, lists, photos or videos here, or click **Edit with Elementor** to design this part freely.
3. **Listing details**: rent or sale, price, currency, and whether it is charged *per night*, *per week* or *per month*. Then bedrooms, bathrooms, size, max guests and minimum stay.
4. **Photos**: click **Add photos**, select or upload them, and drag to reorder. The first photo is the cover.
5. **Location on the map**: type a street and click **Find**, or click the map. Drag the pin to the exact spot.
6. **Extra details**: add any facts as label/value rows (Deposit, Utilities, Pets…). They show in a "Key details" table.
7. On the right: tick **Type** (House, Apartment…), **Area** (Las Flores, J&W Area…) and **Amenities**. You can add new ones on the spot.
8. Click **Publish**.

**Similar listing?** Use **Duplicate** instead of starting from scratch: hover a property in **Properties → All Properties** and click **Duplicate**, or click **Duplicate this property** on its edit screen. You get a draft called "… (copy)" with the same description, details, price, photos, map pin, type, area, amenities and any Elementor design. Change what's different, then click **Publish**. Bookings, Airbnb calendar links and the Featured setting are not copied, so the copy's calendar starts empty.

### 2.2 Hide or show a property
- Fast way: **Properties → All Properties**, then flip the **On website** switch. It saves instantly.
- Or open the property and untick **Show on website** in the "On the website" box.

A hidden property disappears from the home page, the map and search, and its page shows "not found" to visitors. You can still see it when logged in.

### 2.3 Mark a price as reduced
- Fast way: flip the **Price reduced** switch in the property list.
- To show the old price crossed out, open the property, tick **Price reduced**, enter the **Original price**, and put the new price in **Price**.

The card, map pin and property page then show a "Price reduced" badge.

**Featured** (same list) puts a property first with an orange outline.

### 2.4 Fix a map pin
Open the property, then in **Location on the map** drag the pin and click **Update**. Imported pins that were only placed roughly show a yellow note until you move them.

### 2.5 The booking calendar
**Properties → Booking Calendar** shows every property as a row and every day as a column.

- **Block dates** (owner use, maintenance, a booking taken by phone): drag across the days in that property's row, choose **Blocked** or **Confirmed booking**, add a name if you like, and **Save**.
- **Long-term tenant**: tick **Until further notice**. The home shows as "Currently rented" until you change it.
- **Change or remove**: click the coloured bar, edit the dates, or click **Delete**.
- Colours: green = confirmed booking, grey = blocked, striped yellow = request waiting for you, purple = synced from Airbnb.

Each property's edit screen has the same calendar for just that home.

Dates you block disappear from the website calendars straight away.

### 2.6 Booking requests
When a visitor sends a request:
1. You get an email with their dates, number of guests, phone and message. Reply to the email to reach them directly.
2. The request appears in **Properties → Requests**, and the red number in the menu shows how many are waiting.
3. Click **Approve & block dates** to confirm (the dates are blocked and the guest gets a confirmation email), or **Decline** (the guest gets a polite email).

Inquiries without dates (homes for sale or currently rented) show up in the same list. Click **Mark as handled** when you have answered.

**Viewing requests**: homes that nobody is staying in right now (status "Available now", or for sale) show a **Request viewing** button on their card and on their page. Visitors pick a day and a time of day; days when guests are booked can't be chosen. The request arrives by email and in **Requests**. Click **Confirm viewing** to email the visitor a confirmation, or **Mark as handled** if you've arranged it by phone. As soon as a home is booked or rented, the button disappears from its card and page.

No payment is taken on the website. You arrange payment directly with the guest after approving.

### 2.7 Edit the home page text and photo
**Appearance → Customize → Home page**: heading, sub-heading, header photo, "Why rent with us", the owners section and the testimonial.
**Appearance → Customize → Footer & social links**: tagline and social media links.
**Appearance → Menus**: the menu at the top.

To redesign the home page entirely, open **Pages → Home → Edit with Elementor**. Once a page is built with Elementor, the theme shows exactly what you design there. The **JC Properties** section of the Elementor panel has these blocks: Property Search + Map, Property Search Bar, Property Cards, Property Map, Booking Box, Availability Calendar, Property Photos, Key Facts, Amenities and Contact Form.

### 2.8 Airbnb / Booking.com calendar sync (optional)
In a property's **Calendar sync** box:
- **Export**: copy the link into Airbnb's "Import calendar" so Airbnb blocks dates booked here.
- **Import**: paste Airbnb's calendar export link (ends in `.ics`). Its bookings are blocked here every hour, or right away with **Sync now**.

---

## 3. Shortcodes (for any page or post)

| Shortcode | Shows |
|---|---|
| `[jcr_explore]` | Search bar, property list and map together, filtered without reloading the page |
| `[jcr_search]` | Search bar only |
| `[jcr_properties limit="6" featured="yes" columns="3"]` | Property cards. Also `type="house"`, `area="las-flores"`, `purpose="rent"` |
| `[jcr_map height="500"]` | Map of all properties, with Book buttons in the pop-ups |
| `[jcr_booking id="123"]` | Booking box for one property |
| `[jcr_calendar id="123"]` | Availability calendar for one property |
| `[jcr_contact_form]` | Contact form that emails you |

---

## 4. Good to know

- **Emails**: WordPress sends the request emails. If they don't arrive, install a mail plugin such as *WP Mail SMTP* and connect it to the business email account. Many hosts need this.
- **Maps** use OpenStreetMap, which is free and needs no API key.
- **Spam**: forms have a hidden honeypot and a rate limit, so a CAPTCHA is not needed to start with.
- **Customising templates**: copy `wp-content/plugins/jc-rentals/templates/single-property.php` into `wp-content/themes/jc-properties/jc-rentals/` and edit the copy.

---

## 5. Local test site (developer only)

```powershell
cd "_dev"; .\php\php.exe -S 127.0.0.1:8088 -t wordpress router.php
```
Then open http://127.0.0.1:8088. The admin login is in `_dev/LOCAL-LOGIN.txt`.

- `_dev/setup.php` re-runs activation, starter pages and the import.
- `_dev/build-zips.ps1` rebuilds `dist/` after code changes.
- `_dev/scripts/` has the one-off scripts used for the migration: `scrape.ps1` copied the old Webflow listings and photos into `_dev/legacy/`, and `build-import.php` turns that into the plugin's `migration/legacy-listings.json`. It also holds small image helpers for the logo, hero and theme screenshot.
- Not in git: the local PHP and WordPress copies, the test database, uploads and `_dev/LOCAL-LOGIN.txt`. To rebuild the local site on another PC:
  1. Put portable PHP 8.3 (windows.php.net) in `_dev/php/` and enable these extensions in its `php.ini`: curl, fileinfo, gd, mbstring, openssl, pdo_sqlite, sqlite3, exif, zip, intl.
  2. Unzip WordPress into `_dev/wordpress/`, keeping the versioned `wp-config.php` and `mu-plugins`.
  3. Add the SQLite Database Integration plugin and copy its `db.copy` to `wp-content/db.php`.
  4. Link `wp-content/plugins/jc-rentals` and `wp-content/themes/jc-properties` into the WordPress copy.
  5. Run `install.php`, then `setup.php`.
- Emails are not sent locally. They are saved as HTML files in `_dev/wordpress/wp-content/mail-log/`.
- **Show the test site online (temporary):** run the command below. It starts the local server plus a Cloudflare quick tunnel and prints a public `https://….trycloudflare.com` link. The link only works while that window and this PC stay on, it changes every time you start it, and Ctrl+C stops sharing. Search engines are told not to index it, and private files (database, saved emails) are blocked.
  ```powershell
  powershell -ExecutionPolicy Bypass -File _dev\share-online.ps1
  ```
- The local site has one test booking (Casa Franco Main House, Dec 4–8) and one test block (Medium Casita, Dec 10–13). They exist only in this local copy.
