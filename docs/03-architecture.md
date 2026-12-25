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
| **Content** | Offer posters and category pictures of the home page, top message, best sellers, theme | `HomeContent`, `Admin\HomePageController`, `Admin\ContentController`, `RefreshBestSellers`, `Theme` |
| **Settings** | Typed settings with cache | `Settings` service (`Settings::get('order_rules.ground_cents')`; the two rules with a switch through `OrderRules`) |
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
    hooks/                   # use-session, use-thunk-form, use-visit, use-swiper, use-editing
    index.css design.css     # tokens and Tailwind theme · classes of the components (docs/07)
    components/lw/           # the components of the design: kit, confirm, admin, admin-forms, explain, swiper, …
    pages/ layouts/ types/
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

**A page that cannot be shown** (`features/screens/PageError.tsx`, on every layout in `router.tsx`): the header and menu stay, and the page says what to do, never the text
of the error. The code of each page is a file of one release. When that file is gone because newer releases are online, the site loads itself again, at most once a minute.
Without a connection it says so, and "Try again" loads the page only when the site answers.

## 5. Authentication and authorization

- **Users** have `role` ∈ {`buyer`, `admin`, `super_admin`}. Admins may carry `admin_scope = packing` (the warehouse lead).
  Buyers belong to one `company` with `company_role` ∈ {`owner`, `member`}.
- **Sanctum SPA authentication**: the React app signs in with Laravel's session cookie, not with tokens in JavaScript.
  `statefulApi()` gives requests from `SANCTUM_STATEFUL_DOMAINS` the session, cookie encryption and CSRF checks.
- **Fortify** (headless, `/api/auth/*`) handles login, logout, password reset and email verification. Fortify's
  registration feature is **off**. The `POST /api/apply` action creates the company, the owner user and the
  application in one transaction. Reset and verification emails link to the React app (`frontend_url()`).
- Endpoints that need a recent password answer **423**; the app shows `/confirm-password`.

### 5.1 CORS and cookies

| Setting | Development | Production |
|---|---|---|
| React app | `http://localhost:5173` | `https://shop.com` |
| API (`APP_URL`) | `http://localhost:8000` | `https://api.shop.com` |
| `FRONTEND_URL`, `CORS_ALLOWED_ORIGINS` | `http://localhost:5173` | `https://shop.com` |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173` | `shop.com` |
| `SESSION_DOMAIN` | `null` | `.shop.com` |
| `SESSION_SECURE_COOKIE` | `false` | `true` |

- `config/cors.php`: paths `api/*` and `sanctum/csrf-cookie`, the exact origins above (an entry with `*` is left out),
  only the methods and headers that the app uses, `supports_credentials: true`, `Content-Disposition` exposed.
- The React app calls `GET /sanctum/csrf-cookie` at start-up, sends every request with `withCredentials` and copies the
  `XSRF-TOKEN` cookie into the `X-XSRF-TOKEN` header (`withXSRFToken`). After sign-in it fetches the cookie again; on 419 it
  fetches it and retries once.
- **Use the same host name on both sides.** Cookies ignore the port but not the host: `localhost:5173` with
  `127.0.0.1:8000` loses the session (401/419). Vite and `artisan serve` are pinned to `localhost`.
- `tests/Feature/CorsTest.php` and `tests/Feature/SpaAuthTest.php` cover this.
- **Gates and abilities**, shared to the frontend as `can.*`:
  - `see-prices`: staff, or a buyer whose company is `approved` or `on_hold`.
  - `order`: a buyer whose company is `approved` (not on hold), with email verified.
  - `admin`: role admin or super_admin, for the back office including store content (not appearance, visitors, server or backups) and the team. `packing` scope only
    reaches fulfilment routes.
  - `superAdmin`: role super_admin. Extra rights: appearance, visitors, server, backups, and to give, change or remove the super admin role (ADR-024).
- **Own data only, below the pages.** MySQL cannot lock rows per person, so the models do it: while a buyer is signed in, every query of
  `Order`, `Payment`, `OrderEvent`, `Address`, `BusinessDocument`, `TeamInvitation`, `AccountApplication`, `Cart`, `CartLine` and `Company` finds
  only rows of their own store, and a row of another store cannot be saved (`App\Models\Concerns\OwnedByCompany`, `OwnedThrough`,
  [ADR-037](10-decisions-and-open-questions.md)). Staff, commands, the queue and webhooks see everything. A new model with rows of a store needs one of the two.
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
| `SendNotification*` | queued from actions | All emails |
| `CatalogPhotos` (in the request, not queued) | product/brand/category photo upload | One WebP file, longest side 1600 px (logos 800), quality 80, turned upright. Photos above 40 megapixels are refused. The original is not kept. A replaced photo is deleted after the save, and only when no other product, category, brand, picture or order still shows it (`CatalogPhotos::forget`). Check photos and certificates are never changed |
| `orders:process-holds` | every 15 min | Ask Stripe about unpaid card orders older than 60 min: mark paid, or cancel and release stock |
| `WarnStockHoldsExpiring` | hourly | Email the buyer and admins 1 business day before a Zelle/check hold ends |
| `ReleaseExpiredStockHolds` | hourly | Release reserved stock when the hold has expired; flag the order *Hold expired* for admin review |
| `RefreshBestSellers` | monthly, 1st at 02:00 | Rebuild `best_seller_rankings` (top 10) from the reorders of last month |
| `CertificateExpiryReminders` | daily | Email stores 30 days before the certificate expires; mark the company *certificate expiring* |
| `ExpireNewBadges` | daily | Clear `is_new` after `new_until` |

| `forget-suspicious` | daily, 03:00 | Delete `suspicious.*` lines older than 90 days from `audit_logs` |

Offer status (Scheduled/Active/Ended) is **computed at read time** from dates and the pause flag, so it needs no job.

## 8. Caching

- Settings are read from their table once per request. They are not in the cache: that is a table too, and filling it while an order is placed
  could lock two orders against each other.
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
| Sign-in | 5 wrong passwords close the account for 15 minutes, from whatever computers they come (`App\Services\SignInLock`, [ADR-036](10-decisions-and-open-questions.md)). An email without an account gets the same answers in the same time. 20 tries a minute (100 an hour) per address over all accounts. `POST /apply`: 5 an hour per address. Email verification required before ordering. No two-factor sign-in, by the owner's choice (ADR-026) |
| Passwords | 12 to 72 characters with a small and a capital letter, a number and a sign (`AppServiceProvider`), and in production not on the list of leaked passwords. The screens show these rules from `GET /api/session`. Stored with bcrypt |
| Password reset | The same answer whether or not the email has an account; 6 requests a minute, 30 an hour per address |
| Sessions | Encrypted in the database, 2 hours without use. "Keep me signed in" is off at first, lasts 30 days for stores and does not work for staff. The cookies are encrypted, `HttpOnly`, `Secure` and `SameSite=Lax`; JavaScript can only read `XSRF-TOKEN`. A changed or reset password ends every other session, on the API (Sanctum) and on the web routes that serve private files (`authenticateSessions()`) |
| Email address of an account | Changing it needs the password; the old address is told, the new one gets a verification link. An invitation never reuses an account whose address was not verified |
| Emails in our name | Invitations only from approved stores with a verified owner, 20 an hour per store. Names of people cannot hold links (`PersonName`), and typed text is never a link in an email (`Markdown::withSecuredEncoding()`) |
| Authorization | Policies on every model route. Admin and store content routes behind `staff:admin`, appearance, visitors, server and backups behind `staff:super` (`EnsureStaff`); the super admin role is guarded in `SettingsController` |
| Addresses of visitors | The visitor count (`site_visits`) keeps a keyed hash of the IP address, never the address |
| Limits | 300 requests a minute per account, or per address when signed out (`throttle:api`); lower ones for orders, quick order, invitations, sign-in and uploads ([06 §1](06-routes-and-endpoints.md)). In front of PHP, nginx stops an address above 20 a second (`deploy/server/nginx/https.conf`) |
| Forms | Every rule is checked on the server, with a largest value for each number and text. `RubbishTest` sends wrong values to every address that writes, and none may answer 500 |
| SQL | Eloquent and the query builder with bindings. Raw parts hold no input |
| Two at the same moment | Orders, carts, payments, applications, invitations, addresses and staff roles are changed under a row lock that is taken **before** any other read of the transaction |
| Suspicious activity | `App\Support\Suspicious` writes `suspicious.*` lines to `audit_logs`: many wrong passwords from one address, a store in the back office, the number of something of another store, a changed signed link, an unsigned Stripe message, too many requests. Never what was typed. `php artisan security:report` shows them |
| CSRF / XSS | Laravel CSRF middleware; React escapes output by default; no raw HTML from admins (top bar text is plain text) |
| What the browser keeps | `localStorage`: colors, menu and store details that everybody can see, and the ticks of the packing list. `sessionStorage`: the quick order list, and when the site last loaded itself again (`lib/reload.ts`). "Sign out" removes the ticks and the list (`forgetDevice.ts`). Never a password, token or personal data. Answers to a signed-in person carry `Cache-Control: no-store` |
| Headers | `SecurityHeaders` on every answer of the API: `nosniff`, no framing, no referrer, no camera, microphone or place, not for pages of other sites, HSTS in production. JSON may not load or run anything (`default-src 'none'`). The web server sets those of the React app (§10.1) |
| Webhooks | Stripe signature verification (refused without a secret); status read back from Stripe; idempotency by event id |
| Audit | `audit_logs` row for: approve/decline/request document, hold/reactivate, mark paid/received/cleared, order transitions, settings/theme/top bar/offer changes, team invites and role changes, changed email addresses. The notes of `order_events` go to staff only |
| HTTPS and debug | Port 80 only redirects. In production Laravel writes every link with https, and debug pages stay off whatever `APP_DEBUG` says |
| Pages of packages | Only what we use: Cashier's payment page and Laravel's `/storage` route for the private disk are switched off |
| Settings of the server | `php artisan security:check` looks at them after every deploy and says what to correct |
| Secrets | `.env` only, never committed. Stripe keys separate for staging and production |
| Demo accounts | Known password, one super admin: the seeder refuses to make them unless `APP_ENV` is `local`. The first super admin of a server comes from `php artisan admin:invite` |
| Packages | Run `composer audit` and `npm audit` before every release |
| Server page | `App\Services\ServerInfo` reads /proc, /sys and /etc/os-release as files and starts no program ([ADR-033](10-decisions-and-open-questions.md)). Off Linux only the disk is shown |
| Backups | Made by hand by the super admin ([ADR-031](10-decisions-and-open-questions.md)); the 5 newest are kept. The site only leaves a request file, systemd runs the backup as root. A full backup holds the APP_KEY, locked with a password that only root can read; `sudo amana restore` puts a backup back ([ADR-042](10-decisions-and-open-questions.md)) |

## 10. Environments and deployment

| Env | Purpose | Notes |
|---|---|---|
| local | Development | Laravel Herd or XAMPP, MySQL, Redis, Mailpit, Stripe CLI for webhooks |
| staging | QA and client review | Stripe test mode, seeded design catalog, password-protected |
| production | Live | Stripe live mode, CDN, backups by hand |

- **Hosting:** one Amazon Linux 2023 server on EC2, without Docker ([ADR-027](10-decisions-and-open-questions.md)). Scripts and steps: [`deploy/`](../deploy/README.md).
- **CI** (GitHub Actions) on every PR: `pint --test`, `phpstan` (Larastan), `tsc --noEmit`, `eslint`, `pest`, `npm run build`.
  Merges to `main` deploy to staging. Tags deploy to production.
- **Deploy steps** (`bash deploy/here.sh` on the server): build the React app, `composer install --no-dev`, `php artisan optimize`,
  `php artisan migrate --force`, switch, reload PHP-FPM, restart the queue worker.

### 10.1 Settings of a real server

Besides the addresses in §5.1, `backend/.env` needs:

| Setting | Value | Without it |
|---|---|---|
| `APP_ENV` | `production` | Leaked passwords are accepted and the demo accounts can be seeded |
| `APP_DEBUG` | `false` | Nothing: production ignores it. But `APP_ENV` must be right |
| `LOG_LEVEL` | `warning` | The log fills with debug lines |
| `SESSION_SECURE_COOKIE` | `true` | The session cookie can travel over plain HTTP |
| `SESSION_ENCRYPT` | `true`, also when it is not there | Whoever has a backup can read the sessions |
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
    add_header Permissions-Policy 'camera=(), microphone=(), geolocation=(), usb=(), payment=(self "https://js.stripe.com")' always;

    location / { try_files $uri /index.html; }
}
```

On the API host the web server adds `nosniff` to `/storage` too: those files do not pass through Laravel.

## 11. Time and calendar

- Store timestamps in **UTC**. Display them in the warehouse time zone `[Warehouse time zone]` (setting).
- `BusinessCalendar` counts business days (Mon–Fri, minus a configurable US holiday list). It is used for stock holds,
  "ships in 1–2 business days" and "ready next business day".
