# Lumière Wholesale — Build Plan

Lumière Wholesale is a **B2B wholesale ordering platform** for independent US retail stores and salons. Approved
buyers order cosmetics (lip gloss, lip oil, hair beads, perfume) **by the piece or pack, by the display box, by the
carton, or as a mixed carton**. They pay by card (Stripe), Zelle or business check. An internal team reviews account
applications, confirms offline payments and packs orders. The owner (super admin) manages the catalog, offers and
home page content.

This folder holds the plans for building the platform from the approved design.

## Source design

- **Design canvas:** [Lumière Wholesale — Home in 8 color directions](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG)
  - 33 interactive artboards on 5 pages: *Home*, *Buyer flow*, *Buyer flow — mobile*, *Admin*, *Super admin*.
  - You can link to any artboard as `https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-<Name>`,
    for example [`#artboard-Checkout`](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG#artboard-Checkout).
- The design is the source of truth for layout, copy and behaviour. Values in square brackets, such as `[$250]` or `[qty]`, are
  **placeholders** that still need real values (see [10-decisions-and-open-questions.md](10-decisions-and-open-questions.md)).

## Decisions taken

| # | Decision | Choice |
|---|---|---|
| 1 | Tech stack | **Laravel 13** (PHP ≥ 8.3) + **Inertia v3** + **React** + **TypeScript** + **Tailwind**, one monolith based on the Laravel React starter kit (Fortify auth) |
| 2 | Market | **United States, exactly as designed.** USD, English UI, Stripe card + Zelle + business check, EIN + state resale certificate, sales tax only when a certificate is missing or expired |
| 3 | Docs language | English |
| 4 | Theming | **All 8 color directions ship as switchable themes** (design tokens). The super admin picks one. Default: *Category pastels* |

The reasoning for each is in [10-decisions-and-open-questions.md](10-decisions-and-open-questions.md).

## Implementation status

The platform has been built in this repository (see the [project README](../README.md) for setup and demo accounts).

| Milestone | Status |
|---|---|
| M0 Setup | Done (Laravel 13 React starter kit, Vite 8, themes, layouts). CI pipeline not set up yet |
| M1 Accounts and access | Done (apply, Fortify sign-in, roles, application review, emails) |
| M2 Catalog and storefront | Done (super admin catalog, catalog filters, product pages, server-side price gating) |
| M3 Cart and pricing | Done (offers engine, Sales page, cart, mixed cartons, quick order) |
| M4 Checkout and payments | Done (Zelle, check, Stripe card via Cashier when keys are set, stock holds) |
| M5 Fulfilment and admin | Done (orders pipeline, packing slip PDF, payments, customers, settings, team) |
| M6 Home content | Done (top bar, appearance with 8 themes, best sellers job, reorder, buyer account pages) |
| M7 Hardening and launch | Partly: 54 automated tests pass; visual pass on every page and mobile, accessibility audit, production setup and legal pages remain |

Decisions taken during the build are ADR-011 to ADR-015 in [10](10-decisions-and-open-questions.md).

## Reading order

| File | What it answers |
|---|---|
| [01-product-requirements.md](01-product-requirements.md) | What are we building, for whom, and what counts as "done"? |
| [02-screen-inventory.md](02-screen-inventory.md) | Which route, page component and data does each designed screen become? |
| [03-architecture.md](03-architecture.md) | How is the application structured, hosted and secured? |
| [04-data-model.md](04-data-model.md) | Which tables, columns and relations do we need? |
| [05-business-rules.md](05-business-rules.md) | How do pricing, offers, mixed cartons, shipping, tax, stock holds and statuses work? |
| [06-routes-and-endpoints.md](06-routes-and-endpoints.md) | Which routes, controllers, policies and webhooks exist? |
| [07-design-system.md](07-design-system.md) | Which tokens, themes and components make up the design? |
| [08-roadmap.md](08-roadmap.md) | In what order do we build it, and what is in each milestone? |
| [09-testing-strategy.md](09-testing-strategy.md) | How do we prove it works? |
| [10-decisions-and-open-questions.md](10-decisions-and-open-questions.md) | Why these choices, and what is still unknown? |

## Glossary

| Term | Meaning |
|---|---|
| **Buyer / store** | An approved business customer (company). It can have several users: an owner and team members. |
| **Selling unit** | One way a product can be ordered: *piece/pack*, *display box*, or *carton*. Each has its own price. |
| **Display** | A ready-to-shelve box of pieces, for example "Display of 12". |
| **Mixed carton** | One carton filled with several eligible products in equal blocks (default 24 pieces = 4 products × 6). |
| **Offer** | A time-boxed price rule: percent off, amount off, buy N get 1 free, or a fixed carton price. |
| **Resale certificate** | A state document that lets a store buy tax-free for resale. It is required for approval. |
| **Awaiting payment** | A Zelle or check order that has been placed but not yet paid. Its stock is held for N business days. |
| **Super admin** | The business owner. Manages catalog, offers, home content and themes. |
| **Admin** | Staff who review applications, confirm payments, run fulfilment and edit settings. |
