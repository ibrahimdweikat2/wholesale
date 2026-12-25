# 07 — Design System

The look and the rules of every screen, store and back office, as approved by the owner on 24 December 2026
([new design canvas](https://claude.ai/artifact/H3G32JLBsDdvcaJjiizv5v), screen *Kit*; [ADR-034](10-decisions-and-open-questions.md)).
It is made for shop owners who are not used to computers: plain words, one thing to do at a time, big text and big buttons.

The code is in three places: tokens in `frontend/src/index.css`, component classes in `frontend/src/design.css` (Tailwind layer
`components`, so a utility on the element still wins), React components in `frontend/src/components/lw/`.

## 1. Typography

One font: **Atkinson Hyperlegible Next** (Google Fonts, 400 / 500 / 700), made by the Braille Institute so that letters such as I, l and 1 cannot be
mixed up. Numbers in tables use `tabular-nums`.

License: SIL Open Font License 1.1 ([text](https://github.com/google/fonts/blob/main/ofl/atkinsonhyperlegiblenext/OFL.txt)), free for commercial use. The site loads the font from
Google Fonts and ships no font files. A new font must come from Google Fonts with an open license too. Packing lists (PDF) use DejaVu Sans, which comes with dompdf.

| Text | Phone | From 901 px | From 1480 px |
|---|---|---|---|
| Page title (`h1`), store | 31 px | 40 px | 44 px |
| Page title, back office | 31 px | 34 px | 36 px |
| Section title (`h2`), store | 24 px | 27 px | 30 px |
| Card title (`h2` in the back office, `h3`) | 19–22 px | 19–22 px | 19–23 px |
| Text | 17 px / 1.5 | same | same |
| Small text (hints, second lines) | 15 px | same | same |

**15 px is the smallest text anywhere.** `text-xs` and `text-sm` are both set to it. Lines of text are at most 76 characters long.

### 1.1 Logo

The AMANA logo is the A&W monogram in an open gold ring, the name and "TRADING & WHOLESALE", in purple and gold. It is the owner's
artwork cut out of its black background, so it sits on any surface. `Logo` in `frontend/src/components/lw/logo.tsx` shows it, from
the files in `frontend/src/assets` (480 and 960 px wide). Its colors are the same in every theme.

| Version | Where | Colors |
|---|---|---|
| `Logo` | Store header, menu of the phone, sign-in pages, back office menu | As in the artwork |
| `Logo onDark` | For dark surfaces; no screen has one now | Brighter purple and a gold tagline: the artwork's purple cannot be read on dark surfaces |
| `logo-print.jpg` (`backend/resources/images`) | Packing slip PDF | As in the artwork, on white |
| `favicon.ico`, `favicon-192.png`, `apple-touch-icon.png` (`public` of both apps) | Browser tab, phone home screen | The monogram on a white tile |

## 2. Colors

### 2.1 Theme tokens

Each palette defines the same keys. They are CSS custom properties on `<html>` and mapped into Tailwind colors. Store and back office use the same ones.

| Key | CSS variable | Tailwind | Meaning |
|---|---|---|---|
| `cv` | `--lw-canvas` | `canvas` | Page and cards |
| `sf` | `--lw-surface` | `surface` | Soft areas: tinted sections, hints, image wells |
| `ink` | `--lw-ink` | `ink` | Text |
| `mu` | `--lw-muted` | `mute` | Second lines and hints |
| `ac`, `onac` | `--lw-accent`, `--lw-on-accent` | `acc` | The main button, the chosen menu entry |
| — | `--lw-link` | `link` | Links, icons and outlines: the accent, or the ink when the accent is too light to read (`Theme::readableAccent`) |
| `ln` | `--lw-line` | `line` | Borders of cards, dividers |
| `dk`, `ondk` | `--lw-dark`, `--lw-on-dark` | `dark`, `on-dark` | Top message, a button under the pointer |
| `cats` | — | — | Two of the three colors of the sample in Admin → Colors |

Six more are mixed from these in `index.css`: `--lw-tint`, `--lw-control` (borders of inputs, 3:1), `--lw-disabled`, `--lw-neutral`, `--lw-track`, `--lw-office`.

### 2.2 The 9 palettes

| Palette (key) | cv | sf | ink | mu | ac | onac | ln | dk | ondk |
|---|---|---|---|---|---|---|---|---|---|
| **Royal purple and gold** (`purple_gold`), **default** | `#FFFFFF` | `#F6F1FA` | `#210B2C` | `#5A4A64` | `#4B0F68` | `#FFFFFF` | `#DDD4E3` | `#35074B` | `#FFFFFF` |
| Stone and lime (`stone_lime`) | `#FFFFFF` | `#F4F2F0` | `#0C0A08` | `#6D6C6B` | `#E4F222` | `#0C0A08` | `#DFDDDB` | `#1A1919` | `#FFFFFF` |
| Ink and rose (`ink_rose`) | `#FFFFFF` | `#F6F1EE` | `#1A1A1A` | `#6B6460` | `#A63F5E` | `#FFFFFF` | `#E8E0DC` | `#1A1A1A` | `#FFFFFF` |
| Category pastels (`category_pastels`) | `#FFFFFF` | `#F3F1EC` | `#111111` | `#5E5E5A` | `#111111` | `#FFFFFF` | `#E6E6E2` | `#111111` | `#FFFFFF` |
| Off-white and fuchsia (`offwhite_fuchsia`) | `#F7F7F5` | `#EBEBE8` | `#000000` | `#5E5E5A` | `#D0106F` | `#FFFFFF` | `#DEDED9` | `#000000` | `#FFFFFF` |
| Clay and cream (`clay_cream`) | `#FBF7F2` | `#F1E8DD` | `#2A211C` | `#6E625A` | `#A84A24` | `#FFFFFF` | `#E6DBCE` | `#2A211C` | `#FBF7F2` |
| Forest and mist (`forest_mist`) | `#FFFFFF` | `#EEF2EE` | `#13201A` | `#5C6862` | `#1F4D3A` | `#FFFFFF` | `#DCE3DE` | `#13201A` | `#FFFFFF` |
| Cobalt and butter (`cobalt_butter`) | `#FFFDF5` | `#FBF1C9` | `#0F1222` | `#5D6070` | `#2742D6` | `#FFFFFF` | `#ECE6CC` | `#0F1222` | `#FFFDF5` |
| Coral and charcoal (`coral_charcoal`) | `#FFFFFF` | `#F5F3F1` | `#222326` | `#646569` | `#C8432B` | `#FFFFFF` | `#E5E2DF` | `#222326` | `#FFFFFF` |

### 2.3 How theming is wired

1. The palettes are defined **once** in `config/themes.php` (server) and sent to the React app in `GET /api/session` (`theme.key`, `theme.vars`).
2. The React app puts the variables on `<html>` and remembers them in the browser, so the next visit starts in the right colors
   (`features/session/rememberedShell.ts`).
3. Components use **only** the variables or the Tailwind names, never hex values.
4. **Admin → Colors** (super admin) saves the key. "Try it on the store" shows a set only in that browser tab (`features/session/tryColors.ts`), with
   a bar to stop. Nobody else sees it.

### 2.4 Colors with a meaning (the same in every palette)

| Meaning | Text and icon | Background |
|---|---|---|
| An offer, or a number that waits | `--lw-ink` | Gold `#F3CF73` |
| Good, done, in the store | `#0F5F3B` | `#E2F4E9` |
| Waiting, please act | `#5E4200` | `#FCF3D7` |
| On its way, information, focus ring | `#1B4480` | `#E4EEFB` |
| Wrong, refused, cancelled | `#A3201A` | `#FDEDEB` |

Gold is **only** for offers and for the badges of the menu, so it always means the same. A status is always an icon **and** a word (`Status`), never color alone.

## 3. Shape, spacing and size

| Token | Value |
|---|---|
| Page width | Store pages have at most 1288 px of content in the middle: a side space of 16 px on a phone, 47 px at 1024, 97 px at 1440 and 316 px at 1920. The backgrounds of sections go over the full width. The back office uses the full width beside its menu |
| Steps of the layout | up to 900 px phone and tablet, up to 1180 px small laptop, from 1480 px wide (`wide`: larger titles, and more columns in the back office only). `desk` = from 901 px |
| Radius | cards 14–16 px, buttons and inputs 10 px, badges round |
| Buttons | 48 px high; `big` 56 px; `small` 44 px. Full width on a phone |
| Inputs | 50 px high, border 1.5 px |
| Smallest press target | 44 × 44 px |

Do not give a class in `design.css` the name of a Tailwind utility (`gap-24`): both would apply.

## 4. Components

| Component | File | For |
|---|---|---|
| `Button`, `ButtonLink` | `kit` | `primary` (one per screen part), `secondary`, `quiet`, `danger`, `gold` |
| `Confirm` | `confirm` | A button that asks once more in its own place, with two clear answers. No pop-up windows |
| `WithReason` | `admin` | A button that asks for a few words first (refuse, cancel, hold) |
| `TextField`, `TextArea`, `SelectField`, `CheckRow`, `Choice`, `SwitchRow`, `ShowPassword` | `kit` | Every field: label above, hint under the label, error with an icon in words |
| `Status`, `Deal`, `Note` | `kit` | State of something, an offer, a box that explains or warns |
| `Help`, `HowSteps` | `kit` | A question that opens to its answer, and numbered steps |
| `OfficeHelp`, `HowTo` | `admin` | The same in the back office. Only the super admin sees them, so nothing that people need for their work goes inside |
| `Stepper`, `Pack` | `kit` | Choose how many; what a dozen or a carton is |
| `Tracker`, `Progress` | `kit` | Where an order is; how much is missing to the minimum |
| `DataTable` | `kit` | A table from 901 px, cards on a phone |
| `AdminTitle`, `Tabs`, `SearchBox`, `Pager`, `MoveButtons` | `admin` | The frame of every back office page |
| `ColorPicker` | `color-picker` | Every color of the owner's list to press, and a form for a new one |
| `PhotoField`, `FormProblem`, `focusFirstError` | `admin-forms` | Photos and errors of long forms |
| `EinHelp`, `CertificateHelp`, `MinimumHelp`, `HowSold` | `explain` | The hard words of wholesale in plain words, the same everywhere |
| `ProductCard`, `CardOrderControl`, `OrderBar`, `OrderStatus`, `Totals` | own files | Store |
| `Swiper`, `Posters`, `CategoryPictures` | `swiper`, `posters` | Posters and category pictures of the home page, with circles |
| `ArrowSwiper`, `CategoryTiles` | `swiper`, `categories` | Categories and long product rows of the home page, with a button on each side |
| `BottomNav` | `bottom-nav` | Menu of phones (ADR-030). Its height is `--lw-bottom-nav`, which the layout, the cart bar and the messages keep free |

**Words:** short everyday sentences, "you" and "we", the verb on the button ("Start packing", not "Submit"). An error says what to do. The same thing has the same
name everywhere: *store*, *order*, *offer*, *dozen*.

**Icons:** Lucide, always beside a word. Icons are `aria-hidden`.

## 5. Motion

Every swiper moves with the same soft spring (`hooks/use-swiper.ts`): it starts softly, is half way after 0.3 s and glides out for about a second. Its photos load before
their slide comes in.

Little and short: the swipers slide, messages fade in, and the photo of a category or product grows slowly inside its frame under the mouse (7 %, 0.8 s,
`.photo-zoom`). A category card has no other hover effect: no colored border and no underline. There are no effects while scrolling. Everything stands still under
`prefers-reduced-motion: reduce`, and the swipers then do not move by themselves.

On the product page the main photo has a round lens under the mouse (`.photo-lens`, 200 px). It shows the part below it up to 2 times bigger, from the same file, and never
bigger than the file itself: a photo of 1,240 px or more gets the full 2 times on a computer, one of 800 px gets 1.3 times, and one of 620 px has no lens. So product photos
should be 1500 × 1500. There is no lens for fingers, and nothing is written only there: it is an extra for the eye.

## 6. Accessibility rules (mandatory, WCAG 2.2 AA)

- Real `<button>`, `<a href>`, `<input>` with a `<label>`, `<fieldset>/<legend>`, `role="switch"`, `aria-current` in menus, one `<h1>` per page.
- A skip link is the first link of every page. When another page opens, its title is said to screen readers (`components/head.tsx`).
- Focus is always visible: a 3 px ring in `#1B4480` with 3 px of space.
- Text contrast at least 4.5:1; borders of fields and icons 3:1. `ThemeTest` checks every palette (see [09](09-testing-strategy.md)).
- Everything works with the keyboard alone, at 200 % zoom and at 390 px without scrolling sideways.
- What moves by itself waits while somebody uses it, and stands still for people who asked for less motion. The swipers have no pause button, by decision of the owner
  (ADR-034); this is the one known gap to WCAG 2.2.2. What can be dragged also has buttons (WCAG 2.5.7): arrows in the back office, circles or side buttons in the swipers.
- Messages use `role="status"` and stay 8 seconds; an error of a form is also written at its field and gets the focus.
