# Design system (approved by the client)

The approved phone screens are in `docs/design/screens/` (HTML mockups, 390px wide); the approved desktop screens
(1440px) in `docs/design/screens/desktop/` (see "Desktop and tablet" below). Phone screens:
- `Main.dc.html`: admin home
- `Building.dc.html`: admin building page
- `Apartment.dc.html`: admin apartment page
- `OwnerHome.dc.html`: owner home, Arabic RTL

They are the source of truth. Match them closely: spacing, sizes, radii, shadows, weights, colors.
Ignore the mockup-only parts: `<x-dc>`, `<sc-for>`, `<sc-if>`, `{{ }}` holes, `support.js`, the `<script type="text/x-dc">` block. Sample names and amounts are placeholders.
Image urls in the mockups: `/_blob/87ecabfcadc27609070011694c29d519` = `public/brand/dari/dari-mark.svg`, `/_blob/828103cbd0415a93d0ae869c178bf88f` = `public/brand/dari/dari-mark-white.svg`. The mockups predate the Dari brand: they show the old gold and logo; colors and logos follow this file.

## Brand
- App: Dari (داري), property management by Lebanese United Company (الشركة اللبنانية المتحدة). Logo files in `public/brand/dari/` (SVG, with PNG copies for places that can't use SVG).
- App name: read it from config (APP_NAME=Dari) and its lang key (`"Dari": "داري"` in `lang/ar.json`), never hardcode. Page titles, manifest name, WhatsApp messages (signed with the name on the last line) and push titles (`Dari · New expense`) all use it.
- Logos swap with the theme (light ↔ dark) and keep the same size in both:

  | Where | Light | Dark | Size |
  |---|---|---|---|
  | Header, before the app name (a link to the user's home) | `dari-mark.svg` | `dari-mark-white.svg` | 44x31 (the SVG is cropped to the mark, 420x297) |
  | Login and error screens, above the card: full logo (English + Arabic name, "by Lebanese United Company"). A plain image: not a link, no tile behind it | `dari-logo-full.svg` | `dari-logo-full-on-dark.svg` | 280x97 |

- App icons are rendered from `dari-icon-light-1024.png` (mark on white): favicon.ico 16/32/48 and icons/favicon-32.png cropped close to the mark; apple-touch-icon.png 180 and manifest icons 192/512 the whole icon; maskable 512 the whole icon at 84% on white, so the mark stays in the safe circle. Push notifications: icon `icons/icon-192.png`, badge `dari-mark-white.png`.
- Dark cards: `dari-mark-white.svg` as a watermark in both themes, absolutely positioned, partly cut off by the card edge, behind content (card `isolation:isolate`, image `z-index:-1`). Admin summary card: top end corner, 128px, opacity 0.45. Owner card: bottom end corner (bottom left in Arabic, as in `OwnerHome.dc.html`), 120px, opacity 0.28. No circles or other decoration.

## Colors (light)
| Token | Hex | Use |
|---|---|---|
| ink | #111111 | text, dark cards, black buttons |
| ink-2 | #2B2B2B | hover on black |
| gold | #C39A35 | logo gold: key CTAs bg, icons on black, figures on dark cards, active tab pill, badges |
| gold-tint | #F7EFDB | light gold backgrounds |
| gold-text | #6B5416 | gold text and icons on light backgrounds (6.3:1 on gold-tint, 7.2:1 on white) |
| bg | #F5F5F2 | page background |
| surface | #FFFFFF | cards |
| line | #EEEDE9 | dividers inside cards |
| border | #E7E6E1 | avatar bg, subtle borders |
| segment | #EBEAE6 | segmented control track |
| muted | #5C5C5C | secondary text |
| text-2 | #3A3A3A | body text, header icons |
| on-dark-muted | #B8B8B8 | secondary text on ink |
| owes | #B42318 on #FEF3F2 | balance due: red text + clock icon |
| ok | #067647 on #ECFDF3 | settled / credit: green text + check icon |

Rules:
- Buttons are ONLY gold (`bg gold, text ink, icon ink`) or black (`bg ink, text white, icon gold`). Gold is for the main money actions: Add expense, Record cash payment. Everything else black. Text links (Edit, back) are ink text, no background.
- Red/green is only for balance status tags and amounts, always with an icon, never color alone.
- Never gold text on white or on light backgrounds (2.6:1, fails contrast): use gold-text. Gold is fine as a background under ink text (7.2:1) and as text or icons on ink (7.2:1), black (8:1) and the dark-mode black button (5.5:1).

## Dark mode
| Token | Hex |
|---|---|
| bg | #0F0F0F |
| surface | #1A1A1A |
| line | #2A2A2A |
| text | #F2F2F2 |
| muted | #A3A3A3 |
| dark cards (summary/owner) | #000000 with a 1px #2A2A2A border |
| black buttons | bg #2A2A2A, text #F2F2F2, icon gold |
| gold | unchanged (#C39A35) |
| gold-tint | #2A2312 |
| gold-text | #C39A35 (gold itself: 5.9:1 on the dark gold-tint, 6.6:1 on surface) |
| focus ring | gold |
| owes | #F97066 on #3A1512 |
| ok | #47CD89 on #0B2E1F |
Keep AA contrast.

## Glass (floating UI only)
A subtle translucent material for UI that floats over the page. Cards, lists, forms, balances and the dark cards stay solid.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--glass` | rgb(255 255 255 / .70) | rgb(15 15 15 / .65) | header, phone top bar, building hero buttons: primary text and icons only |
| `--glass-thick` | rgb(255 255 255 / .85) | rgb(15 15 15 / .85) | tab bar, toasts, menus, modals: anything with muted text |
| filter | `blur(20px) saturate(180%)` | same | every glass surface |
| `--glass-edge` | rgb(17 17 17 / .08) | rgb(255 255 255 / .09) | hairline border (header/top bar: bottom only) |
| `--glass-highlight` | rgb(255 255 255 / .6) | rgb(255 255 255 / .06) | 1px inset top highlight on floating shapes |
| `--glass-shadow` | `0 1px 2px rgb(17 17 17/.06), 0 12px 32px -12px rgb(17 17 17/.28)` | `0 1px 2px rgb(0 0 0/.4), 0 12px 32px -12px rgb(0 0 0/.75)` | floating shapes |

CSS utilities: `glass`, `glass-thick`, `glass-edge` (edge + highlight + shadow) in `resources/css/app.css`.

- Header: sticky, `glass`, bottom hairline; content scrolls under it. On detail screens the phone top bar is the same.
- Tab bar (admin: every section except Settings; owners: Home, Notifications with the gold unread badge, Settings; top-level owner pages only, phones only): fixed floating pill, `glass-thick glass-edge`, 12px from the sides and `max(12px, safe-area-inset-bottom)` from the bottom, radius 24; active tab keeps the gold pill. Pages with it get `--tab-bar-space` of bottom padding (toasts sit above it).
- Building hero: back (44px circle) and Edit (44px pill, 14px / 700) are `glass glass-edge` buttons over the photo, 12px in from its corners, pinned while the page scrolls.
- Contrast: `--glass` carries only ink text (≥ 5:1 over pure black or white content); muted text needs `--glass-thick` (≥ 4.5:1 worst case).
- Fallbacks: without `backdrop-filter`, or with `prefers-reduced-transparency: reduce`, `--glass` becomes `bg` and `--glass-thick` becomes `surface` (solid).

## Type
- Latin: Plus Jakarta Sans (400/500/600/700/800). Arabic: IBM Plex Sans Arabic (400/500/600/700). Self-host both.
- Page greeting name: 30px / 800, letter-spacing -0.8px. Card titles 15px / 700. Big balance 36–38px / 800, cents smaller (22px). Labels 12–13px / 500 muted.
- Amounts always Latin digits, `dir="ltr"` inside Arabic.
- Arabic headings weight 700 (no 800), line-height 1.3+.

## Shape
- Radius: cards 18–22px, buttons 14px (12px small), chips 999px, apartment unit tile 13px.
- Card shadow: `0 1px 2px rgba(17,17,17,.06), 0 8px 24px -12px rgba(17,17,17,.18)`.
- Page padding 20px. Section gap 18–22px. Tap targets ≥ 44px. Inputs 16px font.

## Components (see mockups)
- Header: logo + name on start side; theme toggle (Light / Dark / Auto), language switch (ع / EN), avatar on end side.
- Bottom tab bar (admin): every section of `MainNav` except Settings; active tab = icon inside a gold pill + bold label.
- Admin notifications: a bell with a gold unread count, in the phone header (before the theme toggle) and on desktop at the top end of every page (48px bordered square beside the search; 44px in the page header of Clients, Rentals and Maintenance). The list is the clients' notifications screen; Settings > Notifications has one switch per type (icon tile, name, one line).
- Admin home: greeting, black summary card (total outstanding across buildings, collected this month, apartments owing x of y), "Your buildings" header + black Add button, 2-column building cards (square photo, name, address · apartment count, status chip).
- Building page: back + Edit, photo hero with dark gradient and name on it, 3 stat tiles (Apartments, Total area, Due in red tile), two buttons (Add expense gold, Apartment black), segmented tabs (Apartments / Expenses / Payments / Announcements; active = black pill with gold text), list card with unit tile, owner, floor · area, amount + status.
- Apartment page: back to building + Edit, unit tile + owner + floor · area · phone, balance card (big amount + status chip, gold Record cash payment, black WhatsApp reminder shown only when owing), History list (charge = receipt icon on gold-tint, payment = down arrow on green tint, amounts +$ / −$).
- Owner home: greeting, black apartment card(s) with watermark logo, amount due + chip, Announcements list cards with "New" chip (gold-tint).

## Screens beyond the mockups
The other screens reuse the parts above, so the app reads as one product:
- Icons: only the mockups' line icons (24px grid, stroke 2, round caps), also in menus and empty states.
- Detail screens and forms: on phones a top bar replaces the header: back (with the parent's name, or icon only), an optional centred muted title, the action ("Edit") on the end side. Title beside a 60px tile (radius 18): 22px / 800; standalone title: 26px / 800.
- Forms: one white card (radius 22, hairline shadow, padding 20). Save: gold on the money forms (expense, payment), black elsewhere, next to a Cancel text link. Inputs 48px, radius 12. Free-text fields follow the page direction with `unicode-bidi: plaintext`; phone, amount and date fields are `dir="ltr"`. The photo picker is a small black button.
- Validation errors: right under the input, 13.5px / 600 in the owes red with a warning icon; the input border turns red.
- Delete: a "Delete …" text link with a trash icon under the form, then a modal (radius 22, padding 20): Cancel text link and a black Delete button with a gold trash icon; its close button looks like the header's icon buttons.
- Notices ("This apartment cannot be deleted."): gold-tint card, radius 20, alert icon.
- "Payment saved": a list card with the payment icon of History (down arrow on green tint) and the black "Send receipt on WhatsApp" button.
- Toasts: a thick-glass pill (see Glass), ink text, check ink in light / gold in dark, radius 16. On phones it spans the page (20px margins) and sits above the tab bar.
- Empty states: a list card (radius 20, hairline shadow) with the line icon in a 44px tile (radius 13, segment colour) and one muted line.
- Dark mode: a segmented track inside a card is #262626 (the page's #1F1F1F would vanish on #1A1A1A).
- "New" chip (`<x-new-chip>`): gold-tint pill, 11.5px / 700, gold-text, on announcements dated in the last 7 days (Beirut time), end of the title row, on owner home and the admin Notices list.
- "Full balance" (payment form, new payments only, only when the apartment owes): a small black button under the amount, `Full balance · $170.97`, fills the amount.
- Notifications (owners only; setup and delivery in `docs/notifications.md`):
  - Unread count: a badge on the Notifications item of the tab bar (phones) and of the sidebar (desktop): gold bg, ink text, 11px / 700, 18px tall, "9+" above 9. No badge when all are read.
  - Notifications page: top bar with back and "Mark all as read" (link button, check icon) on the end side; standalone title. Newest first, one list card (radius 18) per notification: 44px icon tile (megaphone / receipt / clock), a muted meta line `Type · 7 December · 08:30`, the text 15px, the building muted below. Unread: card shadow, 1px gold ring, gold-tint tile, bold ink text, gold dot on the end side. Read: surface at 60%, segment tile, regular text-2. Tapping one marks it read and opens its announcement, expense share or apartment.
  - "Turn on notifications" card (owner home, under the apartment cards): list card (radius 20) with a bell in a gold-tint tile, title 15px / 700, black full-width button with a gold bell. On iPhone Safari (not installed) the button is replaced by "Add to Home Screen" instructions with the share icon. Hidden once subscribed or if notifications were blocked.
  - Arabic notification texts put an invisible LRM before each amount so `$95.00` keeps its order inside Arabic.
- Announcement photos:
  - Form: a "Photos" section and an optional "Before and after" section, split by hairlines inside the form card. Thumbnails 3 per row (square, radius 12) with a 44px thick-glass remove button, then the small black "Add photos" button. "x of 6" muted beside the heading.
  - Gallery (owner announcement, under the title): 4:3 slides (radius 22), swipe with scroll snapping, "1 / 3" dark pill at the bottom end. Tap opens it full screen on black, with a close button and the counter.
  - Before and after (under the text): on phones one 4:3 frame with a white divider and a 44px round handle, "Before" on the start side, dark label pills; from 640px the two side by side. Photos are paired in order; one without a partner shows alone.
- Personal announcements: a section on the admin's owner page (title, muted "Only this owner sees them.", black Add button, the same list as the building's Notices). Owners see "Just for you" where the building name would be.
- Owner expense detail: a "How your share was calculated" row under the building total: `140 m² of 1,240 m² (11.3%)`, from the area snapshot stored on the charge and the building total stored on the expense.
- PDFs (receipt voucher سند قبض, account statement): A4, English and Arabic side by side on one page, rendered by mPDF (`App\Pdf\PdfRenderer`, OpenType shaping) in the app's fonts (TTF copies in `resources/fonts`). Letterhead: the full logo, the title in Arabic over English (19pt), a gold rule; footer: company, department (إدارة أملاك الغير / Third-party property management), address and phone (`config/building.php` documents), page x / y. Amounts in Latin digits. The receipt never names who collected the money.
- Receipt actions: "Payment saved" has the black "Send receipt PDF on WhatsApp" above "Send receipt on WhatsApp", then a "Download receipt PDF" link; the payment's edit page opens with a receipt card (number, "Collected by …" and time, Download PDF, Send receipt PDF on WhatsApp). History rows of payments show "Receipt 2026/3" (admin: "· Collected by …"); a client's payment row downloads its receipt.
- Account statement card (admin property and client pages, client property page and home): list card, From / To dates side by side, black "Download PDF", black "Send statement on WhatsApp" (admin, to the client) or "Share on WhatsApp" (client).
- Receipts log (`/admin/receipts`): every receipt, newest first, with a search; phones a list card per receipt, desktop a table. Opened from "All receipts" on the home's Latest payments and from the "Collected in …" figure.
- Expense split: a two-option segmented control (By area / Manual) on "Add expense", styled like the building page's tabs. Manual lists the apartments with a checkbox each and an amount field on the picked ones, then the running total. Expense detail (admin and owner) has a "Split" row; a manual share shows no area calculation.
- Maintenance (a section for every role, wrench icon; with it the admin's tab bar has five sections, a long label taking the width it needs):
  - Status chip (`x-maintenance-chip`): Submitted and In progress gold-tint, Received, Assigned and Closed grey, Completed green, each with an icon. "Urgent" is red with a warning icon; other priorities are plain text.
  - Progress (`x-maintenance-steps`): the chip, "Step 3 of 6", and six 6px bars filled in gold up to the status.
  - Requests: list cards with a 44px gold-tint category tile (bolt / drop / wrench / note), place, two lines of the description, date. Category and priority in forms are segmented controls (`x-segmented`).
  - Admin request page: a 380px column (what was asked, its photos) beside the follow-up card (progress, black "Mark as: next status", status, cost, assignee, notes), the cost card with a gold "Charge the cost" (or the expense it was charged as), then Before and after. The list is a table on desktop, filters Open / New / Completed / Closed.
  - Before and after: as on announcements, then for the admin and the concierge a card to add photos to each side.
- Services (admin section, briefcase icon): with it the phone tab bar would have six sections, so Settings leaves the admin's tab bar (`MainNav::tabs()`) and stays in the avatar menu.
- Dashboard (admin, bar-chart icon; in the sidebar above Settings): not in the phone tab bar, opened from the home's summary card and the avatar menu; a top bar with back to the home. Region and Client pickers (kept in the address) filter everything but petty cash, which says so. Four tiles (Total owed on the black card, Collected this month, Rent due this month with a gold meter of what is paid, Open maintenance), 2 per row, 4 from 1280. Then one card per area (`x-dashboard-card`: gold-tint icon tile, title, link to the area), its figures 2 per row (`x-figure`; money due in red with a clock) over short lists; one column on phones, two balanced columns from 1024.
  - Services list: four tracking tiles (Municipality fees, Cleaning invoices, Petty cash, Renewals and pest control) with a gold-text count, then search, filters Active / Due / Completed / Cancelled, and cards (phones) or a table (desktop).
  - Chips: `x-service-chip` (Planned grey, In progress gold-tint, Completed green, Cancelled grey), `x-petty-cash-chip` (Awaiting approval gold-tint, Approved green, Rejected red), each with an icon. Dates (`x-due-date`): red with a warning icon when overdue, bold ink within 7 days, muted later.
  - Service page: the next item in a raised card with a gold "Record as paid" (follow-ups) or "Mark as done", beside past items (date, notes, documents, charged).
  - Tracking pages share one set of tabs (`x-tracking-tabs`), two by two on phones. Petty cash: balance per admin, then what awaits approval. A spending shows its receipt under Approve (gold) / Reject (ink).
  - Documents (`livewire:attachments`, `x-document-field`): a row per file with a 40px tile, name, size and date, and a black "Add PDF or photos".
- Picker (`x-picker`, the only dropdown; never a native `<select>`): a field like the others with a chevron. From 640px it opens a glass panel under the field (above it when there is no room), on phones a bottom sheet with the label as its title; both share `.sheet` with the phone country list. Options are 44px rows, the chosen one gold-tinted with a check, optional group headings and a second line. Above 8 options: a search box (either language, ignoring accents). Admins get "Add option" fixed at the bottom where the list is theirs: a small form in the same panel.
- Settings > Options (admins): "Lists you manage" and "Names you can change", rows with a 40px gold-tint icon tile and a count. A list: grip to drag, arrows, eye (hide/show), bin (only when unused), Edit in a modal; hidden options at 60% with "Hidden"; a missing language in gold text. Regions sit under their governorate; a service type links to its kinds.

## Desktop and tablet (lg: 1024px and up)
Approved mockups: `docs/design/screens/desktop/` (`DesktopHome`, `DesktopBuilding`, `DesktopClients`, `DesktopApartment`; ignore `x-dc`, `sc-for`, `{{ }}`). Their extra sections (Rentals, Maintenance, Statistics), building contacts and "Add client" are not built yet.

- **Phones stay as they are.** Below 1024px (phones, and tablets up to 1023px) the phone layout is used unchanged: header, bottom tab bar, top bars, list cards. Every desktop change is an `lg:` class, or a desktop block marked `max-lg:hidden` next to the phone block marked `lg:hidden`. Never change an unprefixed or `max-lg:` class for desktop.
- **Sidebar** (`x-sidebar`, replaces the header and tab bar): fixed on the start side (left in English, right in Arabic), 248px, surface with a hairline on its end edge. Logo (40x28) + app name 20px / 800; the main sections (44px rows, radius 12, 14.5px; active: gold-tint bg, bold ink text, gold-text icon, 4px gold bar at the start); at the bottom, above a hairline: theme, language and collapse buttons, then the user (36px ink avatar with a gold initial, name 14px / 700, role 12px muted) opening the user menu. Collapsed to icons: 76px, labels become tooltips, remembered per computer (`localStorage`, class `sidebar-collapsed` on `<html>`, set before paint).
- **Sections** come from `App\Support\MainNav`: one entry per section (label, icon, route, active routes), shared by the sidebar and the tab bar. A new section (Rentals, Services, Statistics) is one more line there.
- **Content**: padding 28px 36px. Lists, dashboards and two-column pages are up to 1280px wide; forms, settings and single items to read a centred 720px column (the layout picks by route).
- **Page header**: breadcrumbs above (13.5px muted, "/" between, the current page 600 ink; `x-breadcrumbs`, or `crumbs` on `x-top-bar`, which hides the phone top bar on desktop), the title 30px / 800 (-0.8px), a 14px muted line under it, the page's actions on the end side (Edit as a text link, then black, then gold).
- **Admin home**: date + "Good afternoon, Name" on one line; four summary cards (outstanding: the black card with the watermark; collected this month; apartments owing in red "x of y"; buildings), 2 per row at 1024, 4 from 1280; buildings 3 per row (4 from 1280), photo 150px tall, then a dashed "Add building" tile. Under the buildings, side by side (3:2): "Latest payments" (last 5: date, owner, apartment, amount in green; the row opens the apartment) and "Recent announcements" (last 3: title, building or "Only for Name", date).
- **Global search** (`global-search`, admin only): a 48px search box, "Search owners, buildings, apartments". On the home it sits under the greeting on phones and at the end of the page header on desktop; on desktop every other admin page has it at the top end (360px), except the owners list, which has its own search. Results drop down as you type in a thick-glass menu, grouped Owners / Buildings / Apartments, five per group; arrows move through them, Enter opens the first, Escape closes.
- **Owners list filters** (phones and desktop): All / Owing / Settled / Invited, a segmented control (black pill with gold text) under the search on phones, beside it on desktop. Combined with the search and kept in the address (`?filter=`).
- **Owners table**: each row has a "WhatsApp" text link before "Open": the reminder when the owner owes (one message listing each apartment if several do), otherwise a plain chat. Below 1280px the phone number sits under the name instead of in its own column.
- **Building page**: the photo (2/3, 250px) beside the three figures as rows (1/3); notes under them; one card holding the section tabs (black pill with gold text), a search box for the open tab, and the tab's table.
- **Apartment pages** (admin and owner): a 380px column (unit tile + name card, balance card with its actions and "Edit apartment") beside the History card (search, All / Charges / Payments, table with "Balance after").
- **Two columns elsewhere**: expense detail (total card beside the share per apartment), owner page (details and account beside personal announcements).
- **Two columns start at 1280px** on apartment, expense and owner pages. From 1024 to 1279 they stack (apartment: identity and balance cards side by side above the full-width History), so tables are never squeezed.
- **Tables** (`x-data-table`, `x-th`, `x-tr`) for long lists on desktop; phones keep their list cards. Card radius 20, hairline shadow; header row `thead` colour (#FAFAF8 / dark #202020), 12.5px / 600 muted, 42px; rows 14px, 12px 18px padding, a hairline between, hover tint, the whole row opens its page (its main cell is also a real link). Sortable headers show an arrow (↑ / ↓; a faint ↕ on hover); search filters as you type (every word must match). Amounts end-aligned, Latin digits; unit numbers in a small gold-tint tile (32px, radius 9); status chips as on phones.
- **Search boxes** (`x-search-input`): magnifier, 40px (tables) or 48px (the owners list, also on phones, 16px text), radius 12–14, border; focus ring ink (gold in dark). The owners search runs on the server (name, username, phone however typed, apartment number, building) and stays in the address (`?q=`).
- **Forms**: the phone form card, centred at 720px; inputs keep Flux's desktop height (40px); Save and Cancel as on phones.
- RTL mirrors everything through logical classes (`ps-`, `pe-`, `start-`, `end-`, `text-start`, `text-end`); light and dark use the same tokens as phones.

## Motion
150 to 250ms, ease-out, closing a little quicker than opening; none of it with `prefers-reduced-motion`. CSS is in the "Motion" block of `resources/css/app.css`, the rest in `resources/js/motion.js`.
- **Modals**: fade, rise 8px and scale from 97%. **Menus and dropdowns**: fade and unfold from their button (mirrored in RTL). **Photo viewer**: fade. **Sidebar**: its width slides when collapsed or expanded, not on page changes.
- **Phone tab bar**: kept across pages (`@persist`); a tap slides the gold circle to the tab while the page loads; the slide carries on through the page swap. What differs per page (current tab, unread count) comes from `data-tab-state`.
- **Loading bar**: 2px gold at the top, from the start side, only when a page change or Livewire request takes over 150ms. Livewire's own bar is off.
- Every internal link uses `wire:navigate` (a test checks the views).
