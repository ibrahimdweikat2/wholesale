# 10 — Decisions and Open Questions

## Part A — Decision records

Each record is short: what we decided, why, and what it costs. New decisions get the next number. A decision that is replaced
gets the status *Superseded by ADR-xxx*.

### ADR-001 — Laravel 13 + Inertia v3 + React/TypeScript monolith

- **Status:** Accepted (chosen by the project owner).
- **Context:** A B2B shop with a large admin back office, background jobs, emails, file uploads and Stripe. There is one team and
  no mobile app in v1.
- **Decision:** One Laravel 13 application (PHP ≥ 8.3) started from the official React starter kit: Inertia v3, React,
  TypeScript, Tailwind, and Fortify for authentication.
- **Alternatives:** Next.js full-stack (one language, but the queues, mail, storage and admin need more assembly);
  Laravel API + Next.js (more flexible for a future mobile app, but two deployables and twice the auth and validation work).
- **Consequences:** Fast delivery and a single deploy. Server-side routing and validation. If a mobile app is needed later, a
  Sanctum API is added on top of the same Actions (Phase 2).

### ADR-002 — US market exactly as designed

- **Status:** Accepted.
- **Decision:** USD only, English UI, US states, EIN + state resale certificate, Stripe card + Zelle + business check, sales tax
  only when a certificate is missing or expired.
- **Consequences:** No i18n or RTL work in v1. Tax handling needs input from an accountant (Q-13).

### ADR-003 — Project documentation in English

- **Status:** Accepted.
- **Decision:** Everything in `docs/` is written in English, matching the code, the UI copy and the design.

### ADR-004 — All 8 color directions ship as switchable themes

- **Status:** Accepted.
- **Decision:** The 8 palettes become token sets (CSS variables). The super admin picks one in **Admin → Appearance** (a
  screen added beyond the design). The default is *Category pastels*. Themes apply to the buyer storefront only; admin keeps its
  fixed neutral skin.
- **Consequences:** Components must never hard-code colors. A contrast test guards all 8 palettes. Visual regression
  baselines are taken in the default palette, plus a Home snapshot per palette.

### ADR-005 — Money as integer cents; per-unit rounding

- **Status:** Accepted.
- **Decision:** All amounts are stored and computed as integer cents. Discounted unit prices are rounded half-up **before**
  multiplying by quantity (this matches the design: $0.83 at 20% → $0.66).
- **Consequences:** No float errors. A line total is always unit × quantity, so buyers can check it.

### ADR-006 — Offers never combine; the best one wins; mixed cartons excluded

- **Status:** Accepted (the design states "Offers do not combine").
- **Decision:** Per line, only the eligible offer with the largest saving applies. Mixed cartons have their own price and take
  no offers.

### ADR-007 — One admin area for admin and super admin

- **Status:** Accepted (deviation from the design, which draws two separate sidebars).
- **Decision:** A single `/admin` layout with an *Operations* group and a *Store content* group; the second is visible only to
  super admins.
- **Why:** The owner does both jobs. Two shells would duplicate navigation and force switching between them.

### ADR-008 — Card checkout creates the order first, then the PaymentIntent

- **Status:** Accepted.
- **Decision:** `PlaceOrder` reserves stock and creates the order (`awaiting_payment`, payment `processing`), then Cashier
  `pay()` creates a PaymentIntent with the order id in its metadata. The Stripe webhook marks it paid. Unconfirmed card orders
  are cancelled after 60 minutes.
- **Why:** Stock is protected while the buyer pays. The webhook is the single source of truth for payment success.

### ADR-009 — MySQL 8

- **Status:** Proposed. PostgreSQL is equally acceptable, so this can be revisited at M0.

### ADR-010 — Prices are gated on the server

- **Status:** Accepted.
- **Decision:** Guests and unapproved buyers never receive price numbers in any response. The blur is only visual.

### ADR-011 — Standard Vite 8 instead of vite-plus

- **Status:** Accepted (December 2026, during the build).
- **Context:** The current React starter kit ships `vite-plus` (bundler, linter and formatter in one native binary). Windows
  Smart App Control on the development machine blocks that unsigned binary, so `npm run build` failed.
- **Decision:** Use standard `vite@8` with the same plugins (Laravel, Inertia, React, Tailwind, Wayfinder). Formatting uses
  Prettier and PHP style uses Pint.
- **Consequences:** None at runtime. Re-evaluate vite-plus when its binary is signed.

### ADR-012 — PHPUnit instead of Pest

- **Status:** Accepted.
- **Decision:** Keep the starter kit default (PHPUnit 12). The test plan in [09](09-testing-strategy.md) is unchanged; only the
  runner differs.

### ADR-013 — Product presenters instead of API Resources

- **Status:** Accepted.
- **Decision:** `App\Http\Presenters\ProductPresenter` builds product props as plain arrays and adds price fields only for
  viewers who may see them. One class covers cards, detail pages and Sales cards, which is simpler than three Resources.

### ADR-014 — SQLite and database queues for local development

- **Status:** Accepted for local only.
- **Decision:** Local development uses SQLite, the database queue and the database cache because MySQL and Redis are not
  installed on the development machine. Production follows [03](03-architecture.md): MySQL 8 and Redis/Horizon.
  All queries were written to run on both (for example order numbers use `SUBSTR(number, 4) + 0`).

### ADR-015 — Placeholder prices seeded as illustrative values

- **Status:** Accepted until Q-05/Q-06 are answered.
- **Decision:** The demo seeder needs real numbers, so placeholders become illustrative values: piece $2.00, display $24.00,
  MX488 carton $1,440, bead cartons 144 packs at 10% below the pack price, Afnan bottle $24.50, Kayali bottle $48.00, cartons
  of 24 bottles, demo item numbers `QX-PF01`, `EM-BLO12`, `AF-9PM-100`, `KY-YBM81-100`. Replace them in Super admin →
  Products before launch.

---

## Part B — Open questions

Placeholders from the design are kept **as is** in the docs and seed data until answered. "Assumed" is what the plan does
until the owner decides.

### B1. Values from the design placeholders

| ID | Question | Where it appears | Assumed for now |
|---|---|---|---|
| Q-01 | Minimum order amount | Top bar, hero, cart, product chips: `[$250]` | $250 |
| Q-02 | Free shipping threshold | Top bar, cart, checkout: `[$500]` | $500 |
| Q-03 | Ground and Express rates | Checkout, settings: `[$25.00]`, `[$45.00]` | $25 / $45 |
| Q-04 | Approval time promise | Home, apply: `[1 business day]` | 1 business day |
| Q-05 | Real wholesale prices | `[$2.00]` piece, `[$24.00]` display, `[$20.40]`, `[$48.00]` mixed carton, `[$1,440.00]` / `[$1,296.00]` MX488 carton, `[$0.00]` perfume bottle and carton prices, `[$0.00]` bead cartons | Seed the placeholders; the owner enters real prices |
| Q-06 | Pack and carton contents | `[qty]` packs per bead carton, `[qty]` boxed bottles per perfume carton, `[pcs]` beads per pack, "Display of `[12]`" (SH188-02, QIAO XI) | — |
| Q-07 | Missing item numbers and barcodes | `[Item no.]` for Afnan, Kayali, emilie, QIAO XI; `[UPC]` | — |
| Q-08 | Business identity | `[Company legal name]`, `[Company mailing address]`, support email and phone, `[payments@lumiere-wholesale.example]` Zelle handle and display name, `[bank account name]` for Stripe payouts | — |
| Q-09 | Warehouse | `[Warehouse district, city]`, `[Warehouse city, state]` (ships from), warehouse time zone, pickup hours | — |
| Q-10 | Order number start | `LW-10482` in the design | Sequence starts at 10000 |

### B2. Business rules to confirm

| ID | Question | Assumed for now |
|---|---|---|
| Q-11 | Mixed carton colors: does the buyer pick a color for each block, or does the warehouse pack assorted colors? | Buyer picks per block, defaulting to the in-stock color with the most stock |
| Q-12 | Mixed carton "sum of piece prices": is the per-piece price the **carton-tier** price ("carton price on every piece") or the single-piece price? | Carton-tier per piece (fallback: display, then single) |
| Q-13 | Sales tax: which states have nexus, which rates, is shipping taxable, and should Stripe Tax be used from day one? | Manual state rate table; merchandise only; charge only without a current certificate |
| Q-14 | When a Zelle/check hold expires: auto-cancel, or let an admin decide? | Admin decides (the order is flagged *Hold expired*) |
| Q-15 | Cart scope: one cart per user, or one shared cart per store? | Per user |
| Q-16 | "Certificate expiring" window and reminder timing | Status at 60 days; email at 30 days |
| Q-17 | Should an expired certificate put the account **on hold** automatically, or only charge tax? | Only charge tax; hold stays manual |
| Q-18 | Are online-only shops accepted? (the design shows one declined) | Declined by policy; the admin decides case by case |
| Q-19 | Business types list (Apply shows 5; admin shows more: nail salon, braiding salon, boutique, convenience store, online only) | Union of both lists |
| Q-20 | States offered in Apply (the design shows 5 examples) | All 50 states + DC |
| Q-21 | Order steps and minimums per product (beads step by 6 or 12 in the cart) | Set per selling unit by the super admin; default 1 |
| Q-22 | Best sellers definition | Distinct companies reordering in the previous month, ties broken by units sold |
| Q-23 | Can buyer team members see every order of their store and place orders? | Yes, both |
| Q-24 | Can staff place orders on behalf of a store (phone orders)? | Not in v1 |
| Q-25 | Perfume shipping: any states excluded, or hazmat surcharges? | Ground only, no surcharge |
| Q-26 | Returns policy text ("Damaged items replaced within 14 days"; perfume "Sealed boxes only") | Use the design text; legal pages to be written by the business |
| Q-27 | Cancelling a paid card order: refund in Stripe manually, or from the admin? | Manually in Stripe (as the design states); the admin records it |

### B3. Infrastructure and vendors

| ID | Question | Options |
|---|---|---|
| Q-28 | Hosting | Laravel Cloud · Forge + VPS + managed MySQL/Redis |
| Q-29 | Transactional email provider | Postmark · Amazon SES |
| Q-30 | Error tracking | Sentry · Flare |
| Q-31 | Domain, final logo/wordmark, favicon, email sender name | — |
| Q-32 | Product photography: confirm the rights to the images used in the design (brand photos for Afnan, Kayali and others) | — |
| Q-33 | Stripe account owner and payout bank; does the business already have one? | — |

When a question is answered, write the answer here (with the date), update the affected document, and remove the
`[placeholder]` from settings and seed data.
