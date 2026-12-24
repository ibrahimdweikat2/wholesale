# 08 — Roadmap

The build is split into milestones that each end in something demoable on **staging**, checked against the
artboards. Sizes are relative (S/M/L) to help planning. Dates are set once the team and capacity are known.

> The artboard links lead to the first canvas. Its look was replaced in December 2026 ([ADR-034](10-decisions-and-open-questions.md)); the milestones stay as they were planned.

```mermaid
flowchart LR
    M0[M0 Setup] --> M1[M1 Accounts and access]
    M1 --> M2[M2 Catalog and storefront]
    M2 --> M3[M3 Cart and pricing]
    M3 --> M4[M4 Checkout and payments]
    M4 --> M5[M5 Fulfilment and admin ops]
    M2 --> M6[M6 Home content and growth]
    M5 --> M7[M7 Hardening and launch]
    M6 --> M7
```

M6 can run in parallel with M3–M5 once the catalog exists.

---

## M0 — Project setup (S)

- [ ] `laravel new` with the **React starter kit** (Laravel 13, Inertia v3, React, TypeScript, Tailwind)
- [ ] Git repository, branch protection, PR template, conventional commits
- [ ] MySQL, Redis, Horizon, Mailpit, Stripe CLI in local env; `.env.example` documented
- [ ] CI: Pint, Larastan, `tsc`, Prettier, PHPUnit, build ([03 §10](03-architecture.md#10-environments-and-deployment))
- [ ] Staging environment with password protection and auto-deploy from `main`
- [ ] Base enums, the `Money` value object, `BusinessCalendar`, the `Settings` service with cache, `AuditLogger`
- [ ] Theme plumbing: `config/themes.php` (8 palettes), CSS variables, Tailwind color mapping, fonts (Instrument Serif/Sans)
- [ ] Layouts: `storefront-layout` (top bar, header, footer, mobile menu), `admin-layout` (sidebar groups), `auth-layout`
- [ ] UI primitives: Button, Input, Select, Switch, PillGroup, StatusPill, StatCard, QtyStepper, Tabs, Toast

**Done when:** a blank storefront and admin shell deploy to staging in the Category pastels theme, CI is green, and switching
`appearance.palette` in the DB recolors the storefront.

## M1 — Accounts & access (M)

- [ ] Migrations: `companies`, `users` (role fields), `account_applications`, `business_documents`, `addresses`, `team_invitations`, `audit_logs`
- [ ] Fortify restyled: login, forgot/reset password, email verification ([SignIn](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SignIn))
- [ ] **Apply** flow, and certificate upload to the private disk under Business documents ([Apply](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Apply))
- [ ] `account/pending` status page; document re-upload
- [ ] Gates `see-prices`, `order`, `admin`, `super-admin`; middleware; policies
- [ ] **Admin → Applications**: tabs, detail, signed certificate link, checklist, approve / request document / decline ([AdminApplications](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminApplications))
- [ ] Emails: application received, document requested, approved, declined, new-application alert
- [ ] Staff seeding: super admin; invite flow for admins and packing-only

**Done when:** a store can apply, an admin approves it, and the owner signs in as an approved buyer. Every decision is audited.

## M2 — Catalog & storefront (L)

- [ ] Migrations: `brands`, `categories`, `products`, `product_media`, `product_variants`, `selling_units`, `stock_movements`
- [ ] **Super admin → Brands, Categories, Products** (list, create/edit form, media upload and reorder, units, variants, stock, draft/publish) ([SuperProducts](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperProducts), [SuperCategories](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperCategories), [SuperBrands](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperBrands))
- [ ] Image conversions job; CDN
- [ ] `DesignCatalogSeeder` (the design's brands, products, colors, images)
- [ ] **Catalog** with tabs, filters, sort, search (Scout database driver), infinite scroll ([Catalog](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Catalog))
- [ ] **Product page**: gallery, units, color matrix (UI only), tabs, perfume variant, related ([Product](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Product), [ProductPerfume](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-ProductPerfume))
- [ ] **Server-side price gating** in resources plus the blurred `Price` component
- [ ] Home page sections that only need the catalog: hero, three ways, category tiles, new in the catalog, brand strip

**Done when:** staging shows the seeded catalog matching the artboards, guests see no prices in the HTML or JSON, and approved buyers see them.

## M3 — Cart & pricing (L)

- [ ] `Domain/Pricing`: `PriceCalculator`, `OfferResolver`, `CartTotals`, fully unit-tested with [05 §10](05-business-rules.md#10-worked-examples-use-as-test-fixtures)
- [ ] Migrations: `offers`, `offer_targets`, `carts`, `cart_lines`, `cart_line_items`
- [ ] **Super admin → Offers** with live preview and pause ([SuperOffers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperOffers))
- [ ] **Sales** page ([Sales](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Sales))
- [ ] Cart actions: add (with color split), update, remove, steps, stock caps
- [ ] Lip gloss, lip oil and hair beads by the dozen ([05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads))
- [ ] **Cart** page with minimum and free-shipping progress, savings, hints ([Cart](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Cart))
- [ ] Quick order (text + CSV) with per-line errors

**Done when:** the example cart (MX488 ×6 dozen, #321 ×60, #238 ×48, MX471 ×4 dozen) totals exactly **$287.04 / −$41.76**.

## M4 — Checkout & payments (L)

- [ ] Migrations: `orders`, `order_lines`, `order_line_items`, `order_events`, `payments`, `stock_reservations`, `processed_webhooks`, `tax_rates`
- [ ] Settings groups `order_rules`, `payments`, `tax` (UI in M5; seeded defaults now)
- [ ] `PlaceOrder` action: revalidate, price, shipping, tax, reserve stock, number, snapshot. Idempotent per checkout attempt
- [ ] **Checkout** page: addresses, delivery, payment options, PO and note ([Checkout](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Checkout))
- [ ] Stripe card: Cashier billable `Company`, `pay()` PaymentIntent, Payment Element, return URL, webhooks, abandoned-order job
- [ ] Zelle and check: instructions, hold deadline, reminder and expiry jobs
- [ ] Confirmation page with timeline and next-step box
- [ ] **Admin → Payments**: confirm Zelle, check stages, card list ([AdminPayments](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminPayments))
- [ ] Emails: order placed, payment instructions, payment confirmed, hold expiring, new-order alert

**Done when:** all three payment methods complete end-to-end on staging (Stripe test mode), stock is reserved and released correctly, and the total for LW-10482 with ground shipping is **$312.04**.

## M5 — Fulfilment & admin operations (M)

- [ ] **Admin → Orders**: filters, search, detail panel, transitions, tracking, cancel, extend hold, packing slip PDF ([AdminOrders](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminOrders))
- [ ] Packing-only scope enforced
- [ ] **Admin → Overview**: stat cards and inline queues ([Admin](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Admin))
- [ ] **Admin → Customers**: list, filters, detail, private note, hold/reactivate ([AdminCustomers](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminCustomers))
- [ ] **Admin → Settings**: all sections and the team ([AdminSettings](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-AdminSettings))
- [ ] **My orders** (buyer) with filters, "How to pay", order detail ([Account](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Account))
- [ ] Email: shipped (with tracking) / ready for pickup

**Done when:** an order goes from placed → paid → packing → shipped → delivered by the right roles, with emails, stock consumption and audit entries.

## M6 — Home content & growth (M)

- [ ] **Super admin → Home top bar** with history and previews ([SuperAnnouncement](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-SuperAnnouncement))
- [ ] **Super admin → Appearance** (8-palette picker; preview like [Palettes](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Palettes))
- [ ] Best sellers ranking job and Home section
- [ ] "New in the catalog" expiry job
- [ ] **Reorder** from home and My orders
- [ ] Buyer account pages: addresses, business documents, team members
- [ ] Certificate-expiry reminders and the "Certificate expiring" status

**Done when:** the home page is fully driven by admin content and switching palettes recolors every buyer page with no hard-coded colors.

## M7 — Hardening & launch (M)

- [ ] Mobile pass against every mobile artboard at 390 px
- [ ] Accessibility audit (axe in E2E + manual keyboard and screen reader pass); palette contrast test
- [ ] Performance: N+1 checks, indexes, image sizes, LCP < 2.5 s on catalog and product pages
- [ ] Security review: authorization tests per role, price-gating leak tests, upload checks, webhook replay tests
- [ ] Backups, monitoring, error tracking, uptime checks; Horizon alerts
- [ ] Legal pages (terms of sale, privacy, shipping and returns, payment terms) with content from the business
- [ ] Production Stripe keys and webhook (checklist in the [README](../README.md#card-payments)), live domain, email DNS (SPF/DKIM/DMARC)
- [ ] UAT on staging with the owner and real catalog data. Replace every `[placeholder]` ([10](10-decisions-and-open-questions.md))
- [ ] Launch checklist and rollback plan

**Done when:** the owner signs off on UAT and the first real store places a paid order in production.

---

## Phase 2 backlog

| Item | Notes |
|---|---|
| Net 30 terms | Credit limit per company, invoices, due dates, overdue holds |
| Saved lists | Named lists, "add list to order" |
| Automated sales tax | For example Stripe Tax, replacing `tax_rates` |
| Invoices and statements | PDF per order and monthly statements (footer "Invoices" link) |
| Carrier integration | Live rates, labels, tracking webhooks that set *Delivered* |
| Meilisearch | If catalog search needs typo tolerance or faceting at scale |
| Public API / mobile app | Sanctum tokens; reuse the Actions |
| Analytics dashboard | Sales by brand/category, top customers, offer performance |
