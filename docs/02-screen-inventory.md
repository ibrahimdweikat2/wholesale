# 02 — Screen Inventory

This file maps every artboard in the [design canvas](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG) to a route, a
React page component, its access rule, the data (props) it needs, and its interactions. Mobile artboards do **not** become separate pages.
They are the responsive layout of the same route (see §6).

Conventions:

- Page components live in `frontend/src/pages/…`; `frontend/src/router.tsx` maps each route to its page and to the thunk that loads its data from `GET /api/<same path>`.
- "Access" refers to the guards and policies in [06-routes-and-endpoints.md](06-routes-and-endpoints.md).
- `price?` means the prop is **left out** of the response unless the viewer is an approved buyer or staff.

## 1. Home page (canvas page "Home")

| Artboard | Route | Page component | Access |
|---|---|---|---|
| [Main](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Main) | `GET /` | `storefront/home` | public |
| [Palettes](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Palettes) | — (reference for themes; becomes the preview in Super admin → Appearance) | `admin/appearance` | super admin |
| [HomeMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-HomeMobile) | `GET /` (responsive) | `storefront/home` | public |

**Home props:** `topBar` (shared), `theme` (shared), `ways[]` (static copy), `categories[]` (home tiles: name,
cover, tile color, summary), `bestSellers{top, rest[]}` (rank, product card, `reorderCount`), `newProducts[]`
(product card with `units[]` and `price?`),
`recentOrders[]` (signed-in buyer only), `brandStrip[]`.

**Interactions:**
- Toggle the unit on a card (piece ↔ display/carton). This is client-side; the prices for both units come in the props.
- Add to the cart with a stepper (`POST /cart/lines`).
- Quick order: textarea or CSV (`POST /cart/quick-order`).
- Reorder (`POST /account/orders/{order}/reorder`).
- Sign in.

## 2. Buyer flow (canvas page "Buyer flow")

| Artboard | Route | Page component | Access | Props | Key interactions |
|---|---|---|---|---|---|
| [Apply](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Apply) | `GET /apply`, `POST /apply` | `auth/apply` | guest | `businessTypes[]`, `states[]`, `approvalSla` | Submit, then the in-page confirmation state |
| [SignIn](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SignIn) | `GET /login` (Fortify) | `auth/login` | guest | — | Remember me, forgot password (`auth/forgot-password`, `auth/reset-password` from the starter kit, restyled) |
| [Sales](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Sales) | `GET /sales` | `storefront/sales` | public | `headlineOffers[]`, `kinds[]` with counts, `items[]` (offer card: badge, endsAt, `price?{now, was}`, unit) | Filter by offer kind (query `?kind=`), add/stepper |
| [Catalog](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Catalog) | `GET /catalog/{category?}` | `storefront/catalog` | public | `categories[]` with counts, `filters{brands[], soldAs[], beadSizes[], colors[]}`, `products` (paginated), `sort`, `query` | Tabs, sort, filters, search (`?q=`), infinite scroll or pagination, add/stepper |
| [Product](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Product) | `GET /products/{product:slug}` | `storefront/product` | public | `product{gallery[], brand, itemNumber, description, attributes, badges[]}`, `units[]` (`price?`, `wasPrice?`, step, min), `variants[]` (name, hex, stockState), `activeOffer?`, `infoChips[]`, `tabs{details[], packaging[], shipping[]}`, `related[]` | Gallery, unit radio, per-color steppers, live total, "Add to order" (`POST /cart/lines` with a variant breakdown) |
| [ProductPerfume](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductPerfume) | same route | `storefront/product` (perfume layout variant) | public | as above + `scentNotes[]`, `isGroundOnly` | Gallery prev/next + counter, single-quantity stepper (no colors) |
| [ProductKayali](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductKayali) | same route | `storefront/product` | public | as perfume (descriptive notes: "Juicy and bright", …) | as perfume |
| [Cart](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Cart) | `GET /cart` | `cart/show` | approved buyer | `lines[]` (each with unit, step, `each`, `was`, `deal`, `hint`, `total`), `summary{subtotal, savings, shipping, tax, total, minimum, freeShippingAt, progress}` | Step quantity (`PATCH /cart/lines/{line}`), remove (`DELETE`) |
| [Checkout](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Checkout) | `GET /checkout`, `POST /checkout` | `checkout/show` | approved buyer, cart ≥ minimum | `addresses[]`, `deliveryOptions[]`, `paymentMethods[]` (enabled only, with Zelle/check payee text), `review{lines[], summary}`, `stripe{publishableKey}` | Pick address/delivery/payment; card flow: `POST /checkout/payment-intent` → Stripe Payment Element confirm → place order; Zelle/check: place order |
| Checkout — confirmation | `GET /orders/{order}/placed` | `checkout/confirmation` | owner of order | `order{number, total, method, holdUntil?}`, `timeline[]`, `payInstructions?` | Links to My orders and the catalog |
| [Account](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Account) | `GET /account/orders` | `account/orders/index` | buyer (any status) | `statusCards{account, awaitingPayment, onTheWay, certificate}`, `filters[]` with counts, `orders` (paginated) | Filter (`?status=`), "How to pay" (opens the order), Reorder |

### Buyer pages implied by the design but not drawn

These are built with the same layout and components as *Account*. They are linked from the account side nav.

| Page | Route | Page component | Notes |
|---|---|---|---|
| Order detail | `GET /account/orders/{order}` | `account/orders/show` | Lines, totals, timeline, payment instructions if awaiting, tracking |
| Addresses | `/account/addresses` | `account/addresses` | CRUD; one default |
| Business documents | `/account/documents` | `account/documents` | Upload a new resale certificate, see expiry and review status |
| Team members | `/account/team` | `account/team` | Owner invites or removes members |
| Application status | `GET /account` when pending | `account/pending` | Shows the Submitted → Verifying → Approved steps; lets the buyer upload a requested document |
| Saved lists | `/account/lists` | — | **Phase 2** |

## 3. Admin (canvas page "Admin")

Every admin page shares `layouts/admin-layout` (dark sidebar, nav counters from shared props:
`orders.open`, `applications.pending`, `payments.toConfirm`).

| Artboard | Route | Page component | Access | Props | Key interactions |
|---|---|---|---|---|---|
| [Admin](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Admin) | `GET /admin` | `admin/overview` | admin, super admin | `sales[]` *(added)* (`label`, `amount`, `orders`, `change{percent, against}` of today, this month, last month, this year), `stats{ordersToday, orderedToday, waitingAmount, waitingCount, pendingApps, oldestAppDays, toPack}`, `apps[]` (latest 4), `paymentsToConfirm[]`, `packingQueue[]` | Approve/decline inline, mark paid inline, advance packing step |
| [AdminOrders](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminOrders) | `GET /admin/orders`, `GET /admin/orders/{order}` | `admin/orders/index` (detail panel via partial reload `only: ['selected']`) | admin, packing-only | `filters[]` with counts, `orders` (paginated), `selected{…lines, address, steps, nextAction}` | Search, filter, select a row, next step (`POST /admin/orders/{order}/transition`), tracking input, packing slip PDF (`GET /admin/orders/{order}/packing-slip`) |
| [AdminApplications](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminApplications) | `GET /admin/applications` | `admin/applications/index` | admin | `tabs[]` with counts, `applications[]`, `selected{contact, ein, address, website, certificate{url (signed, 5 min), expiresAt}, checklist}` | Approve / Ask for a document / Decline (`POST /admin/applications/{application}/{approve\|request-document\|decline}`) |
| [AdminPayments](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminPayments) | `GET /admin/payments` | `admin/payments/index` | admin | `stats{toConfirmAmount, toConfirmCount, zelleWaiting, checksInProgress, cardThisWeek}`, `tabs[]`, `open[]`, `confirmed[]`, `card[]` | Enter reference, mark paid / mark received / mark cleared (`POST /admin/payments/{payment}/advance`) |
| [AdminCustomers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminCustomers) | `GET /admin/customers`, `GET /admin/customers/{company}` | `admin/customers/index` | admin | `filters[]`, `customers` (paginated, with orders count, spent, last order), `selected{…, note, certificate}` | Search, filter, hold/reactivate (`POST /admin/customers/{company}/hold\|reactivate`), save private note |
| [AdminSettings](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminSettings) | `GET/PUT /admin/settings` | `admin/settings` | admin (super admin role: super admin only) | `settings{store, orderRules, payments, tax, alerts}`, `team[]` | Anchored sections, switches, save; invite a team member (`POST /admin/team/invitations`) |

## 4. Super admin (canvas page "Super admin")

The design draws a separate "SUPER ADMIN" sidebar. In the build, **one admin layout** shows two nav groups:
*Operations* (admin pages) and *Store content* (the pages below). Admins and super admins see both, but *Visitors*, *Backups* and *Appearance* are for super admins only; packing-only staff see only Orders.

| Artboard | Route | Page component | Props | Key interactions |
|---|---|---|---|---|
| [SuperProducts](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperProducts) | `GET /admin/products/create`, `POST /admin/products`; `GET /admin/products/{product}/edit`, `PUT …` | `admin/products/form` | `brands[]`, `categories[]`, `product?`, `recent[]` | Photo upload/reorder/remove, unit switches with contents and price, variant chips, stock, switches, Publish / Save as draft, live card preview |
| Products list *(not drawn)* | `GET /admin/products` | `admin/products/index` | `products` (paginated, search, status filter, low-stock flag) | Edit, archive, duplicate |
| [SuperCategories](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperCategories) | `GET/POST /admin/categories`, `PUT/DELETE /admin/categories/{category}` | `admin/categories` | `categories[]` (with product counts), `tileColors[]`, `coverChoices[]` | Add or edit, parent select, tile color, cover photo, switches, live home-tiles preview, reorder |
| [SuperBrands](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperBrands) | `GET/POST /admin/brands`, `PUT/DELETE /admin/brands/{brand}` | `admin/brands` | `brands[]` (with product counts) | Logo upload, fields, strip switch, live strip preview |
| [SuperOffers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperOffers) | `GET/POST /admin/offers`, `PUT /admin/offers/{offer}`, `POST /admin/offers/{offer}/toggle` | `admin/offers` | `offers[]` (with computed status), `targets{products[], categories[], brands[]}` | Type pills, target pickers, unit scope, dates, switches, live sales-card preview, pause/resume |
| [SuperAnnouncement](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperAnnouncement) | `GET /admin/top-bar`, `POST /admin/top-bar` | `admin/top-bar` | `current`, `history[]`, `colors[]` | Text length hints, link, color, show switches, "Use again", desktop and phone previews, publish |
| **Appearance** *(added)* | `GET/PUT /admin/appearance` | `admin/appearance` | `palettes[]` (9 token sets), `current` | Pick a palette; the preview grid looks like the *Palettes* artboard; save, which busts the theme cache |
| **Visitors** *(added)* | `GET /admin/visitors` | `admin/visitors` | `today`, `months[]` (newest first, at most 12), `since`, `timezone` | Read only: three numbers and a table with a bar per month (no bars on a phone) |
| **Backups** *(added)* | `GET /admin/backups` | `admin/backups` | `available`, `status`, `last`, `overdue`, `backups[]` (newest first), `timezone` | Back up now; download the database or the files after the password. Reloads every 3 s while a backup runs |

## 5. Shared UI (every buyer page)

From `GET /api/session` (`App\Support\SessionPayload`, kept in the `session` Redux slice):

- `auth.user` (name, role, company {name, status})
- `can` (abilities: `seePrices`, `order`, `admin`, `superAdmin`)
- `cart.count` (number of lines, used by the "Order (n)" pill)
- `topBar` (text, mobile text, link, color; whether it shows on this page)
- `theme` (palette tokens)
- `flash`
- `settings.public` (minimum order, free shipping threshold, approval SLA, accepted payment methods)

## 6. Mobile artboards (canvas page "Buyer flow — mobile")

Every mobile artboard is the 390 px layout of the route above. Build them with responsive Tailwind classes, not separate
components. Mobile-specific patterns seen in the design:

| Artboard | Route | Mobile specifics |
|---|---|---|
| [HomeMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-HomeMobile) | `/` | Navigation bar pinned to the bottom, replacing the artboard's "Open menu" (ADR-030); header is logo and search; compact top bar text (`text_mobile`); sections stack |
| [CatalogMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CatalogMobile) | `/catalog` | Filters in a collapsible panel; 2-column card grid; "Your order" pill with count |
| [ProductMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductMobile) | `/products/{slug}` | Gallery on top, color grid in one column, add button and total stay together |
| [ProductPerfumeMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductPerfumeMobile) | `/products/{slug}` | Same as the perfume desktop layout, stacked |
| [ProductKayaliMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductKayaliMobile) | `/products/{slug}` | Same |
| [SalesMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SalesMobile) | `/sales` | Kind tabs scroll horizontally; one card per row |
| [CartMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CartMobile) | `/cart` | Lines become cards (no table header); summary below the lines |
| [CheckoutMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-CheckoutMobile) | `/checkout` | Steps stack; payment options in one column; order review after the steps |
| [AccountMobile](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AccountMobile) | `/account/orders` | Orders as cards; account nav as a list at the bottom (`<nav aria-label="Account">`) |

Admin screens are designed desktop-first. They must stay usable on tablets: the sidebar wraps above the content and tables
scroll horizontally inside their card, as the admin artboards' `min-width` tables already show.

## 7. Coverage check

All 33 artboards in `canvas.json` are mapped above:
Main, Palettes, HomeMobile, Apply, SignIn, Sales, Catalog, Product, ProductPerfume, ProductKayali, Cart, Checkout,
Account, CatalogMobile, ProductMobile, ProductPerfumeMobile, ProductKayaliMobile, SalesMobile, CartMobile,
CheckoutMobile, AccountMobile, Admin, AdminOrders, AdminApplications, AdminPayments, AdminCustomers,
AdminSettings, SuperProducts, SuperCategories, SuperBrands, SuperOffers, SuperAnnouncement.
Added: Appearance, Visitors, Backups, Products list, the account sub-pages, order detail and the checkout confirmation route.
