# Lumière Wholesale

B2B wholesale ordering platform for US beauty supply stores and salons, built from the
[design canvas](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG). The plans and business rules are in [`docs/`](docs/README.md).

**Stack:** Laravel 13 (PHP ≥ 8.3) · Inertia v3 · React 19 + TypeScript · Tailwind CSS 4 · Vite 8 · Fortify · Laravel Cashier (Stripe) · DomPDF.

## Run it locally

```bash
composer install
npm install
cp .env.example .env          # then fill in the Stripe keys if you want card payments
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan storage:link
npm run build                 # or `npm run dev` while working on the frontend
php artisan serve             # http://127.0.0.1:8000
```

Background work (emails, stock holds, best sellers) needs a queue worker and the scheduler:

```bash
php artisan queue:work
php artisan schedule:work
```

### Demo accounts

Password for all of them: `password`.

| Email | Role |
|---|---|
| `buyer@lumiere.test` | Approved store; its cart holds the design's example order |
| `rose@lumiere.test` | Store whose application is waiting for review |
| `twist@lumiere.test` | Store on hold (sees prices, cannot order) |
| `owner@lumiere.test` | Super admin (back office + store content + themes) |
| `admin@lumiere.test` | Admin |
| `warehouse@lumiere.test` | Admin, packing only |

### Card payments

The card option appears at checkout only when `STRIPE_KEY` and `STRIPE_SECRET` are set and "Card through Stripe"
is on in Admin → Settings. Webhooks go to `/stripe/webhook`; locally use `stripe listen --forward-to 127.0.0.1:8000/stripe/webhook`
and put the printed secret in `STRIPE_WEBHOOK_SECRET`. The confirmation page also checks the PaymentIntent on return,
so orders are marked paid even without webhooks in local development.

## Tests

```bash
php artisan test
npm run types:check
```

`tests/Feature/PricingTest.php` uses the worked examples from `docs/05-business-rules.md` (the design's order:
subtotal $287.04, offers −$41.76, total $312.04). `AccessTest` proves guests never receive prices and checks every
page per role. `OrderFlowTest` covers apply → approve, Zelle and check payments, stock holds, cancel and reorder.

## Where things are

| Area | Location |
|---|---|
| Pricing engine (offers, mixed cartons, shipping, tax) | `app/Domain/Pricing` |
| Cart, order placement, stock, order workflow, application review | `app/Services` |
| Product props with server-side price gating | `app/Http/Presenters/ProductPresenter.php` |
| Settings with defaults (placeholders from the design) | `app/Support/Settings.php` |
| The 8 palettes | `config/themes.php` |
| Emails | `app/Notifications/Mailer.php` |
| Scheduled jobs | `app/Console/Commands`, `routes/console.php` |
| Pages / layouts / components | `resources/js/pages`, `resources/js/layouts`, `resources/js/components/lw` |
| Demo data and the design's product photos | `database/seeders` |

## Notes for this machine

- Windows Smart App Control blocks the native binary of `vite-plus` (which the starter kit ships with), so the project
  uses standard Vite 8. Formatting uses Prettier (`npm run format`), PHP style uses Pint (`composer lint`).
- Locally the app runs on SQLite with database queues and cache. Production should use MySQL 8 and Redis (docs/03).
