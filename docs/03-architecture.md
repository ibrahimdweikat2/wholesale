# 03 — Architecture

## 1. Overview

Two apps (ADR-016):

- **`frontend/`**: a React single-page app (Vite, React Router, Redux Toolkit). It renders every screen of the
  storefront and the back office.
- **`backend/`**: a Laravel 13 JSON API under `/api`. It owns the data, the business rules, authentication (Sanctum SPA
  cookies + Fortify), files, emails, Stripe and the background jobs.

The browser loads the React app from one origin (`http://localhost:5173` in development) and calls the API on another
(`http://localhost:8000`) with the session cookie, so CORS is configured with credentials (§5.1).

```mermaid
flowchart LR
    B[Browser<br/>React SPA] -->|HTTPS + cookies<br/>CORS| L[Laravel 13 API<br/>/api · Sanctum]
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
| Auth | **Laravel Sanctum** (SPA cookies) + **Laravel Fortify** (headless, `/api/auth/*`) | Login, password reset, email verification, rate limiting. Self-registration is replaced by the *Apply* flow |
| API ↔ UI | JSON under `/api`, CORS with credentials | The JSON of a screen is what Inertia used to send as page props |
| UI | **React 19 + TypeScript**, **React Router** | `frontend/src` |
| State and data | **Redux Toolkit** (`createAsyncThunk`) + **axios** | One API function per call, one thunk per function (§4) |
| Styling | **Tailwind CSS** | Theme colors come from CSS variables (see [07-design-system.md](07-design-system.md)) |
| Build | Vite 8 | `frontend/vite.config.ts` |
| Database | **MySQL 8** | PostgreSQL works equally well. Money is stored as **integer cents** |
| Cache/queue/session | **Redis** + **Laravel Horizon** | Horizon dashboard limited to super admins |
| Payments | **Stripe** via **Laravel Cashier (Stripe)** | `App\Services\CardPayments` creates one card-only PaymentIntent per order; the frontend confirms with Stripe's Payment Element |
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
| **Pricing** | Unit prices, offers, cart totals | `PriceCalculator`, `OfferResolver`, `CartTotals` (DTO) |
| **Cart** | Cart lines, quick order, reorder | `AddLine`, `ParseQuickOrder`, `ReorderOrder` |
| **Checkout** | Validation, stock reservation, order creation, payment start | `PlaceOrder`, `CardPayments` |
| **Payments** | Zelle/check confirmation, Stripe webhook handling | `OrderWorkflow::advanceOfflinePayment`, `CardPayments`, `HandleStripeEvent` |
| **Fulfilment** | Order status transitions, tracking, packing slip | `TransitionOrder`, `PackingSlipPdf` |
| **Content** | Home top bar, home tiles, brand strip, best sellers, theme | `PublishTopBar`, `RefreshBestSellers`, `ThemeRepository` |
| **Settings** | Typed settings with cache | `Settings` service (`settings()->orderRules()->minimumCents`) |
| **Audit** | Append-only log of staff actions | `AuditLogger` |

## 4. Folder layout

```
backend/                     # Laravel API
  app/
    Domain/Pricing/          # CartPricer, OfferResolver, Shipping, Tax
    Enums/
    Http/
      Controllers/{Storefront,Account,Cart,Checkout,Admin,Auth,Settings}/
                             # Controller::page() = a screen's JSON, done() = change ok (screen reloads),
                             # goTo() = change ok + open another screen, toast() = message for the app
      Controllers/SessionController.php   # GET /api/session, GET /api/admin/counts
      Middleware/            # EnsureBuyer, EnsureCanOrder, EnsureStaff, EnsureGuest (JSON 403/409 with "redirect"),
                             # AttachToast (adds "toast" to JSON responses)
      Presenters/            # Product data (price gating lives here)
      Responses/LoginResponse.php         # {"redirect": "/catalog" | "/admin" | …}
    Models/ Notifications/ Services/
    Support/                 # Money, BusinessCalendar, Settings, Theme, SessionPayload
  config/cors.php            # §5.1
  routes/api.php             # every screen and change of the app
  routes/web.php             # files opened in a tab (certificates, packing slips) + redirects to the React app
  resources/views/pdf/packing-slip.blade.php
frontend/                    # React app
  src/
    main.tsx                 # CSRF cookie → session → router
    router.tsx               # routes, layouts, guards; each route = <Screen thunk={…} component={Page} />
    app/                     # store, typed hooks, createAppAsyncThunk
    lib/http.ts              # axios: withCredentials, withXSRFToken, toasts, redirects, 401/419/423
    features/<area>/         # <area>Api.ts (functions) · <area>Thunks.ts (createAsyncThunk per function)
    features/screens/        # screens slice, createScreenThunk, <Screen>
    features/session/        # session slice (user, can, cart badge, theme)
    hooks/                   # use-session, use-thunk-form, use-visit
    pages/ layouts/ components/ types/
```

### 4.1 Data flow in the React app

1. A route renders `<Screen thunk={fetchCart} component={CartPage} />`.
2. `Screen` dispatches the fetch thunk (`createScreenThunk('cart', () => cartApi.getCart())`) for the current URL; the
   JSON lands in `state.screens.byKey.cart` and is passed to the page as props.
3. A change dispatches its thunk (`updateCartLine = createApiThunk('cart/updateLine', cartApi.updateLine, { reload: true })`).
   On success the current screen loads again with its state kept; a 422 rejects with `{ message, errors }` through
   `rejectWithValue`, which `useThunkForm` shows next to the fields.
4. Answers that carry `cartCount`/`cartQty` update the header badge (`session` slice); a `toast` is shown and a
   `redirect` opens that screen (`lib/http.ts`).
```

## 5. Authentication and authorization

- **Users** have `role` ∈ {`buyer`, `admin`, `super_admin`}. Admins may carry `admin_scope = packing` (the warehouse lead).
  Buyers belong to one `company` with `company_role` ∈ {`owner`, `member`}.
- **Sanctum SPA authentication**: the React app signs in with Laravel's session cookie, not with tokens in JavaScript.
  `statefulApi()` gives requests from `SANCTUM_STATEFUL_DOMAINS` the session, cookie encryption and CSRF checks.
- **Fortify** (headless, `/api/auth/*`) handles login, logout, password reset and email verification. Fortify's
  registration feature is **off**. The `POST /api/apply` action creates the company, the owner user and the
  application in one transaction. Reset and verification emails link to the React app (`frontend_url()`).
- Screens that need a recent password (Settings → Password) answer **423**; the app shows `/confirm-password`.

### 5.1 CORS and cookies

| Setting | Development | Production |
|---|---|---|
| React app | `http://localhost:5173` | `https://shop.com` |
| API (`APP_URL`) | `http://localhost:8000` | `https://api.shop.com` |
| `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` | `http://localhost:5173` | `https://shop.com` |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173` | `shop.com` |
| `SESSION_DOMAIN` | `null` | `.shop.com` |
| `SESSION_SECURE_COOKIE` | `false` | `true` |

- `config/cors.php`: paths `api/*` and `sanctum/csrf-cookie`, the exact origins above (never `*`),
  `supports_credentials: true`, `Content-Disposition` exposed.
- The React app calls `GET /sanctum/csrf-cookie` at start-up, sends every request with `withCredentials` and copies the
  `XSRF-TOKEN` cookie into the `X-XSRF-TOKEN` header (`withXSRFToken`). After sign-in it fetches the cookie again; on 419 it
  fetches it and retries once.
- **Use the same host name on both sides.** Cookies ignore the port but not the host: `localhost:5173` with
  `127.0.0.1:8000` loses the session (401/419). Vite and `artisan serve` are pinned to `localhost`.
- `tests/Feature/CorsTest.php` and `tests/Feature/SpaAuthTest.php` cover this.
- **Gates and abilities**, shared to the frontend as `can.*`:
  - `see-prices`: staff, or a buyer whose company is `approved` or `on_hold`.
  - `order`: a buyer whose company is `approved` (not on hold), with email verified.
  - `admin`: role admin or super_admin, for the back office including store content (not appearance or visitors) and the team. `packing` scope only
    reaches fulfilment routes.
  - `superAdmin`: role super_admin. Extra rights: appearance, visitors, and to give, change or remove the super admin role (ADR-024).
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
    U->>A: GET /checkout/orders/{order}/pay
    A->>S: CardPayments::open: create (or reuse) the PaymentIntent
    S-->>A: PaymentIntent (client_secret)
    A-->>U: client_secret
    U->>S: stripe.confirmPayment (Payment Element, 3D Secure if the bank asks)
    S-->>U: redirect → /orders/{order}/placed
    U->>A: GET /orders/{order}/placed
    S->>A: webhook payment_intent.succeeded
    A->>S: CardPayments::sync: read the PaymentIntent
    A->>A: payment=paid, order=paid, notify (once)
```

- The **Company** is the Cashier billable model (one Stripe customer per store, created with its first card order).
- **Stripe decides whether an order is paid.** The pay screen, the return page, the webhook and the abandoned-order job all call
  `CardPayments`, which reads the PaymentIntent from Stripe and records what it says. They can run in any order and any number of
  times; a lock per order keeps them apart.
- Only cards are accepted (`allowed_payment_method_types: ['card']`; Apple Pay and Google Pay count as cards). Link is hidden in
  the form because it adds bank and Klarna tabs.
- Card orders that Stripe says are still unpaid after **60 minutes** are cancelled by `orders:process-holds`, which releases their
  stock. The PaymentIntent is cancelled first, so a pay screen left open in a tab cannot charge the buyer. If the card was charged
  and the buyer closed the tab, the order is marked paid instead. If Stripe does not answer, the order waits for the next run.
- Admins cannot mark a card order as paid by hand.
- **Zelle and check** orders create a `payments` row (`waiting`). A check order carries a photo of the check (`CheckPhotos`). Admins confirm them in *Admin → Payments*
  ([05 §8](05-business-rules.md#8-state-machines)).
- Refunds and disputes are handled in the Stripe dashboard (as in the design). A `charge.refunded` webhook records the
  refund on the payment row and in the audit log.
- Webhook signatures are verified; without `STRIPE_WEBHOOK_SECRET` every webhook is refused (403). The payload only says which payment
  changed. An event id is stored in `processed_webhooks` after it was handled, so a failed one is handled when Stripe sends it again.

## 7. Background jobs and schedule

| Job | Trigger | Purpose |
|---|---|---|
| `SendNotification*` | queued from actions | All emails, and the notifications on phones and computers (§12) |
| `offers:notify-buyers` | every 15 min, sends from 9:00 to 21:00 at the store | Notify buyers of offers that started ([05 §3.4](05-business-rules.md#34-telling-buyers)) |
| `GenerateImageConversions` | product/brand/category media upload | thumb (160), card (600), zoom (1600), WebP |
| `orders:process-holds` | every 15 min | Ask Stripe about unpaid card orders older than 60 min: mark paid, or cancel and release stock |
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
| Check photos | Show bank account numbers: private disk, served by `CheckPhotoController` to full admins and the store itself (not to packing-only staff), never cached |
| Uploads | Validate mime + extension (pdf, jpg, png, heic) and size (≤ 10 MB). Store under random names. Certificates: at most 5 waiting for review and 10 uploads an hour per store |
| Prices and stock | Server-side gating (§5). Never shipped to unauthorized viewers; the exact stock of a color neither, they get *In stock*, *Low stock* or *Out of stock* |
| Sign-in | 5 tries a minute per email and address, and 20 a minute (100 an hour) per address over all accounts. `POST /apply`: 5 an hour per address. Email verification required before ordering. No two-factor sign-in, by the owner's choice (ADR-026) |
| Password reset | The same answer whether or not the email has an account; 6 requests a minute, 30 an hour per address |
| Sessions | A changed or reset password ends every other session, on the API (Sanctum) and on the web routes that serve private files (`authenticateSessions()`) |
| Email address of an account | Changing it needs the password; the old address is told, the new one gets a verification link. An invitation never reuses an account whose address was not verified |
| Emails in our name | Invitations only from approved stores with a verified owner, 20 an hour per store. Names of people cannot hold links (`PersonName`), and typed text is never a link in an email (`Markdown::withSecuredEncoding()`) |
| Authorization | Policies on every model route. Admin and store content routes behind `staff:admin`, appearance and visitors behind `staff:super` (`EnsureStaff`); the super admin role is guarded in `SettingsController` |
| Addresses of devices | The API sends notifications to an address that the browser names, so only those of Google, Mozilla, Apple and Microsoft are accepted (`PushSubscriptionController`) |
| Addresses of visitors | The visitor count (`site_visits`) keeps a keyed hash of the IP address, never the address |
| CSRF / XSS | Laravel CSRF middleware; React escapes output by default; no raw HTML from admins (top bar text is plain text) |
| Headers | `SecurityHeaders` on every answer of the API: `nosniff`, no framing, no referrer, HSTS in production. The web server sets those of the React app (§10.1) |
| Webhooks | Stripe signature verification (refused without a secret); status read back from Stripe; idempotency by event id |
| Audit | `audit_logs` row for: approve/decline/request document, hold/reactivate, mark paid/received/cleared, order transitions, settings/theme/top bar/offer changes, team invites and role changes, changed email addresses. The notes of `order_events` go to staff only |
| Secrets | `.env` only, never committed. Stripe keys separate for staging and production |
| Demo accounts | Known password, one super admin: the seeder refuses to make them unless `APP_ENV` is `local`. The first super admin of a server comes from `php artisan admin:invite` |
| Packages | Run `composer audit` and `npm audit` before every release |
| Backups | Daily DB snapshots (14 days), S3 versioning on the private bucket |

## 10. Environments and deployment

| Env | Purpose | Notes |
|---|---|---|
| local | Development | Laravel Herd or Sail, MySQL, Redis, Mailpit, Stripe CLI for webhooks |
| staging | QA and client review | Stripe test mode, seeded design catalog, password-protected |
| production | Live | Stripe live mode, CDN, daily backups |

- **Hosting:** one Amazon Linux 2023 server on EC2, without Docker ([ADR-027](10-decisions-and-open-questions.md)). Scripts and steps: [`deploy/`](../deploy/README.md).
- **CI** (GitHub Actions) on every PR: `pint --test`, `phpstan` (Larastan), `tsc --noEmit`, `eslint`, `pest`, `npm run build`.
  Merges to `main` deploy to staging. Tags deploy to production.
- **Deploy steps** (`bash deploy/here.sh` on the server): build the React app, `composer install --no-dev`, `php artisan optimize`,
  `php artisan migrate --force`, switch, reload PHP-FPM, restart the queue worker.

### 10.1 Settings of a real server

Besides the addresses in §5.1, `backend/.env` needs:

| Setting | Value | Without it |
|---|---|---|
| `APP_ENV` | `production` | Weak passwords are accepted and the demo accounts can be seeded |
| `APP_DEBUG` | `false` | Errors show code, paths and settings to visitors |
| `LOG_LEVEL` | `warning` | The log fills with debug lines |
| `SESSION_SECURE_COOKIE` | `true` | The session cookie can travel over plain HTTP |
| `TRUSTED_PROXIES` | Addresses of the load balancer or CDN (`config/trustedproxy.php`), empty without one | Behind a proxy all visitors share one address, and with it the sign-in and apply limits |
| `STRIPE_WEBHOOK_SECRET` | From Stripe | Every webhook is refused |

Start with an empty database, not a copy of a development one: that holds the demo accounts. Then make the first super admin:

```bash
php artisan migrate --force
php artisan admin:invite owner@shop.com "Owner Name"   # prints a link, valid for 7 days
```

The web server sends these headers with the React app (nginx; replace `api.shop.com`). The main screens and the Stripe form were
checked with this policy:

```nginx
server {
    root /var/www/shop/frontend/dist;

    add_header Content-Security-Policy "default-src 'self'; script-src 'self' https://js.stripe.com https://*.js.stripe.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob: https://api.shop.com https://*.stripe.com; connect-src 'self' https://api.shop.com https://api.stripe.com; frame-src https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'" always;
    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options DENY always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;
    add_header Strict-Transport-Security "max-age=31536000" always;

    location / { try_files $uri /index.html; }
}
```

On the API host the web server adds `nosniff` to `/storage` too: those files do not pass through Laravel.

## 11. Time and calendar

- Store timestamps in **UTC**. Display them in the warehouse time zone `[Warehouse time zone]` (setting).
- `BusinessCalendar` counts business days (Mon–Fri, minus a configurable US holiday list). It is used for stock holds,
  "ships in 1–2 business days" and "ready next business day".

## 12. Live updates and notifications

Two ways, because neither does the work of the other: a WebSocket only reaches open pages, and a notification of the device cannot
change what a page shows.

**WebSocket (open back office).** [Laravel Reverb](https://laravel.com/docs/reverb) runs next to the API (`php artisan reverb:start`, on a server the
service `amana-reverb`). Browsers open `wss://<API domain>/app/…`, which nginx passes on; only the server itself can send (`/apps/…`).

| Channel (private) | Who listens | What arrives |
|---|---|---|
| `staff` | Everybody in the back office | `changed`, without any data. Sent once per request that saved an order, payment, application, store or document |
| `admin-alerts` | Admins, not the super admin or packing-only staff | `alert`: title, text and screen of a new order or application |

- `changed` says nothing on purpose: the open screen asks the API again, which checks who is asking. `refreshScreen()` keeps what was typed
  and the open order, so a new order never takes its place.
- The API sends after it answered (`defer()`), so buyers do not wait. If Reverb is down, orders go through and the error is logged.
- `GET /api/session` tells the React app where to connect (`live`). It is null for buyers, and on a server without `REVERB_APP_KEY`: then the
  back office works without live updates.
- Who may listen is checked when a page connects. Somebody who is removed from the team loses the data at once, but a page they left open
  can still show the messages of new orders until it is closed.

**Notifications (also when the site is closed).** Web Push with `laravel-notification-channels/webpush`. The browser gives each device an address,
the API keeps it in `push_subscriptions` and sends an encrypted message there through the queue, and `frontend/public/sw.js` shows it.

- The wording is in `App\Notifications\Alerts`. A queued message is dropped when the person no longer has the role or the store its approval.
- The keys (`VAPID_*`) must never change, and they belong to one domain: with other keys or another domain everybody has to turn notifications
  on again.
- Signing out stops them on that device: the request that signs out carries the address, so nothing can turn them on again in between. They come
  back when the same person signs in again. A new password removes all devices, and the one on which it was changed signs up again.
- The notifications of an offer wait in their own queue, `bulk`. The worker takes it only when `default` is empty (`--queue=default,bulk`), so a new order
  never waits behind an offer to a thousand buyers.
- A notification that cannot be queued is logged and never stops an order, a shipment or an offer (`Alerts::push()`).
- iPhone and iPad only allow this for a site on the Home Screen (iOS 16.4 or newer), which is what `manifest.json` is for.
- The open back office plays the sound itself and the notification is then silent. Browsers allow sound only after a first click on the page.
