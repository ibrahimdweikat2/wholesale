# AMANA Trading & Wholesale

B2B wholesale ordering platform for US beauty supply stores and salons, built from the
[design canvas](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG). The plans and business rules are in [`docs/`](docs/README.md).

Two apps (see [ADR-016](docs/10-decisions-and-open-questions.md)):

| Folder | What | Stack |
|---|---|---|
| [`backend/`](backend) | JSON API under `/api` | Laravel 13 (PHP ≥ 8.3) · Sanctum (SPA cookies) · Fortify · Cashier (Stripe) · DomPDF |
| [`frontend/`](frontend) | The storefront and back office screens | React 19 + TypeScript · Redux Toolkit (`createAsyncThunk`) · React Router · axios · Tailwind CSS 4 · Vite 8 |

## Run it locally

```bash
# API
cd backend
composer install
cp .env.example .env          # then fill in the Stripe keys if you want card payments
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan storage:link

# React app
cd ../frontend
npm install
cp .env.example .env          # VITE_API_URL=http://localhost:8000

# Both (from the repository root): API on :8000, queue worker, live updates on :8090, React on :5173
cd ..
npm install
node scripts/artisan.mjs webpush:vapid   # once: the keys of the notifications
npm run dev
```

Open **http://localhost:5173**. After changing `backend/.env`, stop `npm run dev` (Ctrl+C) and start it again: the
running API and queue worker keep the values they started with.

Every email (verification, password reset, order and application notices) is sent by the queue worker, so a mail
problem never makes a sign-up fail. Emails that failed are listed by `php artisan queue:failed` and sent again with
`php artisan queue:retry all` (in `backend/`).

Use `localhost` for both apps, never `127.0.0.1`: the session cookie is shared by host name, so mixing the two signs you
out (401/419). The scripts already pin both servers to `localhost`.

Without the root script: `node scripts/serve-api.mjs` (or `php artisan serve --host=localhost --port=8000` in `backend/`) and
`npm run dev` in `frontend/`.
Live updates and notifications also need `node scripts/artisan.mjs reverb:start` and `node scripts/artisan.mjs queue:work --queue=default,bulk`. They are off while
`REVERB_APP_KEY` and `VAPID_PUBLIC_KEY` are missing in `backend/.env` (see `.env.example`).
Scheduled work (stock holds, best sellers, certificate reminders, notifications of scheduled offers) needs `php artisan schedule:work` in `backend/`.

### CORS and sign-in

The React app and the API are different origins, so the API allows the React origin with credentials
(`backend/config/cors.php`), and the app signs in with Laravel's session cookie (Sanctum SPA authentication):

| Variable (`backend/.env`) | Local value | Purpose |
|---|---|---|
| `APP_URL` | `http://localhost:8000` | The API |
| `FRONTEND_URL` | `http://localhost:5173` | Links in emails, Stripe return URL, redirects to the app |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:5173` | Origins allowed to call the API with cookies (comma separated, never `*`) |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:5173` | Origins that get a session (cookie auth + CSRF) |
| `SESSION_DOMAIN` | `null` | `.shop.com` in production when the app is `shop.com` and the API `api.shop.com` |

The app first calls `GET /sanctum/csrf-cookie`, then sends every request with credentials and the `X-XSRF-TOKEN`
header (`frontend/src/lib/http.ts`). Details: [docs/03 §5.1](docs/03-architecture.md).

### Demo accounts

Password for all of them: `password`.

| Email | Role |
|---|---|
| `buyer@lumiere.test` | Approved store; its cart holds the design's example order |
| `rose@lumiere.test` | Store whose application is waiting for review |
| `twist@lumiere.test` | Store on hold (sees prices, cannot order) |
| `owner@lumiere.test` | Super admin (everything, including themes and the super admin role) |
| `admin@lumiere.test` | Admin (back office, store content, team) |
| `warehouse@lumiere.test` | Admin, packing only |

They are only made when `APP_ENV` is `local`. On a real server make the first super admin with
`php artisan admin:invite owner@shop.com "Owner Name"`, which prints an invitation link. The other settings of a real server are in
[docs/03 §10.1](docs/03-architecture.md#101-settings-of-a-real-server).

### Card payments

The card option appears at checkout only when `STRIPE_KEY` and `STRIPE_SECRET` are set and "Card through Stripe"
is on in Admin → Settings. Webhooks go to `/stripe/webhook` on the API; locally use
`stripe listen --forward-to localhost:8000/stripe/webhook` and put the printed secret in `STRIPE_WEBHOOK_SECRET`.
Stripe returns the buyer to `FRONTEND_URL/orders/{number}/placed`; that screen also asks Stripe about the payment, so orders are
marked paid even without webhooks in local development. Without `STRIPE_WEBHOOK_SECRET` the API refuses every webhook (403).

Test cards (any future date, any CVC, any ZIP): `4242 4242 4242 4242` is accepted, `4000 0000 0000 0002` is declined,
`4000 0027 6000 3184` asks for 3D Secure.

Before taking real payments:

1. Create a live secret key with limited permissions (`rk_live_…`: Customers write, PaymentIntents write, Charges read) and set it as
   `STRIPE_SECRET`, with the live `pk_live_…` as `STRIPE_KEY`. Keys belong in `.env` or a secrets vault, never in the code.
2. In Stripe → Webhooks add `https://<api-domain>/stripe/webhook` with the events `payment_intent.succeeded`,
   `payment_intent.payment_failed` and `charge.refunded`, and set its secret as `STRIPE_WEBHOOK_SECRET`.
3. Run the scheduler (`php artisan schedule:run` every minute): it settles or cancels card orders left unpaid for an hour.
4. Stripe customers of test mode do not exist in live mode: if you keep the test database, empty `companies.stripe_id`.
5. Serve the site over HTTPS with the headers in [docs/03 §10.1](docs/03-architecture.md#101-settings-of-a-real-server); they allow Stripe.

## Deploy

To an Amazon Linux 2023 server, without Docker: [`deploy/README.md`](deploy/README.md).

## Tests

```bash
cd backend && php artisan test     # API, CORS, Sanctum sign-in, pricing, order flows
cd frontend && npm run build       # type check + production build
```

`tests/Feature/PricingTest.php` uses the worked examples from `docs/05-business-rules.md` (the design's order:
subtotal $287.04, offers −$41.76, total $312.04). `AccessTest` proves guests never receive prices and checks every
API screen per role. `OrderFlowTest` covers apply → approve, Zelle and check payments, stock holds, cancel and reorder.
`OrderSafetyTest` covers double clicks, parallel changes and late payments, `ProductFormTest` the product and offer forms, and
`AccountLifecycleTest` certificates, applying again and invitations, `AbuseTest` what somebody with bad intentions would try. `composer ci:check` runs formatting, static analysis and all tests.
`CorsTest` and `SpaAuthTest` cover the cross-origin cookie sign-in.

## Where things are

| Area | Location |
|---|---|
| API routes | `backend/routes/api.php` (files opened in a tab: `backend/routes/web.php`) |
| Pricing engine (offers, shipping, tax) | `backend/app/Domain/Pricing` |
| Cart, order placement, stock, order workflow, application review | `backend/app/Services` |
| Product data with server-side price gating | `backend/app/Http/Presenters/ProductPresenter.php` |
| Shared data of every screen (`GET /api/session`) | `backend/app/Support/SessionPayload.php` |
| Settings with defaults (placeholders from the design) | `backend/app/Support/Settings.php` |
| The logo (light and dark versions) | `frontend/src/components/lw/logo.tsx`, images in `frontend/src/assets`; icons in `frontend/public`; packing slip: `backend/resources/images/logo-print.jpg` |
| The home page picture | `backend/storage/app/public/content/home-hero.jpg` (seeded from `backend/database/seeders/images`) |
| The 9 palettes | `backend/config/themes.php` |
| Emails | `backend/app/Notifications/Mailer.php` |
| Scheduled jobs | `backend/app/Console/Commands`, `backend/routes/console.php` |
| Routes, layouts and guards of the app | `frontend/src/router.tsx` |
| API functions and their thunks | `frontend/src/features/<area>/<area>Api.ts`, `<area>Thunks.ts` |
| Redux store and slices | `frontend/src/app/store.ts`, `frontend/src/features/{session,screens}` |
| HTTP client (CORS, CSRF, toasts, redirects) | `frontend/src/lib/http.ts` |
| Pages / layouts / components | `frontend/src/pages`, `frontend/src/layouts`, `frontend/src/components/lw` |
| Demo data and the design's product photos | `backend/database/seeders` |

## Speed

- **OPcache.** Without it PHP compiles Laravel again on every request: about 240 ms per request on this machine, 25 ms
  with it. XAMPP ships OPcache but leaves it off in `php.ini`, so `scripts/serve-api.mjs` (used by `npm run dev`) turns
  it on for the API process only. `php artisan serve` does not. In production, enable OPcache and run
  `php artisan optimize`.
- **Few requests.** The app loads the session and the screen's data at the same time, with no CSRF request at start-up
  and no CORS preflight for GET requests (`frontend/src/lib/http.ts`). Preflights of changes are cached for 2 hours.
- **Code per screen.** Each page is its own chunk, downloaded together with its data.
- **Skeletons** stand in for every screen while it loads (`frontend/src/components/skeletons.tsx`).
- **Images** are only downloaded when they come near the screen (`LazyImage`, `LazyBg`); hero and main product photos
  load first.
- The dev server (`npm run dev` in `frontend/`) serves about 95 separate files; measure speed with `npm run build` and
  `npx vite preview`.

## Notes for this machine

- Windows Smart App Control blocks the native binary of `vite-plus`, so the app uses standard Vite 8. Formatting uses
  Prettier (`npm run format` in `frontend/`), PHP style uses Pint (`composer lint` in `backend/`).
- Locally the API runs on SQLite with database queues and cache. Production uses MariaDB, also with database queues and cache
  ([ADR-027](docs/10-decisions-and-open-questions.md)).
