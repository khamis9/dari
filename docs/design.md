# Design system

This app follows the design system of **Zawaya** (the owner's other app, Laravel + Inertia/React + shadcn/ui), translated to Blade, Livewire and Flux. Zawaya calls it *warm minimalism / quiet luxury*: layered cream surfaces, ink text, one caramel accent, thin borders, soft shadows, rounded corners, short ease-out motion. No gradients, no heavy glass, no neumorphism.

## Tokens

All tokens live in `resources/css/app.css` as CSS variables (`:root` and `.dark`) and are exposed to Tailwind through `@theme` (`bg-card`, `text-muted-foreground`, `bg-caramel-soft`, ...).

| Token | Light | Dark | Use |
|---|---|---|---|
| `--background` | `#FFFDF0` cream | `#0F0E0C` | Page |
| `--card` / `--popover` | `#FFFEF8` | `#181613` / `#1B1916` | Cards, menus, dialogs |
| `--sidebar` / `--muted` | `#F7F4EF` / `#F4F0E6` | `#131210` / `#201D19` | Chrome, quiet fills |
| `--foreground` | `#111111` | `#F7F4EF` | Text |
| `--muted-foreground` | `#6B6258` | `#A39A8E` | Secondary text (AA) |
| `--border` / `--input` | `#E8E0CF` / `#D9CFBB` | `#2C2823` / `#3A352F` | Hairlines / field borders |
| `--caramel` (primary) | `#CA9768` with `#111` text | same | Primary buttons, active nav, focus ring |
| `--caramel-ink` | `#8F6338` | `#D9AE84` | Caramel-coloured text and links (caramel itself fails AA on cream) |
| `--caramel-soft` | `#F3E7D7` | `#2B241C` | Icon tiles, active nav pill, avatar |
| success / warning / danger / info | inks `#3F6B4A` / `#8A5A12` / `#B42318` / `#2D5B7A` on softs `#E8EFE5` / `#F7ECD7` / `#FAE5E0` / `#E3ECF2` | lighter inks on dark tints | Status badges, alerts, balances |

- **Radius:** `--radius` 0.75rem. Buttons and inputs `rounded-lg`, cards and lists `rounded-xl`, dialogs, the auth card and empty states `rounded-2xl`, badges and avatars `rounded-full`.
- **Shadows:** `shadow-soft` (cards, primary buttons), `shadow-raised` (auth card, dialogs, hover on photo cards). Warm brown, low opacity.
- **Type:** IBM Plex Sans Arabic for all UI text and numbers (Latin and Arabic). Playfair Display (Latin) with Noto Naskh Arabic for headings only (`font-heading`: page titles, the greeting, key figures). Money uses tabular, lining digits. Arabic gets taller line heights and zero letter-spacing.
- **Motion:** 150 to 250ms ease-out (`--ease-out-quint`); pages enter with a 260ms rise (`animate-enter`); buttons sink 1px on press; photo cards lift 2px on hover. Everything is `motion-safe`.
- **Focus:** 3px caramel ring at 45% opacity (inputs 30%).
- **Brand detail:** thin caramel corner marks (`corner-frame`, "zawaya" = corners) on the auth card and framed empty states only.

## Component patterns

| Pattern | Zawaya | Here |
|---|---|---|
| Top bar | 64px, translucent cream with light blur, hairline bottom border; menu toggle, brand mark, language toggle (icon + name), round avatar | Mobile `flux:header` in `layouts/app/sidebar.blade.php` |
| Sidebar | `--sidebar` fill, logo on top, separator, icon + label items; active item is a caramel-soft pill with a caramel-ink icon | `flux:sidebar` (styled in `app.css`) |
| Page header | Optional breadcrumbs, Playfair title 28px (32px from `sm`), muted description, actions that wrap | `<x-page-header>`, `<x-breadcrumbs>` |
| Greeting | Hero card: Playfair "Welcome back, Maya", faint brand mark as a watermark | `<x-greeting>` |
| Section header | Caramel-soft icon tile (32px, `rounded-lg`), 16px semibold title | `<x-section-heading>` |
| Card | `rounded-xl border bg-card shadow-soft`, padding 20 to 24px | `surface-card` utility |
| Info card | Label/value pairs in a card: label `text-xs` medium muted, value `text-sm` | `surface-card` + `<x-info-item>` (apartment, expense pages) |
| Key figure | Small muted label, Playfair figure, caramel-ink for the figure that matters | `<x-balance>` (status colour instead of caramel) |
| List | Rows inside one card, hairline dividers, hover `bg-accent` | `list-card` + `pressable-row` utilities |
| Photo card | Card with a 4:3 photo on top, name below (`0.9375rem`, medium); lifts on hover | Building grid on the admin home |
| Badge | Pill with a status dot: soft tint background, ink text, `text-xs` medium | `flux:badge` with `rounded-full` |
| Buttons | Primary caramel with ink text and `shadow-soft`; outline on card with input border; ghost; link in caramel-ink | Flux buttons via `--color-accent*` |
| Inputs | 40px (44px on touch), `rounded-lg`, input border on card, caramel focus ring | Flux controls (styled in `app.css`) |
| Empty state | Framed: corner marks, dashed border, `bg-card/60`, caramel-soft circle with a caramel-ink icon, short text | `<x-empty-state>` |
| Alert | `rounded-xl border`, status soft background and ink | Receipt confirmation on the apartment page |
| Dialog | `rounded-2xl border bg-popover p-6 shadow-raised` | Flux modal |
| Auth | Cream page, faint mark watermark, language toggle top-end, logo, corner-framed card, centred Playfair title | `layouts/auth/simple.blade.php` |

## Additions this app needs

Zawaya has no equivalent for these, so they extend the system in its own vocabulary:

- **Balance status** (`<x-balance>`): owes in the danger ink on the danger soft tint with a clock icon; settled and credit in the success ink on the success soft tint with a check icon; credit keeps its "Credit" label. Colour is never the only cue.
- **Arabic and RTL:** logical properties only (`ms-`, `pe-`, `start-`, `end-`); Arabic line heights in `app.css`; chevrons mirror in RTL.
- **Touch:** every control is at least 44px tall on phones; inputs use 16px text so iOS does not zoom.
- **Contrast:** avatar initials use caramel-ink mixed 18% toward ink, so small text on caramel-soft stays above 4.5:1. Flux resets its accent to white in dark mode; `.dark` sets it back to caramel.
