# 10 — Decisions and Open Questions

## Part A — Decision records

Each record is short: what we decided, why, and what it costs. New decisions get the next number. A decision that is replaced
gets the status *Superseded by ADR-xxx*.

### ADR-001 — Laravel 13 + Inertia v3 + React/TypeScript monolith

- **Status:** Superseded by ADR-016 (December 2026). Was: accepted (chosen by the project owner).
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
- **Consequences:** Components must never hard-code colors. A contrast test guards all palettes. Visual regression
  baselines are taken in the default palette, plus a Home snapshot per palette.

### ADR-005 — Money as integer cents; per-unit rounding

- **Status:** Accepted.
- **Decision:** All amounts are stored and computed as integer cents. Discounted unit prices are rounded half-up **before**
  multiplying by quantity (this matches the design: $0.83 at 20% → $0.66).
- **Consequences:** No float errors. A line total is always unit × quantity, so buyers can check it.

### ADR-006 — Offers never combine; the best one wins

- **Status:** Accepted (the design states "Offers do not combine").
- **Decision:** Per line, only the eligible offer with the largest saving applies.

### ADR-007 — One admin area for admin and super admin

- **Status:** Accepted (deviation from the design, which draws two separate sidebars).
- **Decision:** A single `/admin` layout with an *Operations* group and a *Store content* group; the second was visible only to
  super admins until ADR-024.
- **Why:** The owner does both jobs. Two shells would duplicate navigation and force switching between them.

### ADR-008 — Card checkout creates the order first, then the PaymentIntent

- **Status:** Accepted.
- **Decision:** `PlaceOrder` reserves stock and creates the order (`awaiting_payment`, payment `processing`), then Cashier
  `pay()` creates a PaymentIntent with the order id in its metadata. The Stripe webhook marks it paid. Unconfirmed card orders
  are cancelled after 60 minutes.
- **Why:** Stock is protected while the buyer pays. The webhook is the single source of truth for payment success.
- **Refined by:** ADR-021.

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

### ADR-016 — Separate React SPA and Laravel JSON API (replaces ADR-001)

- **Status:** Accepted (December 2026, chosen by the project owner). Replaces ADR-001 and the Inertia parts of ADR-011.
- **Context:** The owner wants the frontend and the backend as two apps: React on its own, Laravel as an API, with Redux
  Toolkit thunks (`createAsyncThunk`) for every API call and CORS set up between the two origins.
- **Decision:**
  - `backend/`: Laravel 13 serves JSON only under `/api`. Sanctum **SPA authentication** (session cookie + CSRF), Fortify
    headless under `/api/auth`. CORS allows the React origin with credentials (`config/cors.php`).
  - `frontend/`: Vite 8 + React 19 + React Router + Redux Toolkit + axios. One API function per call
    (`features/<area>/<area>Api.ts`), one thunk per function (`<area>Thunks.ts`). Screen data lives in the `screens`
    slice, the shared data (user, permissions, cart badge, theme) in the `session` slice.
  - Converted in one step (no period with both versions).
- **Consequences:**
  - Two apps to run and deploy. Both must share a site: `localhost` for both in development (never `127.0.0.1`),
    `shop.com` + `api.shop.com` with `SESSION_DOMAIN=.shop.com` in production.
  - Storefront pages are rendered in the browser only (no SSR). SSR was configured for Inertia but never ran.
  - A future mobile app can use Sanctum API tokens on the same endpoints (`User` has `HasApiTokens`).
  - The JSON of each endpoint is the old Inertia page props, so the pages and presenters are unchanged.

### ADR-017 — The platform is called AMANA

- **Status:** Accepted (December 2026, chosen by the project owner).
- **Decision:** The name is **AMANA**, with the owner's "AMANA Trading & Wholesale" logo (replaced in ADR-023). It
  replaces the design's working name, "Lumière Wholesale", on every screen, in emails and on the packing slip.
- **Consequences:** The design canvas still shows the old name. Order numbers start with `AW-` (decided December 24, 2026; older ones keep `LW-`), and the demo accounts keep
  `@lumiere.test`. Code names that nobody sees (`--lw-*` variables, `components/lw`) are unchanged.

### ADR-018 — No mixed cartons; hair beads by the dozen

- **Status:** Accepted (December 2026, chosen by the project owner). Replaces the mixed carton parts of the design.
- **Decision:**
  - Mixed cartons are removed everywhere: builder, rules screen, cart, pricing, settings, filters, badges and theme colors.
  - Hair beads are sold by the dozen only, 12 packs per color ([05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads)). The rule is a
    category switch, so new bead products follow it without extra setup.
- **Consequences:**
  - Orders placed before keep their mixed carton lines (`order_lines.kind = mixed`), so their totals, packing slips and stock
    stay right. Reordering them skips those lines with a note.
  - Bead carton units stay in the database, turned off.
  - The design canvas still shows mixed cartons and beads in steps of 6.

### ADR-019 — Lip gloss and lip oil by the dozen too

- **Status:** Accepted (December 2026, chosen by the project owner). Extends ADR-018.
- **Decision:** Lip gloss and lip oil follow the hair beads rule: 12 pieces at a time, no displays and no cartons. "Buy X, get 1 free"
  counts dozens on these products. How they are priced changed in ADR-020.
- **Consequences:**
  - A display was 12 pieces at the same price per piece, so carts and offers on displays moved to dozens at the same value.
  - Carton offers on these products were paused. The Sales page only advertises offers at least one product can use.
  - Perfume is the only category sold by the single unit and the carton. The display unit stays available in the product form.
  - The design canvas still shows displays and cartons of lip gloss.

### ADR-020 — Lip products have one price for the dozen

- **Status:** Accepted (December 2026, chosen by the project owner). Refines ADR-019.
- **Decision:** For lip gloss and lip oil the dozen is the thing sold: one price covers its 12 pieces, and + adds one whole dozen.
  Hair beads stay priced per pack and go up 12 packs of a color at a time.
- **Consequences:** `categories.dozen_only` became `categories.dozen_mode` (`off`, `whole`, `each`). Prices were converted
  ($2.00 a piece → $24.00 a dozen), so nothing costs more or less than before.

### ADR-021 — Stripe's own record decides whether a card order is paid

- **Status:** Accepted (December 2026). Refines ADR-008.
- **Decision:** Nothing in the app marks a card order paid from what a browser or a webhook body says. `CardPayments` reads the
  PaymentIntent from Stripe and records it. The app creates the PaymentIntent itself (not with Cashier's `pay()`), to allow cards only
  and to send an idempotency key.
- **Why:** A late, lost, repeated or forged webhook cannot leave a paid order unpaid, or an unpaid one paid. It also does not matter
  which API version the Stripe account uses for events.
- **Consequences:**
  - An order is cancelled only after its PaymentIntent is closed in Stripe.
  - PaymentIntents were kept instead of Checkout Sessions, because the app already works out totals, tax, shipping and stock.
  - To accept bank payments (ACH) later, the 60-minute limit must first change for payments that take days to clear.

### ADR-022 — Checks are paid with a photo

- **Status:** Accepted (December 2026, chosen by the project owner). Differs from the design, which asks for the check by mail.
- **Decision:** Choosing *Check* at checkout asks for a photo of the check, and the order cannot be placed without it. There is no
  mailing address and no memo. Orders still ship only after an admin marks the check deposited and then cleared.
- **Consequences:**
  - The `mailed` status and the "Mail checks to" setting are gone. Open check orders moved to `waiting` and can add a photo.
  - The photo shows a bank account number, so packing-only staff cannot open it.
  - How the photo is turned into a deposit depends on the owner's bank; the app only records the steps.

### ADR-023 — The A&W logo, and a theme made for it

- **Status:** Accepted (December 2026, chosen by the project owner). Replaces the logo of ADR-017 and adds to ADR-004.
- **Decision:** The logo is the owner's purple and gold A&W artwork ([07 §1.1](07-design-system.md#11-logo)). A ninth palette,
  *Royal purple and gold*, takes its colors from it. The super admin turns it on in **Admin → Appearance** like any other.
- **Consequences:**
  - The logo is an image, not SVG: its gold is a gradient. Dark surfaces use a second file with a brighter purple and a gold tagline.
  - The *Ink* top bar now takes the dark color of the active theme, as the Appearance preview always showed, instead of `#111111`.

### ADR-024 — Admins have the super admin's permissions, except appearance

- **Status:** Accepted (18 December 2026, asked for by the project owner). Changes ADR-007.
- **Decision:** A full admin can do what only the super admin could: products, categories, brands, offers, the home top bar,
  and inviting, changing and removing team members. Packing-only staff keep fulfilment only.
- **Kept for the super admin:**
  - Appearance (theme), by the owner's choice.
  - Visitors (ADR-029).
  - Backups (ADR-031).
  - Giving the super admin role, and changing or removing a super admin. Otherwise any admin could lock the owner out of the store.

---

### ADR-025 — Fixes from the code review of 2026-12-18

- **Decision:** Four rules were open and are now set as follows. Each can be changed in one place.
  - **Deposited checks** hold their stock for at least 5 business days from the deposit (`OrderWorkflow::CHECK_CLEARING_DAYS`).
  - **A state without a tax rate** blocks the order of a store without a current certificate. Before, it was charged $0.
  - **Stock typed in the product form** is applied as a difference, not as a new total.
  - **Renewed certificates** are reviewed under Customers; accepting one does not lift a hold.
- **Consequences:** The owner must enter the sales tax rates (Q-13) and the real Zelle and check payee before launch. No rates are shipped with
  the code; the 7 in the demo seeder are examples.

---

### ADR-026 — Fixes from the security review of 2026-12-18

- **Decision:** The measures are listed in [03 §9](03-architecture.md#9-security). These are choices that can be changed:
  - **No two-factor sign-in**, asked for by the project owner. Staff accounts rely on a strong password and the sign-in limits.
  - **Only approved stores invite team members.** Before, anybody who filled in the application could send emails in our name.
  - **Limits** are in `AppServiceProvider` and `FortifyServiceProvider`: sign-in, password reset, invitations, certificates.
  - **Exact stock** is shown only to people who see prices.
- **Still visible on purpose:** the application form says when an email already has an account, so a store knows to sign in. It is limited to 5 tries
  an hour.
- **Consequences:** A real server needs the settings in [03 §10.1](03-architecture.md#101-settings-of-a-real-server), above all `TRUSTED_PROXIES` when a
  load balancer or CDN stands in front of the API.

### ADR-027 — One Amazon Linux 2023 server, without Docker

- **Status:** Accepted (18 December 2026; AWS Linux without Docker asked for by the project owner). Answers Q-28.
- **Decision:** One EC2 server runs nginx, PHP-FPM 8.4, MariaDB 11.4, the queue worker and the scheduler. The owner clones the repository on
  the server and runs a script from [`deploy/`](../deploy/README.md).
- **Next to another program:** that server already runs one. The setup uses the nginx, PHP (8.3 or newer) and database it finds, adds only files of
  its own, and stops before changing anything when they do not fit.
- **No domain yet:** the site uses names of sslip.io, which contain the address of the server.
- **MariaDB instead of MySQL 8 (ADR-009):** Amazon Linux 2023 has no MySQL server package. All migrations and tests also pass on MariaDB (checked on 10.4).
  RDS MySQL stays possible.
- **No Redis or Horizon yet:** sessions, cache and queue use the database, as in development. One server does not need more.
- **Consequences:** If that server fails, the site is down until it is restored from a backup, so copies must be kept outside it.

### ADR-028 — Stores apply without a resale certificate

- **Status:** Accepted (19 December 2026, asked for by the project owner).
- **Decision:** The application form has no file upload, and an account can be approved without a certificate. A store may add one under Business
  documents at any time. The setting "Require a resale certificate to approve an account" stays, and is off by default; the update also turns it
  off where it was saved as on.
- **Unchanged:** the tax rules (docs/05 §6). Only an accepted certificate makes orders tax-free.
- **Consequences:** Most stores now have no certificate, so they are charged sales tax, and a store in a state without a rate cannot check out. The
  owner has to enter the rates, or turn off "Charge sales tax when a certificate is missing or expired", in Admin → Settings → Tax.

### ADR-029 — Visitors are counted by the API, once a day each

- **Status:** Accepted (19 December 2026, asked for by the project owner).
- **Decision:** The super admin sees the visitors per month. An account counts once a day, a guest once a day per IP address (docs/05 §9). The API counts
  them itself when the React app loads the session.
- **Why not Google Analytics or a similar service:** it cannot apply the owner's rule (accounts first, then addresses), usually needs a cookie notice and
  sends data about customers to another company.
- **Privacy:** the address is stored as a keyed hash only. The table can tell that the same address came back, not which address it was.
- **Staff are left out:** their own work would make up most of the numbers of a new shop.
- **Consequences:** People who share a connection (a shop, a mobile network) are one guest, so the number of guests is a low estimate. There are no numbers
  from before the update. Behind a load balancer or CDN, `TRUSTED_PROXIES` must be set, or all guests count as one.

### ADR-030 — Phones and tablets get a navigation bar at the bottom; menu links get icons

- **Status:** Accepted (21 December 2026, chosen by the project owner from a mock-up).
  Replaces the "Open menu" button of the mobile artboards (docs/02).
- **Decision:** Below 1024 px (phones and tablets) the storefront shows a bar pinned to the bottom of the screen with five tabs, and
  the header is one row: logo and search. From 1024 px up the header is unchanged. The tabs depend on who is signed in:
  - Guest: Home, Catalog, Sales, Apply, Sign in.
  - Buyer: Home, Catalog, Sales, Order (with the number of cart lines; the account page while the store is not approved), Account.
  - Staff: Home, Catalog, Sales, Admin, Account (their profile).
- **Icons:** every link of the header, the account menu and the admin menu has a Lucide icon before its label. They take the text color, so
  they follow the active theme.
- **Not shown:** in checkout (the footer is hidden there too), on the sign-in and apply pages, and in the back office. The admin menu
  has 14 links, too many for a bar, so it keeps its own menu on phones.
- **Consequences:**
  - "Best sellers" is no longer a link on phones; it is a section of the home page. "Sign out" is in the account menu.
  - The page keeps room for the bar under the footer, and toasts are raised above it (`--lw-bottom-nav`, docs/07 §5).
  - `viewport-fit=cover` lets the bar sit above the iPhone home bar; the body keeps clear of the notch in landscape.

### ADR-031 — Backups are made by hand, by the super admin

- **Status:** Accepted (21 December 2026, asked for by the project owner). Replaces the backup of every night.
- **Decision:** The super admin starts a backup on Admin → Backups and can download it after entering the password. Only the backup of the database
  before each update of the site is still made by itself, because it protects the update.
- **The site gets no root rights:** it writes a request file, `amana-backup.path` starts `amana backup` as root, and the site may only read the result.
- **Kept by number, not by age:** the 5 newest full backups and the 5 newest of updates. With an age limit the only backup could be deleted.
- **Consequences:** Without a click there is no new backup, and a broken server loses everything since the last one. The page warns after 7 days.
  The copies are on the disk of the site, so they must be downloaded, or `BACKUP_S3` set.

### ADR-032 — Catalog photos become WebP when they are uploaded

- **Status:** Accepted (21 December 2026, asked for by the project owner).
- **Decision:** Product photos, category covers and brand logos are made smaller and saved as one WebP file (docs/03 §7), with GD, which PHP has already.
  One size instead of the three that were planned: simpler, and small enough for this catalog.
- **Consequences:** The original is not kept on the server. Photos from before this change stay as they are until they are uploaded again.

### ADR-033 — The super admin sees the server on a page of the site

- **Status:** Accepted (22 December 2026, asked for by the project owner).
- **Decision:** Admin → Server shows how much of the processor, the memory and the disks is in use, what the server is, which programs use the
  memory, whether nginx, PHP, the database and the queue worker run, and how much room the site's data takes. Super admin only.
- **Read as files, nothing is run:** Linux keeps all of it in `/proc` and `/sys`, which PHP can read as the `amana` user. So the site needs no
  rights to start programs and no extra package, and nothing has to be set up on the server. Processor use is the busy time between two readings
  of `/proc/stat` a quarter of a second apart; memory in use leaves out the cache, as `free` does (MemAvailable).
- **Not a monitoring service:** the page shows the moment it is open, every 5 seconds; it keeps no history and sends no alert. Alerts and history
  stay with CloudWatch or a similar service (docs/08, M7).
- **Consequences:** When the processes of other users cannot be seen (`/proc` mounted with `hidepid`), the services show as unknown instead
  of stopped. Folder sizes are counted again only every 10 minutes, because counting them reads every file. On a Windows development machine
  only the disk is shown.

### ADR-034 — A new design for the whole platform, made for people who rarely use a computer

- **Status:** Accepted (24 December 2026, approved by the project owner on the [new design canvas](https://claude.ai/artifact/H3G32JLBsDdvcaJjiizv5v)). Replaces the look of the first
  canvas for every screen, store and back office. The rules of selling (dozens, minimum, offers, holds) stay.
- **Why:** The owner wants stores to find their way without help. The ideas for the structure come from another wholesale site the owner named; the look, words and code are our own.
- **Decision:**
  - One font made for easy reading (Atkinson Hyperlegible Next), 17 px text and nothing under 15 px, targets of 44 px, wide pages with a clear space on both sides (docs/07 §3).
  - Royal purple and gold is the default color set. Gold is only for offers and for numbers that wait. Store and back office share the same tokens (docs/07).
  - Plain words, numbered steps, one main button per part, and an explanation beside everything that is hard. New pages Help, Brands, Quick order, and "How do I…?" for the team.
    Since 24 December 2026 only the super admin sees "How do I…?" and the other explanations of the back office (chosen by the project owner).
  - The home page shows offer posters and pictures in swipers with circles, chosen by the admin (docs/05 §11). They have no pause button: the owner had it removed on
    24 December 2026. WCAG 2.2.2 asks for a way to stop them, so this is a known gap.
  - The back office starts with a list of what to do now, and its menu follows the work: every day, what you sell, how the store looks, settings.
- **Left out on purpose:** a certificate in the registration (ADR-028), two-factor sign-in, switches for emails to buyers, refunds from the back office (Stripe does them), and fields nobody
  sees any more: tile color, summary and home switch of categories; website, country and text of brands; an offer in the top message; separate text and color of the top message for phones.
  Their columns stay in the database, so nothing is lost.
- **Consequences:** The serif font, the pastel tiles, the dark back office and the brand strip are gone. Color sets still work, but the default changes from Category pastels; a set the owner
  chose before stays. The first canvas is kept as history.

### ADR-035 — Pictures of the categories at the top of the home page

- **Status:** Accepted (24 December 2026, chosen by the project owner from a mock-up of both pages).
- **Why:** The owner wants the first screen to sell with pictures, not with text.
- **Decision:** For visitors, the title, its text, buttons, facts and product photos are gone. In their place are wide advertising pictures of the categories, in a swiper of their own under the
  offer posters. The owner chose two swipers, offers above, over one swiper for both. The title stays in the page for screen readers and search engines. Signed-in
  stores see the same two swipers, under their greeting and an order that waits for payment.
- **The first three pictures** were made for AMANA with its own product photos. The letters are Marcellus and Atkinson Hyperlegible Next (Google Fonts, SIL Open Font License).
- **The same day:** the three product photos above "I want to look first" became one picture in the same style, with most of the products together. It is a file of the website, with a
  setting for an own picture, so it needs no change of the database.
- **Consequences:** `home_pictures` takes the place of `home_photos`; the photos that were chosen for beside the title are deleted by the migration. "Open an account" is in the header, in
  "Everything you need to fill your shelves" and in "How to start buying".

### ADR-036 — Sign-in is closed after 5 wrong passwords, and sessions are encrypted

- **Status:** Accepted (24 December 2026, asked for by the project owner).
- **Why:** The limit was 5 tries a minute per email **and** address. Somebody with many addresses could go on guessing. The screens asked for "8 letters or numbers" while the
  server wanted 12 with signs. "Keep me signed in" was on by itself and lasted 400 days, also for the super admin.
- **Decision:** 5 wrong passwords close the account for 15 minutes, also for the right password. The owner of the account gets an email, at most one a day. The password rules stay
  strong for everybody, and the screens tick them off while typing. Sessions are encrypted in the database. Stores can stay signed in for 30 days, staff never.
- **The weak side:** whoever knows an email can close that account for a while. So a new password from "I forgot my password" opens it at once, `php artisan account:unlock <email>`
  does the same on the server, and people who are signed in already notice nothing.
- **Consequences:** The migration `end_old_sessions` signs everybody out once. Still no two-factor sign-in (ADR-026).

### ADR-037 — The security review: own data in the models, locks before reads, and a log of suspicious activity

- **Status:** Accepted (24 December 2026, asked for by the project owner).
- **Why:** Every page asked itself whose order it shows; one forgotten question would have shown the order of another store. Eight requests at the same moment lost
  products from a cart, made two default addresses, passed the limit of five certificates, and left the shop without a super admin when two of them removed each other.
  Several admin lists asked the database again for every row. Nobody could see that somebody was trying things.
- **Decision:** The models themselves limit a buyer to the rows of their store. MySQL and MariaDB have no row level security, so this is the lowest place there is. Changes
  that count something first take a row lock, before any other read: InnoDB shows a transaction the data as it was at its first read. Suspicious requests go to `audit_logs`
  without what was typed, at the 1st, 10th, 100th… time a day, so an attack cannot fill the table. Settings are not cached any more (see [03 §8](03-architecture.md)).
- **Tests:** `tests/Feature/Security` tries every route as a guest, buyer, packer and admin, sends wrong values to every form, and counts the queries of every screen
  with few and with many rows. In tests a list that loads its rows one by one is an error (`Model::preventLazyLoading`).
- **Not done:** no two-factor sign-in (ADR-026). One database user for the site and its migrations: it only reaches the database `amana`, over the socket of the server.
- **Consequences:** A new model with rows of a store needs `OwnedByCompany` or `OwnedThrough`. After an update of `deploy/server` run `bash deploy/here.sh setup`.

### ADR-038 — A dozen may hold another number, and the owner keeps the list of colors

- **Status:** Accepted (25 December 2026, asked for by the project owner).
- **Why:** 12 was written into the code, but some boxes hold 24. The product form had 15 fixed colors and "Add a color" took the next one of that
  list: to add Pink, the colors before it had to be added and renamed.
- **Decision:** The number of pieces is set per product, one number for each, and lives on its selling unit (`box_qty`, null = 12). The word "dozen" is kept for
  12; other numbers are named ("box of 24"). Units are written by `SellingUnit::boxWord()` and `App\Support\Words`, and the API sends the words and the `lot`
  to the store, which no longer knows the number 12. Colors are a table of the owner's own (`colors`), started with the 15 old ones, the two wood
  colors and every color that products already had. Each has a short code for item numbers (`AW-JELLY-PNK`).
- **Not done:** One product in two box sizes: make two products. Item numbers do not use the color codes by themselves yet.
- **Consequences:** Nothing changes for products, carts and orders until somebody writes another number: null means 12 in all of them. Two
  migrations. A color that leaves the list stays on the products that have it.

### ADR-039 — The smallest order and free shipping have a switch, and there is no smallest order now

- **Status:** Accepted (25 December 2026, asked for by the project owner).
- **Why:** The owner does not want a smallest order of $250 any more, but wants to be able to bring it back, and to do the same with free shipping.
- **Decision:** Two settings, `minimum_enabled` (off by default) and `free_shipping_enabled` (on by default), beside the amounts, which stay when a rule is
  off. `OrderRules` is the only place that reads them. The API sends 0 for a rule that is off, and the store then leaves out every sentence about it.
- **Consequences:** No migration: the site has no smallest order from the moment this is deployed, whatever amount was saved. Free shipping goes on as before.
  Orders that were placed keep their shipping price. The top message and other texts the owner wrote do not change by themselves.

### ADR-040 — Free shipping can belong to a product

- **Status:** Accepted (25 December 2026, asked for by the project owner).
- **Why:** The owner wants to mark some products as free shipping. A store that buys only those pays no shipping and is not asked how to send the order.
- **Decision:** A switch on the product (`ships_free`). `CartSummary` decides for the whole cart: all products ship free, or normal shipping for the order. Such an
  order goes by ground. `PlaceOrder` decides again from the cart, so the choice that a browser sends does not matter.
- **Not done:** Shipping is one price for each order, not for each product, so a mixed cart pays the full normal price. The cart then says "For the products without free
  shipping". Pickup is not offered for an order that ships free.
- **Consequences:** One migration. Orders keep the shipping they were placed with when the switch of a product changes.

### ADR-041 — The numbers of an offer count what stores order at a time

- **Status:** Accepted (25 December 2026, approved by the project owner after a review of the code).
- **Why:** Hair beads have a price per pack but are ordered by the dozen. "$2 off" took $2 off every pack, $24 a dozen, and could make a product free, while the
  store and the offer form spoke of a dozen. "Buy 5, get 1 free" already counted dozens.
- **Decision:** Dollars off, the minimum and "buy X" all count one lot: a dozen or box, a bottle, a carton. An offer never makes a product free.
- **Consequences:** One migration converts saved offers whose products all have the same lot, so their prices stay the same: $1 off a pack becomes $12 off a dozen,
  from 36 becomes from 3. An offer that covers beads and other products at once is left alone, because one number cannot be right for both; look at those by hand.
- **Decided with it:** A card payment that is refunded in full before shipping cancels the order (Q-27), and the store gets an email about every cancelled order.

### ADR-042 — A backup holds the APP_KEY, locked, and one command puts it back

- **Status:** Accepted (26 December 2026, asked for by the project owner).
- **Why:** The EINs of the stores are encrypted with the `APP_KEY`, which was not in a backup. Whoever forgot to copy it could not read them on a new server. The
  written steps to restore also failed with a backup from before an update: the tables of that update were still there, so it could not run again.
- **Decision:** `sudo amana backup-password` saves a password that only root can read. Each full backup then holds the key as `app-key.enc`, locked with it.
  `sudo amana restore` checks the files, saves the data of now, empties the database, puts the backup back, runs the missing updates, and tries whether the
  key opens the EINs (`backup:check-key`). Only when it does not, it asks for the password and takes the key out of the backup.
- **Not done:** The key is never in a backup without a lock: a lost USB drive would then give away the EINs. There is no restore button on the site, because the site
  gets no root rights (ADR-031) and one click would replace all orders.
- **Consequences:** One secret always stays outside the backup, now a password that a person can choose. When it is lost, only the EINs are lost, and the stores
  can give them again. Without the password a backup works as before, and the Backups page says that the key is missing.

## Part B — Open questions

Placeholders from the design are kept **as is** in the docs and seed data until answered. "Assumed" is what the plan does
until the owner decides.

### B1. Values from the design placeholders

| ID | Question | Where it appears | Assumed for now |
|---|---|---|---|
| Q-01 | Minimum order amount (answered: none for now, with a switch, see ADR-039) | Settings, cart: `[$250]` | $250 when it is switched on |
| Q-02 | Free shipping threshold | Top bar, cart, checkout: `[$500]` | $500 |
| Q-03 | Ground and Express rates | Checkout, settings: `[$25.00]`, `[$45.00]` | $25 / $45 |
| Q-04 | Approval time promise | Home, apply: `[1 business day]` | 1 business day |
| Q-05 | Real wholesale prices | `[$2.00]` piece, `[$24.00]` display, `[$20.40]`, `[$1,440.00]` / `[$1,296.00]` MX488 carton, `[$0.00]` perfume bottle and carton prices, `[$0.00]` bead cartons | Seed the placeholders; the owner enters real prices |
| Q-06 | Pack and carton contents | `[qty]` packs per bead carton, `[qty]` boxed bottles per perfume carton, `[pcs]` beads per pack, "Display of `[12]`" (SH188-02, QIAO XI) | — |
| Q-07 | Missing item numbers and barcodes | `[Item no.]` for Afnan, Kayali, emilie, QIAO XI; `[UPC]` | — |
| Q-08 | Business identity | `[Company legal name]`, `[Company mailing address]`, support email and phone, `[payments@amana.example]` Zelle handle and display name, `[bank account name]` for Stripe payouts | — |
| Q-09 | Warehouse | `[Warehouse district, city]`, `[Warehouse city, state]` (ships from), warehouse time zone, pickup hours | — |
| Q-10 | Order number start | `LW-10482` in the design | Sequence starts at 10000 |

### B2. Business rules to confirm

| ID | Question | Assumed for now |
|---|---|---|
| Q-13 | Sales tax: which states have nexus, which rates, is shipping taxable, and should Stripe Tax be used from day one? | Manual state rate table; merchandise only; charge only without a current certificate |
| Q-14 | When a Zelle/check hold expires: auto-cancel, or let an admin decide? | Admin decides (the order is flagged *Hold expired*) |
| Q-15 | Cart scope: one cart per user, or one shared cart per store? | Per user |
| Q-16 | "Certificate expiring" window and reminder timing | Status at 60 days; email at 30 days |
| Q-17 | Should an expired certificate put the account **on hold** automatically, or only charge tax? | Only charge tax; hold stays manual |
| Q-18 | Are online-only shops accepted? (the design shows one declined) | Declined by policy; the admin decides case by case |
| Q-19 | Business types list (Apply shows 5; admin shows more: nail salon, braiding salon, boutique, convenience store, online only) | Union of both lists |
| Q-20 | States offered in Apply (the design shows 5 examples) | All 50 states + DC |
| Q-21 | Order steps and minimums per product (lip products and hair beads: answered, see ADR-018 to ADR-020) | Set per selling unit by the super admin; default 1 |
| Q-22 | Best sellers definition | Distinct companies reordering in the previous month, ties broken by units sold |
| Q-23 | Can buyer team members see every order of their store and place orders? | Yes, both |
| Q-24 | Can staff place orders on behalf of a store (phone orders)? | Not in v1 |
| Q-25 | Perfume shipping: any states excluded, or hazmat surcharges? | Ground only, no surcharge |
| Q-26 | Returns policy text ("Damaged items replaced within 14 days"; perfume "Sealed boxes only") | Use the design text; legal pages to be written by the business |
| Q-27 | Cancelling a paid card order: refund in Stripe manually, or from the admin? | Manually in Stripe. A full refund cancels an order that has not left the warehouse, see ADR-041 |

### B3. Infrastructure and vendors

| ID | Question | Options |
|---|---|---|
| Q-28 | Hosting: answered on 2026-12-18, see ADR-027 | — |
| Q-29 | Transactional email provider | Postmark · Amazon SES |
| Q-30 | Error tracking | Sentry · Flare |
| Q-31 | Domain and email sender address. Name, logo and favicon: answered, see ADR-017 and ADR-023 | — |
| Q-32 | Product photography: confirm the rights to the images used in the design (brand photos for Afnan, Kayali and others) | — |
| Q-33 | Stripe account owner and payout bank; does the business already have one? | — |

When a question is answered, write the answer here (with the date), update the affected document, and remove the
`[placeholder]` from settings and seed data.
