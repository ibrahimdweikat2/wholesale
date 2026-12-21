# 07 — Design System

Every value here is taken from the [design canvas](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG). The buyer storefront is
**themeable** (9 palettes); the admin back office uses one fixed neutral skin.

## 1. Typography

| Role | Font | Weight | Usage |
|---|---|---|---|
| Display | **Instrument Serif** (Google Fonts), regular + *italic* | 400 | H1/H2, big numbers (#1 ranks), quotes |
| Text / UI | **Instrument Sans** (Google Fonts) | 400, 500, 600 | Everything else |

| Token | Size / line-height / tracking | Example |
|---|---|---|
| `display-xl` | 76 px / 0.98 / −2 px | Home hero H1 |
| `display-lg` | 60–64 px / 1 / −1.5 px | Apply H1, Sales hero |
| `display-md` | 52–56 px / 1 / −1 px | Section H2, Catalog/Cart/Checkout H1 |
| `display-sm` | 40–48 px / 1.05 | Product H1, "Stock it with", admin H1 (46) |
| `title` | 20–24 px, 600 | Card and panel titles |
| `body-lg` | 17–19 px / 1.5 | Hero and section intros |
| `body` | 14–16 px / 1.5 | Default |
| `small` | 12–13 px | Meta, captions, table headers |
| `eyebrow` | 11–13 px, 600, uppercase, letter-spacing 1–1.5 px | "FOR APPROVED RETAILERS ONLY", "WHOLESALE", table headers |

On phones the display sizes scale to about 0.6× (see the mobile artboards). Body text never goes below 14 px; labels never below 11 px.

### 1.1 Logo

The AMANA logo is the A&W monogram in an open gold ring, the name and "TRADING & WHOLESALE", in purple and gold. It is the owner's
artwork cut out of its black background, so it sits on any surface. `Logo` in `frontend/src/components/lw/logo.tsx` shows it, from
the files in `frontend/src/assets` (480 and 960 px wide). Its colors are the same in every theme.

| Version | Where | Colors |
|---|---|---|
| `Logo` | Store header, checkout, sign in, apply, previews in the back office | As in the artwork |
| `Logo onDark` | Store footer, back office sidebar (with the role label under it), black panel of the sign-in screen | Brighter purple and a gold tagline: the artwork's purple cannot be read on dark surfaces |
| `logo-print.jpg` (`backend/resources/images`) | Packing slip PDF | As in the artwork, on white |
| `favicon.ico`, `favicon-192.png`, `apple-touch-icon.png` (`public` of both apps) | Browser tab, phone home screen | The monogram on a white tile |

## 2. Theme tokens

Each palette defines the same keys. They are exposed as CSS custom properties on `:root` and mapped into Tailwind colors.

| Key | CSS variable | Meaning |
|---|---|---|
| `cv` | `--lw-canvas` | Page background |
| `sf` | `--lw-surface` | Soft surfaces: alternating sections, inputs, chips, image wells |
| `ink` | `--lw-ink` | Main text, dark buttons, steppers |
| `mu` | `--lw-muted` | Secondary text |
| `ac` | `--lw-accent` | Primary CTA background ("Apply for an account", apply band) |
| `onac` | `--lw-on-accent` | Text on the accent |
| `ln` | `--lw-line` | Borders and dividers |
| `dk` | `--lw-dark` | Top bar default, footer |
| `ondk` | `--lw-on-dark` | Text on dark |
| `cats[0..5]` | `--lw-tile-1` … `--lw-tile-6` | Category tile backgrounds |

### 2.1 The 9 palettes

| Palette (key) | Inspired by | cv | sf | ink | mu | ac | onac | ln | dk | ondk |
|---|---|---|---|---|---|---|---|---|---|---|
| Royal purple and gold (`purple_gold`) | The AMANA logo | `#FFFFFF` | `#FAF5EA` | `#210B2C` | `#665670` | `#4B0F68` | `#F6DE9E` | `#EADFC8` | `#1C0A26` | `#F8EED6` |
| Stone and lime (`stone_lime`) | Ramp | `#FFFFFF` | `#F4F2F0` | `#0C0A08` | `#6D6C6B` | `#E4F222` | `#0C0A08` | `#DFDDDB` | `#1A1919` | `#FFFFFF` |
| Ink and rose (`ink_rose`) | Square | `#FFFFFF` | `#F6F1EE` | `#1A1A1A` | `#6B6460` | `#A63F5E` | `#FFFFFF` | `#E8E0DC` | `#1A1A1A` | `#FFFFFF` |
| **Category pastels** (`category_pastels`), **default** | Ankorstore | `#FFFFFF` | `#F3F1EC` | `#111111` | `#5E5E5A` | `#111111` | `#FFFFFF` | `#E6E6E2` | `#111111` | `#FFFFFF` |
| Off-white and fuchsia (`offwhite_fuchsia`) | Cosmetics trade | `#F7F7F5` | `#EBEBE8` | `#000000` | `#5E5E5A` | `#D0106F` | `#FFFFFF` | `#DEDED9` | `#000000` | `#FFFFFF` |
| Clay and cream (`clay_cream`) | Warm, natural | `#FBF7F2` | `#F1E8DD` | `#2A211C` | `#6E625A` | `#A84A24` | `#FFFFFF` | `#E6DBCE` | `#2A211C` | `#FBF7F2` |
| Forest and mist (`forest_mist`) | Calm, clean | `#FFFFFF` | `#EEF2EE` | `#13201A` | `#5C6862` | `#1F4D3A` | `#FFFFFF` | `#DCE3DE` | `#13201A` | `#FFFFFF` |
| Cobalt and butter (`cobalt_butter`) | Bold and bright | `#FFFDF5` | `#FBF1C9` | `#0F1222` | `#5D6070` | `#2742D6` | `#FFFFFF` | `#ECE6CC` | `#0F1222` | `#FFFDF5` |
| Coral and charcoal (`coral_charcoal`) | Energetic, direct | `#FFFFFF` | `#F5F3F1` | `#222326` | `#646569` | `#C8432B` | `#FFFFFF` | `#E5E2DF` | `#222326` | `#FFFFFF` |

| Palette | Tile colors (`cats`, 6) |
|---|---|
| Royal purple and gold | `#EADFF2` `#F5E7C4` (alternating) |
| Stone and lime | `#F4F2F0` `#EDEBE7` (alternating) |
| Ink and rose | `#F6F1EE` `#F7E1E6` (alternating) |
| Category pastels | `#CDEFE3` `#FCDCC5` `#F6EBB5` `#D3E6F7` `#F9D3DF` `#E3E8D0` |
| Off-white and fuchsia | `#EBEBE8` `#F9DCE8` (alternating) |
| Clay and cream | `#F1E8DD` `#EAD7C4` (alternating) |
| Forest and mist | `#EEF2EE` `#E1EBE3` (alternating) |
| Cobalt and butter | `#FBF1C9` `#E3E8FB` (alternating) |
| Coral and charcoal | `#F5F3F1` `#FBE0D8` (alternating) |

### 2.2 How theming is wired

1. The palettes are defined **once** in `config/themes.php` (server) and sent to the React app in
   `GET /api/session` (`theme.key`, `theme.vars`), so there is a single source.
2. The React app loads the session before it shows any screen, and the store layout puts the `--lw-*` variables on its
   root and on `<html>` for the palette chosen in `settings.appearance.palette`, so there is no flash of the wrong theme.
3. Tailwind colors such as `canvas`, `surface`, `ink`, `mute`, `acc`, `on-acc`, `line`, `line-strong`, `dark`, `on-dark`, `tile-1..6`
   point to those variables. Components use **only** these names, never hex values.
4. **Super admin → Appearance** saves the key, busts the `theme` cache, and previews all 9 as in the *Palettes* artboard.
5. The buyer screens other than Home are drawn with Category pastels hex values. When building them, map:
   `#111111` → `ink`, `#5E5E5A` → `muted`, `#F3F1EC` → `surface`, `#E6E6E2` → `line`, `#D9D8D3` → `line-strong`
   (derived: `ln` darkened 6%), `#FFFFFF` → `canvas`. Primary CTAs use `accent`; "Add" buttons and steppers use `ink`.

### 2.3 Fixed semantic colors (all themes)

These carry meaning, so they do not change with the palette.

| Use | Color |
|---|---|
| Sales nav pill, deal badges, "Offers" pill, Sales hero | Blush `#F9D3DF` |
| Badge "New" | Peach `#FCDCC5` |
| Badge "Best seller" | Butter `#F6EBB5` |
| Progress complete / timeline done | `#7FCFB3` |
| Error, "Low stock", Decline link | `#B3261E` |
| Uploaded / success tint | `#EAF8F2` border `#7FCFB3` |

**Status pills:**

| Status | Color |
|---|---|
| Awaiting payment / Waiting on payment | Peach `#FCDCC5` |
| Paid · to pack | Sage `#E3E8D0` |
| Packing / Processing / Asked for a document / Certificate expiring | Butter `#F6EBB5` |
| Shipped / Zelle | Sky `#D3E6F7` |
| Delivered / Approved / Active / Paid | Mint `#CDEFE3` |
| Declined / Ended / Draft | `#E6E6E2` |
| On hold | Peach `#FCDCC5` |
| Waiting (applications) | Blush `#F9D3DF` |

**Top bar colors** (super admin): Ink (`dk`/`ondk` of the active theme), Mint, Peach, Butter, Sky, Blush (these with `#111111` text).
**Category tile colors** (super admin): Mint, Peach, Butter, Sky, Blush, Sage.

### 2.4 Admin skin (not themed)

Background `#F3F1EC`; sidebar `#111111` with white text, the active item at `rgba(255,255,255,.14)` and "ADMIN" or
"SUPER ADMIN" (in blush) under the wordmark; cards `#FFFFFF`, radius 22, padding 22; primary buttons `#111111`; inputs 44 px
with a `#D9D8D3` border and radius 12; focus ring 2 px `#111111`.

## 3. Shape, spacing and size

| Token | Value |
|---|---|
| Container | `max-width: 1280px` (storefront, admin content), `1180px` (apply, checkout), `760px` (confirmations) |
| Page gutter | 32 px desktop, 16 px mobile |
| Section padding | 72–96 px vertical on desktop |
| Radius | pill `999px`; cards 20–22; feature cards 28–32; images 14–16 (thumbs 8–12); inputs 12–14 |
| Buttons | 36 (compact, admin rows), 40 (filter pills), **44 (default; minimum touch target)**, 46–48 (card actions), 52–54 (primary CTAs) |
| Inputs | 44–48 px high |
| Grids | product cards `repeat(auto-fill, minmax(220–300px, 1fr))`, gap 18–20 |
| Borders | 1 px `line`; selected 1.5 px `ink` |

## 4. Motion

| Name | Spec | Where |
|---|---|---|
| `rise` | fade + translateY(18px) → 0, 0.8 s `cubic-bezier(.2,.8,.2,1)`, staggered 80 ms | Home hero |
| `lift` | translateY(−3px) on hover, 0.2 s | Cards |
| `zoom` | image scale 1.04 on card hover, 0.35 s | Product images |
| `btn` | hover translateY(−1px); active scale(.97) | All buttons |
| `pop` / `in` | fade + 4–8 px rise, 0.3 s | New list items, filtered cards |
| `marquee` | translateX(−50%), 28 s linear, pause on hover | Brand strip |
| `fade` | 0.35 s | Gallery image swap, tab content |
| `cover` | fade + translateY(32px) scale(.96) → 0, 1.2 s `cubic-bezier(.16,1,.3,1)` | Home cover picture, on load |
| `float` | ±6 px up and down, 4.5 s each way | Home cover picture |
| `sheen` | a soft gold light crosses in about 2 s, every 9 s | Home cover picture |

Everything is disabled under `prefers-reduced-motion: reduce`.

## 5. Component inventory

| Component | Props (main) | Used on |
|---|---|---|
| `TopBar` | text, mobileText, link, color | Storefront layout |
| `StoreHeader` | cartCount, user, search | All storefront pages. From 1024 px: logo, links with icons, search, account actions. Below: logo and search only |
| `BottomNav` | user, cartCount | Storefront below 1024 px, except checkout: five tabs pinned to the bottom (ADR-030). Its height is the CSS variable `--lw-bottom-nav`, which the store layout and the toasts make room for |
| `SearchBox` | placeholder, suggestions | Header |
| `Price` | cents, wasCents?, unit, hidden | Everywhere; renders the blurred placeholder when `hidden` |
| `ProductCard` | product, units, badge, deal, onAdd | Home, Catalog, Sales, related |
| `UnitToggle` | units, value | Home cards (piece ↔ display/carton) |
| `UnitRadioGroup` | units, value | Product page "Sold as" |
| `QtyStepper` | value, step, min, max, label | Cards, product, cart |
| `ColorMatrix` | variants, quantities, mode (any / by the dozen / one-per-carton) | Product page "Order by color" |
| `CategoryTile` | name, cover, color, summary | Home, super admin preview |
| `BestSellerFeature` / `BestSellerRow` | rank, product | Home |
| `BrandMarquee` | brands | Home |
| `QuickOrderForm` | — | Home `#reorder` |
| `FilterPanel`, `FilterChips`, `SortSelect` | facets | Catalog |
| `Gallery` | images, counter | Product |
| `InfoChips`, `Tabs`, `FactGrid`, `ScentNotes` | — | Product |
| `CartLine`, `OrderSummary`, `ProgressToThreshold` | — | Cart, checkout |
| `StepSection`, `OptionCard` (radio card), `StripePaymentElement` | — | Checkout |
| `Timeline` | steps | Confirmation, admin order detail |
| `StatusPill` | status | Everywhere |
| `StatCard` | label, value, sub, tint | Account, admin overview, payments |
| `AdminSidebar` | groups, counters | Admin layout |
| `DataTable` + `DetailPanel` | rows, selected | Admin orders, applications, customers |
| `Switch` | checked, label, hint | Admin settings, rules, content forms |
| `PillGroup` | options, value | Admin rules, offers, filters |
| `ImageUploader` | images, max, reorder | Super admin products, brand logo, category cover |
| `SwatchPicker` | colors | Category tile color, top bar color, palette preview |
| `LivePreview` | — | Product card, sales card, home tiles, brand strip, top bar |
| `EmptyState`, `Flash`/`Toast` (`role="status"`) | — | Everywhere |

Icons: thin 2 px stroke icons (search, lock, check, chevrons, plus, document) from one icon set (whatever the starter kit
uses). Decorative icons are `aria-hidden`; icon-only buttons have `aria-label`.

## 6. Accessibility rules (from the design, mandatory)

- Use real `<button>`, `<a href>`, `<input>` + `<label>`, `<fieldset>/<legend>`, `role="radiogroup"/"radio"`, `role="switch"`
  with `aria-checked`, `role="tablist"/"tab"` with `aria-selected`, `aria-current="page"` in navs, `aria-pressed` on selectable rows.
- Touch targets ≥ 44 px. Text contrast ≥ 4.5:1 (≥ 3:1 for 24 px+). An automated test checks every palette's `ink`/`canvas`,
  `muted`/`canvas`, `muted`/`surface`, `onac`/`ac` and `ondk`/`dk` pairs (see [09](09-testing-strategy.md)).
- Colors that must be told apart (statuses) also have a text label. Never rely on color alone.
- Visible focus styles on every interactive element (2 px ring).
- Status messages ("Published…", "Saved…") use `role="status"`.
