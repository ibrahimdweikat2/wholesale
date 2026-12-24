# AMANA — Build Plan

AMANA Trading & Wholesale (called "Lumière Wholesale" in the design canvas, see [ADR-017](10-decisions-and-open-questions.md)) is a **B2B wholesale ordering platform** for independent US retail stores and salons. Approved
buyers order cosmetics (lip gloss, lip oil, hair beads, perfume) **by the dozen, by the bottle or by the
carton**. They pay by card (Stripe), Zelle or business check. An internal team reviews account
applications, confirms offline payments and packs orders. The owner and the admins manage the catalog, offers and
home page content.

This folder holds the plans for building the platform from the approved design.

## Source design

- **Design canvas:** [AMANA new platform design](https://claude.ai/artifact/H3G32JLBsDdvcaJjiizv5v), 92 screens of the store and the back office for computer and phone,
  approved on 24 December 2026 ([ADR-034](10-decisions-and-open-questions.md)). [02](02-screen-inventory.md) maps every screen to its route.
- **First canvas:** [Lumière Wholesale — Home in 8 color directions](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG), 33 artboards. Kept as history.
- The design is the source of truth for layout, copy and behaviour. Values in square brackets, such as `[$250]` or `[qty]`, are
  **placeholders** that still need real values (see [10-decisions-and-open-questions.md](10-decisions-and-open-questions.md)).

## Decisions taken

| # | Decision | Choice |
|---|---|---|
| 1 | Tech stack | **Laravel 13** JSON API (PHP ≥ 8.3, Sanctum SPA cookies, Fortify) in `backend/` + **React 19** + **TypeScript** + **Redux Toolkit** + **React Router** + **Tailwind** in `frontend/` (ADR-016; replaces the Inertia monolith of ADR-001) |
| 2 | Market | **United States, exactly as designed.** USD, English UI, Stripe card + Zelle + business check, EIN + state resale certificate, sales tax only when a certificate is missing or expired |
| 3 | Docs language | English |
| 4 | Theming | **All 8 color directions ship as switchable themes** (design tokens), plus *Royal purple and gold* made for the logo. The super admin picks one. Default: *Royal purple and gold* (ADR-034) |

The reasoning for each is in [10-decisions-and-open-questions.md](10-decisions-and-open-questions.md).

## Implementation status

The platform has been built in this repository (see the [project README](../README.md) for setup and demo accounts).

| Milestone | Status |
|---|---|
| M0 Setup | Done (Laravel 13 React starter kit, Vite 8, themes, layouts). CI pipeline not set up yet |
| M1 Accounts and access | Done (apply, Fortify sign-in, roles, application review, emails) |
| M2 Catalog and storefront | Done (super admin catalog, catalog filters, product pages, server-side price gating) |
| M3 Cart and pricing | Done (offers engine, Sales page, cart, sales by the dozen, quick order) |
| M4 Checkout and payments | Done (Zelle, check, Stripe card via Cashier when keys are set, stock holds) |
| M5 Fulfilment and admin | Done (orders pipeline, packing slip PDF, payments, customers, settings, team) |
| M6 Home content | Done (top message, posters and category pictures of the home page, 9 color sets, best sellers job, reorder, buyer account pages) |
| New design | Done (every screen of the store and the back office, December 2026, ADR-034) |
| M7 Hardening and launch | Partly: more than 220 automated tests pass; security review done; production setup, a test with a real Stripe account and legal pages remain |

Decisions taken during the build are ADR-011 to ADR-015 in [10](10-decisions-and-open-questions.md).

## Reading order

| File | What it answers |
|---|---|
| [01-product-requirements.md](01-product-requirements.md) | What are we building, for whom, and what counts as "done"? |
| [02-screen-inventory.md](02-screen-inventory.md) | Which route, page component and data does each designed screen become? |
| [03-architecture.md](03-architecture.md) | How is the application structured, hosted and secured? |
| [04-data-model.md](04-data-model.md) | Which tables, columns and relations do we need? |
| [05-business-rules.md](05-business-rules.md) | How do pricing, offers, dozens, shipping, tax, stock holds and statuses work? |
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
| **Dozen** | How lip gloss, lip oil and hair beads are sold: 12 at a time, per color. |
| **Offer** | A time-boxed price rule: percent off, amount off, buy N get 1 free, or a fixed carton price. |
| **Resale certificate** | A state document that lets a store buy tax-free for resale. Optional: without one the store pays sales tax (ADR-028). |
| **Awaiting payment** | A Zelle or check order that has been placed but not yet paid. Its stock is held for N business days. |
| **Super admin** | The business owner. Has every admin right, and is the only one who can change the theme and give or remove the super admin role. |
| **Admin** | Staff who review applications, confirm payments, run fulfilment, edit settings and manage the catalog, offers, home content and team. |
