# 03 — Architecture

## 1. Overview

One Laravel application serves both the buyer storefront and the admin back office through Inertia. There is no separate
SPA and no public REST API in v1. Only a few JSON endpoints exist (cart mutations, quick order, Stripe webhook).

```mermaid
flowchart LR
    B[Browser<br/>React + Inertia] -->|HTTPS| L[Laravel 13 app<br/>web + Inertia]
    L --> DB[(MySQL 8)]
    L --> R[(Redis<br/>cache · sessions · queues)]
    L --> S3P[(S3 public bucket<br/>product images, logos)]
    L --> S3X[(S3 private bucket<br/>resale certificates)]
    L --> ST[Stripe<br/>PaymentIntents]
    ST -->|webhooks| L
    L --> M[Mail provider<br/>Postmark / SES]
    W[Queue workers<br/>Horizon] --> R
    W --> DB
    W --> M
    C[Scheduler] --> W
    CDN[CDN] --> S3P
    B --> CDN
```

## 2. Stack

| Layer | Choice | Notes |
|---|---|---|
| Language/runtime | PHP **≥ 8.3** | Laravel 13 minimum |
| Framework | **Laravel 13** | Started from the official **React starter kit** |
| Auth | **Laravel Fortify** (bundled with the starter kits) | Login, password reset, email verification, rate limiting. Self-registration is replaced by the *Apply* flow |
| Frontend bridge | **Inertia v3** (`@inertiajs/react`) | `useForm`, partial reloads, deferred props, prefetching, infinite scroll |
| UI | **React + TypeScript** | Components in `resources/js/components` |
| Styling | **Tailwind CSS** | Theme colors come from CSS variables (see [07-design-system.md](07-design-system.md)) |
| Build | Vite | Part of the starter kit |
| Database | **MySQL 8** | PostgreSQL works equally well. Money is stored as **integer cents** |
| Cache/queue/session | **Redis** + **Laravel Horizon** | Horizon dashboard limited to super admins |
| Payments | **Stripe** via **Laravel Cashier (Stripe)** | `pay()` creates a PaymentIntent with automatic payment methods; the frontend confirms with Stripe's Payment Element |
| Files | S3-compatible storage + CDN | Two disks: `public` (catalog media) and `private` (certificates) |
| Search | Laravel Scout, `database` driver | Switch to Meilisearch in Phase 2 if needed |
| PDF | Blade view → PDF (for example `barryvdh/laravel-dompdf`) | Packing slip |
| Mail | Laravel Notifications (mail channel) | Postmark or SES (open question) |
| Errors/monitoring | Sentry or Flare, plus Horizon metrics | Telescope in local only |
| Tests | PHPUnit (unit + feature, the starter kit default) + browser E2E later | See [09-testing-strategy.md](09-testing-strategy.md) |

> Exact package versions are pinned at project creation (`composer.json`, `package.json`). This document does not freeze
> minor versions.

## 3. Domain modules

The code stays in the standard Laravel folders, grouped by module inside them. Business logic lives in **Actions**
(single-purpose classes) and **Domain services**. Controllers stay thin.

| Module | Responsibility | Main classes |
|---|---|---|
| **Accounts** | Companies, users, applications, documents, team invites, holds | `SubmitApplication`, `ApproveApplication`, `RequestDocument`, `DeclineApplication`, `PutCompanyOnHold` |
| **Catalog** | Brands, categories, products, selling units, variants, media, stock | `Admin\ProductController::save`, `Stock::adjust`, `ProductPresenter` |
| **Pricing** | Unit prices, offers, mixed carton pricing, cart totals | `PriceCalculator`, `OfferResolver`, `MixedCartonPricer`, `CartTotals` (DTO) |
| **Cart** | Cart lines (single + mixed), quick order, reorder | `AddLine`, `AddMixedCarton`, `ParseQuickOrder`, `ReorderOrder` |
| **Checkout** | Validation, stock reservation, order creation, payment start | `PlaceOrder`, `CreateCardPaymentIntent` |
| **Payments** | Zelle/check confirmation, Stripe webhook handling | `AdvanceOfflinePayment`, `HandlePaymentIntentSucceeded` |
| **Fulfilment** | Order status transitions, tracking, packing slip | `TransitionOrder`, `PackingSlipPdf` |
| **Content** | Home top bar, home tiles, brand strip, best sellers, theme | `PublishTopBar`, `RefreshBestSellers`, `ThemeRepository` |
| **Settings** | Typed settings with cache | `Settings` service (`settings()->orderRules()->minimumCents`) |
| **Audit** | Append-only log of staff actions | `AuditLogger` |

## 4. Folder layout

```
app/
  Actions/{Accounts,Cart,Checkout,Catalog,Content,Fulfilment,Payments}/
  Domain/Pricing/            # PriceCalculator, OfferResolver, MixedCartonPricer, ShippingCalculator, TaxCalculator
  Enums/                     # Role, CompanyStatus, ApplicationStatus, OrderStatus, PaymentMethod, PaymentStatus,
                             # SellingUnitType, OfferType, OfferTarget, ShippingMethod, TopBarColor, Palette
  Http/
    Controllers/{Storefront,Account,Cart,Checkout,Admin,Webhooks}/
    Middleware/              # EnsureApprovedBuyer, EnsureCanOrder, EnsureAdmin, EnsureSuperAdmin, HandleInertiaRequests
    Requests/                # Form requests per action
    Presenters/              # Inertia props for products (price gating lives here)
  Jobs/                      # RefreshBestSellers, ReleaseExpiredStockHolds, CancelAbandonedCardOrders, …
  Models/
  Notifications/
  Policies/
  Support/                   # Money, BusinessCalendar, OrderNumber
database/{migrations,factories,seeders}/   # DesignCatalogSeeder seeds the products from the design
resources/js/
  pages/{storefront,auth,cart,checkout,account,admin}/
  layouts/{storefront-layout,admin-layout,auth-layout}.tsx
  components/{ui,storefront,admin}/
  lib/{money.ts,theme.ts,format.ts}
  types/                     # Shared prop types (generated or hand-written)
resources/views/pdf/packing-slip.blade.php
```

## 5. Authentication and authorization

- **Users** have `role` ∈ {`buyer`, `admin`, `super_admin`}. Admins may carry `admin_scope = packing` (the warehouse lead).
  Buyers belong to one `company` with `company_role` ∈ {`owner`, `member`}.
- **Fortify** handles login, logout, password reset and email verification. Fortify's registration feature is **off**. The
  `POST /apply` action creates the company, the owner user, the application and the certificate document in one
  transaction.
- **Gates and abilities**, shared to the frontend as `can.*`:
  - `see-prices`: staff, or a buyer whose company is `approved` or `on_hold`.
  - `order`: a buyer whose company is `approved` (not on hold), with email verified.
  - `admin`: role admin or super_admin. `packing` scope only reaches fulfilment routes.
  - `super-admin`: role super_admin.
- **Policies** for `Order`, `Company`, `Application`, `BusinessDocument`, `Product`, `Offer`, `Payment`. A buyer can only
  see their own company's orders and documents.

### Price gating (must be server-side)

Product props are built by `App\Http\Presenters\ProductPresenter` (`card()`, `detail()`, `saleCard()`). Price fields
(`price`, `effective`, `was`, `salePrice`) are only added when `$user->canSeePrices()` is true. Guests get **no numbers**. The frontend draws a blurred
placeholder ("$0.00") when `price` is missing. Unit names, pack sizes and offer badges stay public, as the design shows.

## 6. Payments architecture

```mermaid
sequenceDiagram
    participant U as Buyer (browser)
    participant A as Laravel
    participant S as Stripe
    U->>A: POST /checkout (method=card, address, delivery)
    A->>A: PlaceOrder: revalidate cart, price, reserve stock,<br/>order status=awaiting_payment, payment status=processing
    A->>S: Cashier pay(totalCents, metadata: order_id)
    S-->>A: PaymentIntent (client_secret)
    A-->>U: client_secret
    U->>S: stripe.confirmPayment (Payment Element)
    S-->>U: redirect → /orders/{order}/placed
    S->>A: webhook payment_intent.succeeded
    A->>A: HandlePaymentIntentSucceeded (idempotent):<br/>payment=paid, order=paid, notify
```

- The **Company** is the Cashier billable model (one Stripe customer per store).
- Card orders whose PaymentIntent is not confirmed within **60 minutes** are cancelled by `CancelAbandonedCardOrders`,
  which releases their stock.
- **Zelle and check** orders create a `payments` row (`waiting` / `mailed`). Admins confirm them in *Admin → Payments*
  ([05 §8](05-business-rules.md#8-state-machines)).
- Refunds and disputes are handled in the Stripe dashboard (as in the design). A `charge.refunded` webhook records the
  refund on the payment row and in the audit log.
- Webhook signatures are verified. Handlers are idempotent, keyed by the Stripe event id (`processed_webhooks` table).

## 7. Background jobs and schedule

| Job | Trigger | Purpose |
|---|---|---|
| `SendNotification*` | queued from actions | All emails |
| `GenerateImageConversions` | product/brand/category media upload | thumb (160), card (600), zoom (1600), WebP |
| `CancelAbandonedCardOrders` | every 15 min | Cancel unconfirmed card orders older than 60 min; release stock |
| `WarnStockHoldsExpiring` | hourly | Email the buyer and admins 1 business day before a Zelle/check hold ends |
| `ReleaseExpiredStockHolds` | hourly | Release reserved stock when the hold has expired; flag the order *Hold expired* for admin review |
| `RefreshBestSellers` | monthly, 1st at 02:00 | Rebuild `best_seller_rankings` from the last 30 days of reorders |
| `CertificateExpiryReminders` | daily | Email stores 30 days before the certificate expires; mark the company *certificate expiring* |
| `ExpireNewBadges` | daily | Clear `is_new` after `new_until` |

Offer status (Scheduled/Active/Ended) is **computed at read time** from dates and the pause flag, so it needs no job.

## 8. Caching

- `settings`, `theme`, `top_bar`, `home:categories`, `home:brand_strip`: cached forever and busted when saved.
- Home *best sellers* and *new products*: cached 10 min, with **separate keys for priced and unpriced viewers**.
- Catalog queries are not cached in v1. Add indexes instead (see [04](04-data-model.md)).

## 9. Security

| Concern | Measure |
|---|---|
| Card data | Never touches our servers. Stripe Payment Element only (PCI SAQ-A scope) |
| EIN | `encrypted` cast on `companies.ein`. Only the last 4 digits appear in lists |
| Resale certificates | Private S3 bucket. Opened through `temporaryUrl()` (5 minutes) after a policy check. Never cached by the CDN |
| Uploads | Validate mime + extension (pdf, jpg, png, heic) and size (≤ 10 MB). Store under random names |
| Prices | Server-side gating (§5). Never shipped to unauthorized viewers |
| Auth | Fortify rate limiting on login. Throttle `POST /apply` (5/hour/IP). Email verification required before ordering |
| Authorization | Policies on every model route. Admin routes behind `EnsureAdmin`; content routes behind `EnsureSuperAdmin` |
| CSRF / XSS | Laravel CSRF middleware; React escapes output by default; no raw HTML from admins (top bar text is plain text) |
| Webhooks | Stripe signature verification; idempotency by event id |
| Audit | `audit_logs` row for: approve/decline/request document, hold/reactivate, mark paid/received/cleared, order transitions, settings/theme/top bar/offer changes, team invites and role changes |
| Secrets | `.env` only, never committed. Stripe keys separate for staging and production |
| Backups | Daily DB snapshots (14 days), S3 versioning on the private bucket |

## 10. Environments and deployment

| Env | Purpose | Notes |
|---|---|---|
| local | Development | Laravel Herd or Sail, MySQL, Redis, Mailpit, Stripe CLI for webhooks |
| staging | QA and client review | Stripe test mode, seeded design catalog, password-protected |
| production | Live | Stripe live mode, CDN, daily backups |

- **Hosting:** Laravel Cloud, or Forge on a VPS with managed MySQL and Redis (open question). Both run queues, the scheduler and zero-downtime deploys.
- **CI** (GitHub Actions) on every PR: `pint --test`, `phpstan` (Larastan), `tsc --noEmit`, `eslint`, `pest`, `npm run build`.
  Merges to `main` deploy to staging. Tags deploy to production.
- **Deploy steps:** install, build assets, `php artisan migrate --force`, `php artisan optimize`, `php artisan horizon:terminate`.

## 11. Time and calendar

- Store timestamps in **UTC**. Display them in the warehouse time zone `[Warehouse time zone]` (setting).
- `BusinessCalendar` counts business days (Mon–Fri, minus a configurable US holiday list). It is used for stock holds,
  "ships in 1–2 business days" and "ready next business day".
