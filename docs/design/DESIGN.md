# Design system (approved by the client)

The four approved screens are in `docs/design/screens/` (HTML mockups, 390px wide phone):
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
- Tab bar (admin: Buildings, Owners, Settings; owners: Home, Notifications with the gold unread badge, Settings; top-level owner pages only, phones only): fixed floating pill, `glass-thick glass-edge`, 12px from the sides and `max(12px, safe-area-inset-bottom)` from the bottom, radius 24; active tab keeps the gold pill. Pages with it get `--tab-bar-space` of bottom padding (toasts sit above it).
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
- Bottom tab bar (admin): Buildings, Owners, Settings; active tab = icon inside a gold pill + bold label.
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
  - Bell: a header icon button (44px, like theme and language) before the avatar, linking to the notifications page. Unread count on a badge at its top end corner: gold bg, ink text, 11px / 700, 18px tall, "9+" above 9. No badge when all are read.
  - Notifications page: top bar with back and "Mark all as read" (link button, check icon) on the end side; standalone title. Newest first, one list card (radius 18) per notification: 44px icon tile (megaphone / receipt / clock), a muted meta line `Type · 7 December · 08:30`, the text 15px, the building muted below. Unread: card shadow, 1px gold ring, gold-tint tile, bold ink text, gold dot on the end side. Read: surface at 60%, segment tile, regular text-2. Tapping one marks it read and opens its announcement, expense share or apartment.
  - "Turn on notifications" card (owner home, under the apartment cards): list card (radius 20) with a bell in a gold-tint tile, title 15px / 700, black full-width button with a gold bell. On iPhone Safari (not installed) the button is replaced by "Add to Home Screen" instructions with the share icon. Hidden once subscribed or if notifications were blocked.
  - Arabic notification texts put an invisible LRM before each amount so `$95.00` keeps its order inside Arabic.
- Announcement photos:
  - Form: a "Photos" section and an optional "Before and after" section, split by hairlines inside the form card. Thumbnails 3 per row (square, radius 12) with a 44px thick-glass remove button, then the small black "Add photos" button. "x of 6" muted beside the heading.
  - Gallery (owner announcement, under the title): 4:3 slides (radius 22), swipe with scroll snapping, "1 / 3" dark pill at the bottom end. Tap opens it full screen on black, with a close button and the counter.
  - Before and after (under the text): on phones one 4:3 frame with a white divider and a 44px round handle, "Before" on the start side, dark label pills; from 640px the two side by side. Photos are paired in order; one without a partner shows alone.
- Personal announcements: a section on the admin's owner page (title, muted "Only this owner sees them.", black Add button, the same list as the building's Notices). Owners see "Just for you" where the building name would be.
- Owner expense detail: a "How your share was calculated" row under the building total: `140 m² of 1,240 m² (11.3%)`, from the area snapshot stored on the charge and the building total stored on the expense.
- Expense split: a two-option segmented control (By area / Manual) on "Add expense", styled like the building page's tabs. Manual lists the apartments with a checkbox each and an amount field on the picked ones, then the running total. Expense detail (admin and owner) has a "Split" row; a manual share shows no area calculation.
