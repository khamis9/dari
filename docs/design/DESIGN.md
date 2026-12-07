# Design system (approved by the client)

The four approved screens are in `docs/design/screens/` (HTML mockups, 390px wide phone):
- `Main.dc.html`: admin home
- `Building.dc.html`: admin building page
- `Apartment.dc.html`: admin apartment page
- `OwnerHome.dc.html`: owner home, Arabic RTL

They are the source of truth. Match them closely: spacing, sizes, radii, shadows, weights, colors.
Ignore the mockup-only parts: `<x-dc>`, `<sc-for>`, `<sc-if>`, `{{ }}` holes, `support.js`, the `<script type="text/x-dc">` block. Sample names and amounts are placeholders.
Image urls in the mockups: `/_blob/87ecabfcadc27609070011694c29d519` = `public/brand/luc-mark.png`, `/_blob/828103cbd0415a93d0ae869c178bf88f` = `public/brand/luc-mark-on-dark.png`.

## Brand
- Client: Lebanese United S.A.R.L (اللبنانية المتحدة ش.م.ل). Logo files in `public/brand/`.
- App name: placeholder "Darna" / "دارنا", NOT final. Read it from config (APP_NAME) and one lang key, never hardcode.
- Header: `luc-mark.png` (34x38) + app name.
- Dark cards: `luc-mark-on-dark.png` as a watermark, absolutely positioned, partly cut off by the card edge, behind content (card `isolation:isolate`, image `z-index:-1`). Admin summary card: top end corner, 128px, opacity 0.45. Owner card: bottom start corner, 120px, opacity 0.28. No circles or other decoration.
- Login screen: `luc-logo-full.png` (full logo with English + Arabic name) above the form.

## Colors (light)
| Token | Hex | Use |
|---|---|---|
| ink | #111111 | text, dark cards, black buttons |
| ink-2 | #2B2B2B | hover on black |
| yellow | #FBD007 | logo yellow: key CTAs bg, icons on black, figures on dark cards, active tab pill |
| yellow-tint | #FFF4C2 | light yellow backgrounds |
| yellow-text | #6B5600 | text on yellow-tint |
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
- Buttons are ONLY yellow (`bg yellow, text ink, icon ink`) or black (`bg ink, text white, icon yellow`). Yellow is for the main money actions: Add expense, Record cash payment. Everything else black. Text links (Edit, back) are ink text, no background.
- Red/green is only for balance status tags and amounts, always with an icon, never color alone.
- Never yellow text on white (fails contrast).

## Dark mode
| Token | Hex |
|---|---|
| bg | #0F0F0F |
| surface | #1A1A1A |
| line | #2A2A2A |
| text | #F2F2F2 |
| muted | #A3A3A3 |
| dark cards (summary/owner) | #000000 with a 1px #2A2A2A border |
| black buttons | bg #2A2A2A, text #F2F2F2, icon yellow |
| yellow | unchanged |
| owes | #F97066 on #3A1512 |
| ok | #47CD89 on #0B2E1F |
Keep AA contrast.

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
- Bottom tab bar (admin): Buildings, Owners, Settings; active tab = icon inside a yellow pill + bold label.
- Admin home: greeting, black summary card (total outstanding across buildings, collected this month, apartments owing x of y), "Your buildings" header + black Add button, 2-column building cards (square photo, name, address · apartment count, status chip).
- Building page: back + Edit, photo hero with dark gradient and name on it, 3 stat tiles (Apartments, Total area, Due in red tile), two buttons (Add expense yellow, Apartment black), segmented tabs (Apartments / Expenses / Payments / Announcements; active = black pill with yellow text), list card with unit tile, owner, floor · area, amount + status.
- Apartment page: back to building + Edit, unit tile + owner + floor · area · phone, balance card (big amount + status chip, yellow Record cash payment, black WhatsApp reminder shown only when owing), History list (charge = receipt icon on yellow-tint, payment = down arrow on green tint, amounts +$ / −$).
- Owner home: greeting, black apartment card(s) with watermark logo, amount due + chip, Announcements list cards with "New" chip (yellow-tint).
