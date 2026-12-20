# 01 — Product Requirements

## 1. Vision

Give independent US beauty supply stores, salons, boutiques and pharmacies one place to restock wholesale cosmetics
fast. They can order exactly the unit that fits their shelf (dozen, bottle or carton), see
wholesale prices only after verification, and pay the way small businesses actually pay (card, Zelle, check).
Give the wholesaler's team a simple back office that turns orders into packed, shipped boxes.

### Goals

- A store can apply, be approved, and place its first order within one business day.
- Reordering a past order takes two clicks.
- Every Zelle and check payment is matched to its order, and none ships unpaid.
- The owner can add a product, launch an offer or change the home top bar without a developer.

### Non-goals (v1)

- Selling to consumers (B2C). The platform is wholesale only, for businesses that resell.
- Markets outside the US, other currencies, or other languages.
- Native mobile apps. The web app is fully responsive, as the mobile artboards show.
- Net 30 / invoice terms (Phase 2, marked so in the *Admin — settings* design).
- Carrier label purchase or rate shopping. Admins type the carrier and tracking number by hand in v1.

## 2. Roles and personas

| Role | Who | Can do |
|---|---|---|
| **Guest** | Visitor, not signed in | Browse home, catalog, product and sales pages. Prices are hidden. Can apply and sign in. |
| **Pending buyer** | Has applied, not approved yet | Sign in, see application status, browse. Prices stay hidden. Cannot order. |
| **Buyer — owner** | Store owner (`[Buyer name] · Owner`) | Everything a buyer can do, plus manage team members, addresses and business documents. |
| **Buyer — member** | Store staff invited by the owner | Browse with prices, build carts, place orders, see the store's orders. |
| **Admin** | Wholesaler staff | Overview, orders, applications, payments, customers, settings, products, categories, brands, offers, the home top bar, and the team (admins and packing-only). |
| **Admin — packing only** | Warehouse lead | Packing queue and order fulfilment steps only (paid → packing → shipped → delivered, tracking, packing slip). |
| **Super admin** | Business owner | Everything an admin can do, plus appearance (theme), the number of visitors and giving, changing or removing the super admin role ([ADR-024](10-decisions-and-open-questions.md)). |

> The design shows team roles in *Admin — settings → Team*: "Super admin", "Admin", "Admin · packing only".

## 3. Features and user stories

Each story links to its artboard. Acceptance criteria (AC) are the testable minimum.

### 3.1 Public storefront

**Home** ([Main](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Main),
[HomeMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-HomeMobile))

- As a guest, I see what the business sells and how to get access, so I can decide to apply.
  - AC: A top bar shows the current announcement (editable by an admin).
  - AC: The hero has "Apply for a wholesale account" and "Sign in to see prices". Highlights: approval time `[1 business day]`, minimum order `[$250]`, and "Pay by card, Zelle or check".
  - AC: "Three ways to order" explains bottle and carton (perfume) and dozen (lip gloss, lip oil, hair beads).
  - AC: The category tiles come from categories flagged *show on home*.
  - AC: "Best sellers this month" shows a #1 feature card plus ranks #2–#6, from the monthly ranking job.
  - AC: "New in the catalog" shows products flagged *new* (30 days after publishing). Products with two selling units get a toggle (bottle ↔ carton). Each card has an add/stepper control.
  - AC: "Reorder in two clicks" lists the signed-in buyer's last orders. "Quick order by SKU" accepts pasted lines or a CSV.
  - AC: A brand marquee lists brands flagged *show in brand strip*, pauses on hover, and respects reduced motion.
  - AC: The apply CTA band and the footer links are present.
- As a guest, I never see real wholesale prices.
  - AC: For guests and unapproved buyers, the server sends **no price values**. The UI shows a blurred placeholder and the note "Prices unlock after you sign in to an approved account."

**Catalog** ([Catalog](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Catalog),
[CatalogMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CatalogMobile))

- As a buyer, I filter and sort the catalog to find what to restock.
  - AC: Category tabs show counts (All products, Perfume, Lip gloss, Lip oil, Hair beads, …).
  - AC: Sort options: Best selling, Newest, Price low→high, Item number.
  - AC: Filters: Brand (with counts), Sold as (only the ways in use: single bottle / dozen / carton), Bead size, Color swatches, In stock only, On sale (with count).
  - AC: Cards show image, a badge (New / Best seller), a deal badge, brand · item number, name, pack text, price and the struck "was" price. Before an item is added the card shows "Add {unit}"; after, a quantity stepper.
  - AC: The search box matches product name, brand and item number (SKU).

**Product page** ([Product](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Product),
[ProductPerfume](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductPerfume),
[ProductKayali](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductKayali) + mobile versions)

- As a buyer, I choose the selling unit and order each color in its own quantity.
  - AC: A gallery with thumbnails (and prev/next with a counter for galleries of 5 or more).
  - AC: A "Sold as" radio group of the product's enabled selling units, each with its price and was-price.
  - AC: **Order by color** grid: every variant has a swatch, its stock state (In stock / Low stock) and a stepper. The total updates live ("N packs · M colors", total price). The note reads "Each color by the dozen" for products sold by the dozen, "Mix any colors" for other packs and "One color per carton" for cartons. Hair beads step by 12 per color ([05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads)).
  - AC: The add button is disabled until at least one color has a quantity ("Pick at least one color"). After adding it reads "Added · update order".
  - AC: A link to the active offer for the product (for example "20% off all hair beads until Dec 31").
  - AC: Info chips: handling time, minimum order, free shipping threshold. Perfume also shows "Ground shipping only".
  - AC: Tabs: Details / Packaging / Shipping, driven by product attributes. Perfume adds a "How it smells" block (top/heart/base or descriptive notes).
  - AC: Related products ("Stock it with" / "More new arrivals").

**Sales** ([Sales](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Sales),
[SalesMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SalesMobile))

- As a buyer, I see every live offer in one place.
  - AC: A hero lists the headline offers (offers flagged *show on Sales page*).
  - AC: Tabs: All offers, Percent off, Buy more get 1 free, Carton deals, each with a count.
  - AC: Each card shows its badge, end date ("Ends Dec 31"), now/was price per unit, and add/stepper.
  - AC: The note "Offers do not combine. Free shipping over `[$500]` still applies."

### 3.2 Accounts

**Apply** ([Apply](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Apply))

- As a store owner, I apply for a wholesale account with my business details.
  - AC: Three fieldsets. *Your store*: store name, business type (beauty supply, retail, salon, pharmacy, online shop), website/Instagram (optional). *Tax ID*: EIN. No file is asked for (ADR-028). *Address and contact*: street, city, state, ZIP, name, email, password.
  - AC: A required attestation: "I buy for resale in my store or salon, and the details above are correct."
  - AC: On submit the confirmation shows Submitted ✓ → Verifying your store → Account approved (next). The account exists in `pending` state and can sign in.
  - AC: Admins receive a "New account application" email if that alert is on.

**Sign in** ([SignIn](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SignIn))

- AC: Email, password, "Keep me signed in", "Forgot password?", and a link to apply. Login is rate limited.

**My account — orders** ([Account](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Account),
[AccountMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AccountMobile))

- As a buyer, I track my orders, see what I owe, and reorder.
  - AC: Status cards: Account (Approved / wholesale pricing on), Awaiting your payment (amount, count, method), On the way (count, ETA), Resale certificate (on file, expiry).
  - AC: Filters: All / Awaiting payment / Processing / Shipped / Delivered, with counts.
  - AC: Table: order #, placed date, item thumbnails + summary, payment method, total, status pill. Actions: "How to pay" for awaiting orders, "Reorder" for others (adds the lines to the cart at today's prices and stock).
  - AC: The account nav has Orders, Saved lists, Addresses, Business documents, Team members and Sign out. *Saved lists* is Phase 2. The other pages are simple CRUD screens built in the same style (they are not drawn in the design).

### 3.3 Ordering

**Cart** ([Cart](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Cart),
[CartMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CartMobile))

- AC: Lines show product, brand · item, color breakdown, sold-as pill, each price, deal pill, stepper (honours the unit's order step), line total and struck regular total. "Remove" is on every line.
  - AC: Buy-N-get-1 lines show a hint ("1 display free · every 6th display is free" / "add 1 more and it is free").
  - AC: The summary card shows a progress bar to the **minimum order**, then to **free shipping**, plus offers savings, subtotal, shipping, sales tax ("Exempt with your resale certificate") and total.
  - AC: "Go to checkout" is enabled only when subtotal ≥ minimum order. Otherwise it reads "Reach the minimum to check out".

**Checkout** ([Checkout](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Checkout),
[CheckoutMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CheckoutMobile))

- AC: Step 1, *Ship to*: pick a saved address or add a new one.
- AC: Step 2, *Delivery*: Ground (3–5 business days, `[$25.00]`, free over `[$500]`), Express (1–2 business days, `[$45.00]`), Pick up at the warehouse (free, ready next business day; only when pickup is enabled). Perfume in the cart forces ground or pickup.
- AC: Step 3, *Payment*: Card (Stripe Payment Element; "Card details are handled by Stripe and never stored on our servers"), Zelle (instructions with the amount and payee), Check (payable to, amount, and a required photo of the check; nothing is mailed). Only the methods enabled in settings appear.
- AC: Optional PO number and warehouse note.
- AC: The order review shows offers, subtotal, shipping, sales tax and total. The button reads "Pay $X and place order" (card) or "Place order" (Zelle/check). It also shows the resale statement.
- AC: The confirmation page has "Order LW-xxxxx placed" and a 4-step timeline. Check orders say that the photo was received. Zelle orders get a **Next step** box with the amount and the order number as memo, plus "We are holding your stock for `[5 business days]`".
- AC: Emails: order confirmation (all methods) and payment instructions (Zelle).
- AC: The buyer can add or replace the check photo on the order page until the check is marked deposited.

**Quick order and reorder** (Home `#reorder`)

- AC: Paste lines such as `MX488, 2 cartons` / `238, 48 pieces`. Each line is parsed to SKU + quantity + unit and validated, and errors are shown per line. Valid lines go to the cart.
- AC: CSV upload with `sku,quantity,unit` columns gets the same validation.
- AC: Reorder copies a past order's lines and skips or flags items that are archived or out of stock.

### 3.4 Admin

**Overview** ([Admin](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Admin))

- AC: **Sales** *(added; not in the design)*: today, this month, last month and this year, each with the number of paid orders. Only confirmed
  money counts: Zelle and checks from the day an admin confirms them. Under each amount: the change in percent from the day, month or year before ([05 §9](05-business-rules.md#9-numbers-rankings-and-helpers)).
- AC: Greeting with the date. Stat cards: Orders today (count + amount ordered, paid or not), Waiting on payment (amount + count of Zelle/check), New applications (count + oldest waiting), To pack (paid, not shipped).
- AC: Inline lists with one-click actions: applications (Approve/Decline), payments to confirm (Mark as paid), packing queue oldest-first (Start packing → Mark shipped).

**Orders** ([AdminOrders](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminOrders))

- AC: Search by order number or store. Status filter pills with counts. A table plus a detail panel: address, delivery method, lines, subtotal, shipping, total, a 5-step progress bar (Placed, Paid, Packed, Shipped, Delivered), a tracking input while packing, the next-step button and "Packing slip" (PDF).

**Applications** ([AdminApplications](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminApplications))

- AC: Tabs: Waiting / Asked for a document / Approved / Declined. The list shows which stores have a certificate on file.
- AC: The detail shows contact, EIN (with name-match note), store address, website/social, and the certificate file (opened via a temporary signed URL) with its expiry.
- AC: A review checklist (EIN matches business name; certificate signed and not expired; address is a store or salon, not a home).
- AC: Actions: **Approve account** (welcome email, prices turn on), **Ask for a document** (email asking for the upload), **Decline** (email with the reason and how to reapply).
- AC: If the setting "Require a resale certificate to approve" is on (it is off by default), Approve is blocked when no valid certificate is on file.

**Payments** ([AdminPayments](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminPayments))

- AC: Stat cards: To confirm (amount + count), Zelle waiting, Checks in progress, Card this week.
- AC: Tabs: To confirm / Confirmed / Card · Stripe.
- AC: Zelle row: memo to look for, a "Zelle confirmation" reference input, **Mark as paid**.
- AC: Check row: photo of the check (opens full size), check number input, stage pill, **Mark deposited** → **Mark cleared**.
- AC: Confirming a payment moves the order to *Paid · to pack*. Card refunds and disputes are handled in the Stripe dashboard (as noted in the design).

**Customers** ([AdminCustomers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminCustomers))

- AC: Search by store name or state. Filters: All / Active / Certificate expiring / On hold.
- AC: Table: store, type, orders, spent, last order, status. Detail: orders, spent, usual payment method, certificate expiry, contact, private note (admins only), **Put on hold / Reactivate**, "See orders".
- AC: An on-hold customer can sign in and browse but cannot place orders.

**Settings** ([AdminSettings](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminSettings))

- AC: Sections: Store; Order rules (minimum, free shipping threshold, ground rate, express rate, stock hold for unpaid Zelle/check, pickup switch); Payments (Stripe card, Zelle with payee details, business check with payable-to; Net 30 shown as *Phase 2*); Tax (require certificate to approve, charge sales tax when the certificate is missing or expired); Team email alerts (new application); Team (invite, roles).
- AC: Values set here drive the cart, checkout, emails and the home top bar defaults.
- AC: An admin does not see that there is a super admin: not in the team or the invitations, and not by name in the history of an order ([ADR-032](10-decisions-and-open-questions.md)).

### 3.5 Store content (admin and super admin)

**Products** ([SuperProducts](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperProducts))

- AC: Photos (the first is the cover, reorderable, removable). Basics: name, item number (unique), brand, category, description.
- AC: How it is sold: enable piece/pack, display box and carton, each with contents and price.
- AC: Colors and variants (name + hex). Stock on hand and low-stock warning level, in dozens for products sold by the dozen. "Show under New in the catalog" (30 days).
- AC: **Publish** or **Save as draft**. A live catalog-card preview and a "Recently added" list.
- AC: Also needed (not drawn): a product list with search/filter and edit/archive, built from the same form.

**Categories** ([SuperCategories](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperCategories))

- AC: Name, parent category (optional), tile color (Mint, Peach, Butter, Sky, Blush, Sage), cover photo, "Show as a tile on the home page", "How its products are sold" (any unit / dozen at one price / 12 at a time). A live home-tiles preview.

**Brands** ([SuperBrands](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperBrands))

- AC: Logo upload (falls back to the initial letter), name, website, made in, about, "Show in the brand strip". A live strip preview.

**Offers** ([SuperOffers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperOffers))

- AC: Name (internal), badge (empty means automatic), type (Percent off / Amount off / Buy more get 1 free / Carton price), value, optional minimum quantity, applies to (products / a category / a brand + picker), selling unit (any/piece/display/carton), start and end dates, show on the Sales page, mention in the home top bar.
- AC: A live Sales-card preview. The list of all offers has status (Active, Scheduled, Paused, Ended) and a pause switch.

**Home top bar** ([SuperAnnouncement](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperAnnouncement))

- AC: Desktop text (warning over 120 chars), phone text (warning over 64 chars), an optional link (Sales / Catalog / Apply) and link text, a color (Ink, Mint, Peach, Butter, Sky, Blush), show switch, "show on every buyer page" switch, earlier messages with "Use again", and desktop and phone previews.

**Appearance — theme** *(added; not in the design)*

- AC: Only the super admin picks one of the 9 color directions (Royal purple and gold, made for the logo; Stone and lime, Ink and rose, Category pastels, Off-white and fuchsia, Clay and cream, Forest and mist, Cobalt and butter, Coral and charcoal), with a preview like the [Palettes](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Palettes) artboard. The choice applies to every buyer-facing page immediately (cached).

**Visitors** *(added; not in the design)*

- AC: Only the super admin sees how many people visit the site: today, this month, last month and a table of the last 12 months, each split into signed-in and guests.
- AC: A person with an account counts once a day, whatever device they use. A guest counts once a day per IP address ([05 §9](05-business-rules.md#9-numbers-rankings-and-helpers)).

## 4. Notifications

### 4.1 Emails

| Trigger | To | Notes |
|---|---|---|
| Application submitted | Buyer + admins (if alert on) | Buyer: "Application received" |
| Document requested | Buyer | Asks for a signed resale certificate upload |
| Application approved | Buyer | Welcome + sign-in link. Prices now visible |
| Application declined | Buyer | Reason + how to apply again |
| Order placed | Buyer | Card: receipt. Zelle/check: payment instructions + hold deadline |
| Payment confirmed (Zelle/check) | Buyer | Moves to packing |
| Stock hold expiring | Buyer + admins | 1 business day before the hold ends (see [05](05-business-rules.md#7-stock-and-holds)) |
| Order shipped | Buyer | Carrier + tracking number |
| Certificate expiring | Buyer + admins | 30 days before expiry (configurable) |
| Team invitation | Invitee | Admin team or buyer team |
| Email address of an account changed | The old address | The new address gets the verification email |

The team gets no emails about new orders or their status ([ADR-031](10-decisions-and-open-questions.md)).

### 4.2 On phones and computers *(added; not in the design)*

| Trigger | To | Notes |
|---|---|---|
| New Zelle or check order | Admins | When it is placed. Opens the order |
| New card order | Admins | Once the card is charged. Opens the order |
| Account application submitted | Admins | Opens the applications |
| Order shipped | Everybody of the store | Carrier and tracking number, when the number is entered. Opens the order. Not for pickup orders |
| New offer, when its switch "Notify buyers" is on | Buyers of approved stores | What they save and on what, once per offer. Opens the Sales page |

- AC: They arrive when the site is closed, on every device where the person turned them on (Profile → Notifications on this device).
- AC: The open back office shows the first three as a message with a sound.
- AC: The super admin and packing-only staff get none ([ADR-030](10-decisions-and-open-questions.md)).
- AC: New orders, payments and applications appear on the open screens of the back office without loading the page again.

## 5. Non-functional requirements

- **Performance:** catalog and product pages load in under 2.5 s LCP on 4G mid-range phones. Product images are served responsive (thumb, card, zoom sizes).
- **Accessibility:** WCAG 2.2 AA. Real buttons, links and labels (the design already uses them), 44 px touch targets, 4.5:1 text contrast, `prefers-reduced-motion` respected.
- **Security:** see [03-architecture.md §9](03-architecture.md#9-security).
- **Reliability:** order placement and payment confirmation are idempotent. Stripe webhooks are retried safely.
- **Auditability:** every admin action that changes money, status or access is logged with actor and timestamp.
- **Responsive:** every buyer screen works at 390 px wide, as drawn in the mobile artboards (hamburger menu, stacked layouts, horizontally scrolling tables inside a box).

## 6. Phase 2 (explicitly later)

- Net 30 payment terms for trusted accounts.
- Saved lists (shopping lists) in the buyer account.
- Automated sales-tax calculation (for example Stripe Tax) instead of a manual state rate table.
- Carrier integrations (labels, live rates, tracking webhooks).
- Downloadable invoices (the footer "Invoices" link) and statements.
- External search engine (Meilisearch) if the catalog outgrows the database driver.
