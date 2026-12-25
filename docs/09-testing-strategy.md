# 09 — Testing Strategy

The riskiest parts of this platform are **money** (pricing, offers, tax), **access** (who sees prices,
who can order, who can change statuses) and **stock** (reservations and holds). Testing effort goes there first.

## 1. Test layers

| Layer | Tool | Scope | Runs |
|---|---|---|---|
| Unit | PHPUnit | `Domain/Pricing`, `Money`, `BusinessCalendar`, quick-order parser, offer status, state machine guards | Every push |
| Feature | PHPUnit + Laravel HTTP testing (`getJson`, `assertJsonPath`) | API endpoints, CORS, Sanctum sign-in, policies, actions, jobs, notifications, webhooks | Every push |
| Frontend unit | Vitest + Testing Library | `Stepper`, colors of a product, money formatting. *Not set up yet* | Every push |
| E2E | Playwright against a seeded app. *Not in the repository yet; the new design was checked this way by hand* | The critical user journeys (§4) on desktop and 390 px mobile, with axe checks | PRs to `main` + nightly |
| Static | Larastan, Pint, `tsc --noEmit`, Prettier | Types and style | Every push |

## 2. Pricing fixtures (unit)

Every example in [05 §10](05-business-rules.md#10-worked-examples-use-as-test-fixtures) becomes a data-driven test. At a minimum:

| Test | Expected |
|---|---|
| Example cart (MX488 ×6 dozen buy-5-get-1, #321 ×60 at 20%, #238 ×48 at 20%, MX471 ×4 dozen) | subtotal **28704**, discount **4176**, regular **32880** |
| + ground, below free shipping | shipping **2500**, total **31204** |
| + express | total **33204** |
| + pickup | total **28704** |
| Buy-5-get-1 at q = 4, 5, 6, 12 | 9600, 12000, 12000, 24000 cents + correct hints |
| Percent rounding: 83¢ at 20% | unit **66** (half-up) |
| Offers do not combine: 20% category + $0.10 product offer on a $1.00 pack | the best one (20%) only |
| Unit scope mismatch (display offer on a pack line) | no discount |
| `min_qty` not met | no discount |
| $2 off, from 3, buy 5 on hair beads sold by the dozen | $2 off a **dozen**, from 3 dozen, 5 dozen paid of 6; card, Sales, cart and order agree |
| $2 off a product of $1.50; 100% off | no discount in the cart; both refused in the offer form |
| Offer with `min_qty` 10 on a $20.00 bottle | the store shows $20.00 and "$18.00 … 10 bottles or more"; the cart charges the same |
| Scheduled / paused / ended offer | no discount; status computed correctly |
| Dozens: 12 + 24 of two colors; 6 + 6; a carton; quick order "4 dozen" | accepted; refused; refused; 48 packs (`SoldByTheDozenTest`) |
| A box of 24: price, stock, cart, quick order, free boxes, an old order after the number changed | all count by 24; the order keeps its own number (`BoxSizeTest`) |
| Minimum order on: subtotal 18000 vs 25000 | checkout blocked; "Add $70.00 more" |
| Minimum order off; free shipping off | a $48.00 order goes through; ground is paid at any amount; neither is named in the welcome email (`OrderRulesTest`) |
| Free shipping at exactly 50000 | ground = 0 |
| Only free shipping products; with one other product; express sent along anyway | $0.00 and no choice; $25.00 and all choices; still ground at $0.00 (`FreeShippingProductTest`) |
| Tax: certificate current → 0; expired + setting on + 8.25% state rate on 28704 | 0; **2368** |

## 3. Access and leakage (feature)

- **Price gating:** for guests, pending and declined buyers, assert that the JSON of `/api/home`, `/api/catalog`, `/api/products/{slug}`, `/api/sales` and
  `/api/session` contains **no** `price`/`wasPrice` keys (walk the JSON recursively). Approved and on-hold buyers do get them.
- **Ordering:** pending, declined, on-hold and unverified buyers get 403 on cart and checkout routes.
- **Tenant isolation:** a buyer cannot view or reorder another company's order, document or address (404/403).
- **Staff roles:** packing-only can reach orders, transitions and packing slips; it gets 403 on applications, payments, settings,
  customers and content. Admin reaches every back office screen except colors, visitors, server and backups (403), and cannot give the super admin role or change a super admin's account.
- **Certificates:** file URLs are signed, expire, and are only issued after a policy check.
- **Every route** in `routes/web.php` is covered by an authorization matrix test (role × route → expected status).

## 4. Critical journeys (E2E)

1. Guest → Apply (no file) → admin approves → buyer verifies email → prices visible.
2. Buyer builds the example cart (color matrix, beads by the dozen) → cart totals match → checkout by **card** (Stripe test card)
   → webhook → order paid → admin packs → ships with tracking → buyer sees *Shipped*.
3. Buyer checks out with **Zelle** → confirmation shows the amount and memo → admin marks paid → order to pack.
4. Buyer checks out with **check** and a photo of it → admin opens the photo → deposited → cleared → paid.
5. Zelle hold expires (time travel) → stock released, order flagged → admin extends the hold.
6. Super admin creates an offer (category 20%) → it appears on Sales and on cards → the cart applies it → pause → it disappears.
7. Super admin changes the palette → storefront recolors (visual snapshot of Home in all 9 palettes).
8. Quick order with a mix of valid and invalid lines → per-line errors, valid lines added.
9. Reorder a delivered order after a price change → new prices are used and skipped items are listed.
10. Mobile (390 px): home menu, catalog filters, product color matrix, cart, checkout.

## 5. Jobs, webhooks and time

- Use `Carbon::setTestNow()` / `travelTo()` for holds, offer windows, "New" expiry and best-seller periods. `BusinessCalendar` is
  tested across weekends and holidays.
- Card payments: `CardPaymentTest` runs the real Stripe SDK against an in-memory Stripe (`Tests\Concerns\FakesStripe`): paying, reloads,
  declined cards, signed, repeated, late and forged webhooks, refunds, abandoned orders and Stripe being down.
- `RefreshBestSellers`: seeded orders produce the expected ranking and ties.
- Notifications: `Notification::fake()` asserts each email in [01 §4](01-product-requirements.md#4-notifications-email).

- `OrderSafetyTest`: double clicks, two people at once, late payments, holds, checkout of a cart or total that changed, a payee that is only sample text, the email
  about a cancelled order, order numbers, missing tax rates.
- `ProductFormTest`: prices, stock edited while orders ship, two people in one product form, color names, low-stock paging, offer dates at the store, guests and price sorting.
- `CatalogPhotosTest`: size of saved photos, and that a photo still used somewhere is not deleted.
- `AccountLifecycleTest`: renewed, rejected and expired certificates, applying again, invitations (also a second one), settings.
- `AbuseTest`: squatting an email address, old sessions after a new password, links in emails, guessing, flooding, data for the wrong people, headers.
- `AdminDailyWorkTest`: Today, orders to pack, packing lists, reminders, customers. `AdminStoreFrontTest`: top message, category order, posters of offers, product tabs, color sets.
- `HomeContentTest`: posters and category pictures of the home page, who sees prices on them, own pictures.
- `StorefrontShellTest`, `BuyerAccountTest`: what the store sends to guests, buyers and other people of a store.
- `DemoDataTest`: the demo accounts stay off staging and production.

## 6. Design fidelity

- Pictures of every screen at 390, 1024, 1440 and 1920 px in the default palette, looked at beside the design canvas.
- A **palette contrast test** reads `config/themes.php` and asserts WCAG ratios for `ink/canvas`, `muted/canvas`, `muted/surface`,
  `onac/ac`, `ondk/dk` in all palettes (`ThemeTest`). A failure blocks the merge.
- axe-core runs on every screen (WCAG 2.2 A and AA, and best practice): no violations. The same run looks for scrolling sideways, press targets under 44 px and text under 15 px.

## 7. Quality gates (CI)

A PR can merge only when:

- Pint, Larastan (level 7) and `tsc` are clean (`composer ci:check` in `backend/`, `npm run build` in `frontend/`).
- PHPUnit passes, with **100% line coverage on `app/Domain/Pricing`** and the authorization matrix complete.
- The build succeeds. E2E is green on PRs to `main`.
