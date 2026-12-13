# 05 — Business Rules

This file is the single reference for how money, quantities and statuses behave. Every rule here should have a test
([09-testing-strategy.md](09-testing-strategy.md)). Values in `[brackets]` are settings whose real values are still open.

## 1. Who can see prices and order

| Viewer | Sees prices | Can add to cart / order |
|---|---|---|
| Guest | No (blurred placeholder, no numbers sent) | No. CTA "Sign in to see prices" / "Apply" |
| Buyer, company `pending` or `info_requested` | No | No. Sees the application status |
| Buyer, company `approved`, email verified | Yes | Yes |
| Buyer, company `on_hold` | Yes | **No.** Banner explains why and how to fix it (for example upload a new certificate) |
| Buyer, company `declined` | No | No. Can reapply |
| Admin / Super admin | Yes | No (staff do not place orders in v1) |

## 2. Selling units and quantities

- Each product has 1–3 **selling units**: `single` (piece, pack or bottle), `display`, `carton`. Each has its own
  `price_cents`, `base_qty`, `order_step` and `min_qty`.
- Stock is counted in **base units** (`products.base_unit`). Ordering `q` selling units needs `q × base_qty` base units.
- **Colors:** for products with color variants, the buyer sets a quantity per color ("Order by color").
  - On `single` units, colors mix freely ("Mix any colors").
  - On `carton` units, each carton holds one color (`one_variant_per_unit`, "One color per carton"). The quantity per color is a
    number of cartons.
- Quantities must be ≥ `min_qty` and a multiple of `order_step`. The cart steppers move by `order_step`. In the design, jelly
  beads #238 step by 12 and the 9 mm pack #321 by 6.
- A line cannot exceed available stock (`stock_on_hand − stock_reserved`) for any variant. The UI caps the stepper and
  shows "Low stock" when the variant is under its threshold.

## 3. Offers

### 3.1 Eligibility

An offer applies to a cart line when **all** of these hold:

1. Its status is **Active** (not paused, `starts_at ≤ now`, and `ends_at` is null or in the future).
2. Its target matches the line's product: the product id is listed (`products`), or its category is (`category`), or its brand is (`brand`).
3. `unit_scope` is `any` or equals the line's unit type.
4. The line quantity ≥ `min_qty` (when set).
5. The line is a `single` line. **Mixed cartons never take offers**; they have their own price (§4).

### 3.2 Offers do not combine

When several offers are eligible for the same line, the engine applies **only the one with the largest saving for the buyer**.
Ties go to the offer that ends soonest. Free shipping still applies on top ("Offers do not combine. Free shipping over
`[$500]` still applies.").

### 3.3 Formulas

Let `p` = regular unit price in cents, `q` = quantity in selling units. Unit prices are rounded **half-up to the cent
before** multiplying.

| Type | `value` | Effective unit price | Line total | Auto badge |
|---|---|---|---|---|
| `percent` | bp | `round(p × (1 − value/10000))` | `q × unit` | "20% off" |
| `amount` | cents | `max(0, p − value)` | `q × unit` | "$X off" |
| `buy_x_get_one` (X) | X | `p` (shown as `p × X/(X+1)` on Sales cards) | `(q − ⌊q/(X+1)⌋) × p` | "Buy X, get 1 free" |
| `carton_price` | cents | `value` (carton unit only) | `q × value` | "Carton deal" |

- The line's **saving** = `q × p − line total`. The order's `discount_cents` = Σ savings ("Offers −$41.76").
- **Buy-X-get-1 hints** in the cart: if `q mod (X+1) = X`, show "add 1 more and it is free". Otherwise show
  "every (X+1)th {unit} is free", prefixed by "N {unit}s free ·" when N > 0.

## 4. Mixed cartons

### 4.1 Rules (Admin → Mixed carton rules)

| Setting | Options | Default |
|---|---|---|
| Carton size `S` | 12, 24, 36, 48 pieces | 24 |
| Products per carton `M` | up to 2, 3, 4, 6 | 4 |
| Block size `per` | `S / M` (always a whole number for these options) | 6 |
| Mix across categories | on/off | on |
| Allowed categories | per category (`mix_allowed`) | Lip gloss, Lip oil, Hair beads on; Perfume off |
| Product fits | per product (`fits_mixed_carton`) | — |
| Pricing mode | `sum` (sum of piece prices) / `fixed` (fixed carton price) | `sum` |
| Extra discount | bp | 0% |

### 4.2 Building a carton

- Eligible products: `active`, `fits_mixed_carton`, category `mix_allowed`, and not `ground_only`.
- The buyer adds products in **blocks of `per` base units**. One product may fill several blocks.
- At most **M distinct products** per carton. If cross-category mixing is off, every product must share the category of the
  first one added.
- The carton can be added to the cart **only when it holds exactly S pieces** ("Carton not full" → "Add mixed carton").
- Colors: each block takes one variant of its product (defaulting to the in-stock variant with the most stock; the buyer can
  change it). See open question Q-11 in [10](10-decisions-and-open-questions.md).
- Identical cartons merge into one cart line with `quantity = n`.

### 4.3 Price

- **`sum` mode** ("You pay the carton price on every piece"):
  `price = Σ_blocks per × piecePrice(product)`, where `piecePrice` = the product's **carton** unit price ÷ its `base_qty`.
  If the product has no carton unit, its display unit is used, then its single unit.
- **`fixed` mode:** `price = fixed_price_cents`.
- Then `price = round(price × (1 − extra_discount_bp/10000))`.
- Mixed cartons count toward the minimum order and the free-shipping threshold.

## 5. Cart totals, minimum order and shipping

```
regular_subtotal = Σ lines (q × p)            (mixed lines: q × carton price)
discount         = Σ offer savings
subtotal         = regular_subtotal − discount
shipping         = see table below
tax              = see §6
total            = subtotal + shipping + tax
```

- **Minimum order:** checkout is allowed only when `subtotal ≥ minimum` (`[$250]`). The cart shows "Add $X more to
  check out" and a progress bar of `subtotal / minimum`.
- After the minimum is met, the bar measures `subtotal / free_shipping` (`[$500]`). It shows "Add $X more for free
  shipping", then "Free shipping unlocked".

| Method | Price | Availability |
|---|---|---|
| Ground (3–5 business days) | `0` if `subtotal ≥ free_shipping`, else `ground` (`[$25.00]`) | Always |
| Express (1–2 business days) | `express` (`[$45.00]`), never free | Hidden if any line is `ground_only` (perfume) |
| Pick up at the warehouse | `0`; ready next business day | Only if `pickup_enabled` |

## 6. Tax

- An order is **tax-exempt** when the company has a **current resale certificate** at placement: `accepted` and not
  expired. The cart shows "Exempt with your resale certificate" and tax $0.00.
- If there is no current certificate:
  - if `tax.charge_tax_without_certificate` is on, then `tax = round(subtotal × rate(state))`, where `state` is the ship-to state
    (for pickup, the warehouse state) and the rate comes from `tax_rates`;
  - if it is off, tax is 0. This is a business risk, so the setting defaults to on.
- In v1 only merchandise is taxed (shipping taxability varies by state; see Q-13 in [10](10-decisions-and-open-questions.md)). Automated tax (for example Stripe Tax) is
  Phase 2.
- At checkout the buyer confirms: "By placing the order you confirm these items are for resale under your certificate on file."

## 7. Stock and holds

| Event | Stock effect |
|---|---|
| Order placed (any method) | Reserve base units per variant (`stock_reserved += q`), with a `stock_reservations` row per variant |
| Card PaymentIntent not confirmed after 60 min | Cancel the order, release the reservations |
| Zelle/check order placed | `hold_expires_at` = end of the business day `hold_business_days` (`5`) business days after placement, in the warehouse time zone |
| 1 business day before the hold ends | Email the buyer ("Your stock is held until …") and the admins |
| Hold expires unpaid | Release the reservations, set `hold_expired_at`, flag the order **Hold expired** in Admin → Orders. The order stays `awaiting_payment`; the admin can cancel it, or extend the hold (which re-reserves if stock allows) |
| Payment confirmed after the hold expired | Re-reserve before moving to `paid`. If stock is short, the admin is warned and must adjust the order or refund |
| Order shipped (or picked up) | `stock_on_hand −= q`, `stock_reserved −= q`, reservations consumed, `stock_movements` reason `ship` |
| Order cancelled | Release any active reservations |
| Admin stock edit | `stock_movements` reason `adjust` / `receive`, with the user and a note |

## 8. State machines

### 8.1 Order

```mermaid
stateDiagram-v2
    [*] --> awaiting_payment: order placed
    awaiting_payment --> paid: payment confirmed (Stripe webhook / admin marks paid or check cleared)
    awaiting_payment --> cancelled: admin cancels / card abandoned
    paid --> packing: Start packing
    packing --> shipped: Mark shipped (carrier + tracking required) / Ready for pickup
    shipped --> delivered: Mark delivered / Mark picked up
    paid --> cancelled: admin cancels (refund recorded)
    packing --> cancelled: admin cancels (refund recorded)
    delivered --> [*]
    cancelled --> [*]
```

| Transition | Who | Side effects |
|---|---|---|
| → `paid` | system (webhook) or admin | `paid_at`, buyer email, team alert (if on), audit |
| `paid` → `packing` | admin, packing-only | `packing_at` |
| `packing` → `shipped` | admin, packing-only | Requires carrier and tracking unless pickup; buyer email with tracking or "ready for pickup"; stock consumed |
| `shipped` → `delivered` | admin, packing-only | `delivered_at` |
| → `cancelled` | admin | Reason required; stock released; for paid card orders the admin records the Stripe refund (refunds are done in Stripe) |

Buyer-facing labels (Account page): `awaiting_payment` → *Awaiting payment*; `paid`/`packing` → *Processing*;
`shipped` → *Shipped*; `delivered` → *Delivered*; `cancelled` → *Cancelled*.
Admin labels: *Awaiting payment*, *Paid · to pack*, *Packing*, *Shipped*, *Delivered*, *Cancelled*.
Progress bar: Placed, Paid, Packed, Shipped, Delivered.

### 8.2 Payments

```mermaid
stateDiagram-v2
    state CardStripe {
        [*] --> processing
        processing --> paid: payment_intent.succeeded
        processing --> failed: payment_intent.payment_failed
        paid --> refunded: charge.refunded
    }
    state Zelle {
        [*] --> waiting
        waiting --> zelle_paid: Mark as paid (confirmation ref)
    }
    state BusinessCheck {
        [*] --> mailed
        mailed --> received: Mark received (check number)
        received --> cleared: Mark cleared
    }
```

- Zelle *paid* and check *cleared* move the order to `paid`. Checks show "In the mail" / "Deposited" stage pills.
- Admins match Zelle payments by the **memo = order number**.

### 8.3 Account application and company

```mermaid
stateDiagram-v2
    [*] --> pending: Apply submitted
    pending --> info_requested: Ask for a document
    info_requested --> pending: buyer uploads the document
    pending --> approved: Approve account
    info_requested --> approved: Approve account
    pending --> declined: Decline
    info_requested --> declined: Decline
    approved --> on_hold: Put on hold
    on_hold --> approved: Reactivate account
    declined --> pending: reapply (new application)
```

- **Approve** needs a current certificate when `tax.require_certificate_to_approve` is on. Effects: welcome email, prices
  visible, `approved_at`.
- **Ask for a document** emails the contact (with the admin's note). **Decline** emails the reason and how to reapply.
- **On hold:** the store can sign in and see prices but cannot order. It is used when a certificate expires (manual in v1; the
  job only marks *Certificate expiring*) or for payment issues.

## 9. Numbers, rankings and helpers

- **Order number:** `LW-` + a zero-padded sequence starting at `[10000]`, assigned in the placement transaction.
- **Best sellers this month:** on the 1st of each month, rank active products for the previous calendar month by
  **reorders** (the number of distinct companies that bought the product in 2 or more orders), ties broken by units sold. Store the top 6
  in `best_seller_rankings`. #1 is "Most reordered".
- **New in the catalog:** products with `new_until ≥ today` (publish date + 30 days when "Show under New" is on).
- **Reorder:** copy a past order's lines (with color splits) into the cart at **today's prices and offers**. Skip archived
  products and cap at available stock, listing what changed in a flash message.
- **Quick order parser:** one line per item, `SKU[,| ] qty [unit]`. Units (case-insensitive, singular or plural): `piece`, `pc`,
  `pack`, `bottle` → single; `display`, `box` → display; `carton`, `case` → carton. A missing unit means the product's
  single unit. Errors per line: unknown SKU, unit not sold, quantity not a multiple of the step, not enough stock. CSV takes the
  same three columns (`sku,quantity,unit`). Products with colors get an even split across in-stock colors, and the buyer can
  edit the split in the cart.

## 10. Worked examples (use as test fixtures)

### 10.1 The design's cart and order LW-10482 (ground shipping)

| Line | Unit | Qty | Regular | Offer | Total | Saving |
|---|---|---|---|---|---|---|
| MX488 Bow and pearl keychain lip gloss | Display of 12 @ $24.00 | 6 | $144.00 | Buy 5 get 1 → (6 − 1) × 24 | **$120.00** | $24.00 |
| #321 Hair beads 9 mm value pack (Pink 24 · Black 24 · Lime 12) | Pack @ $1.00 | 60 | $60.00 | 20% → $0.80 | **$48.00** | $12.00 |
| #238 Jelly hair beads (assorted) | Pack @ $0.60 | 48 | $28.80 | 20% → $0.48 | **$23.04** | $5.76 |
| Mixed carton · lip gloss (MX488 6 · MX4102 6 · MX471 6 · SH188-02 6) | Mixed carton @ $48.00 | 2 | $96.00 | none | **$96.00** | $0.00 |

- `regular_subtotal` = $328.80, `discount` = **$41.76**, `subtotal` = **$287.04**
- Minimum `[$250]` met. Free shipping not reached (`$287.04 < [$500]`, "Add $212.96 more for free shipping").
- Ground `[$25.00]` → **total $312.04**. Express → $332.04. Pickup → $287.04.
- Tax $0.00 (certificate on file).

### 10.2 Offer prices shown on the Sales page

| Product | Regular | Offer | Shown |
|---|---|---|---|
| #313 Hair beads 18 mm | $1.40 / pack | 20% | $1.12 |
| #256 Wood hair beads 18 mm | $0.83 / pack | 20% | $0.66 (0.664 rounds to 0.66) |
| #486 Hair beads 12 mm | $1.00 / pack | 20% | $0.80 |
| emilie Bunny keychain lip oil | `[$24.00]` / display | 15% | `[$20.40]` |
| MX488 / MX4102 display | `[$24.00]` | Buy 5 get 1 | `[$20.00]` effective ("6 for the price of 5") |
| MX488 full carton (60 displays, 720 pcs) | `[$1,440.00]` | Carton price | `[$1,296.00]` |

### 10.3 Buy-5-get-1 hints

| q | Free | Line total @ $24 | Hint |
|---|---|---|---|
| 4 | 0 | $96 | every 6th display is free |
| 5 | 0 | $120 | add 1 more and it is free |
| 6 | 1 | $120 | 1 display free · every 6th display is free |
| 12 | 2 | $240 | 2 displays free · every 6th display is free |

### 10.4 Minimum order

A cart at $180.00 shows "Minimum order [$250]", progress 72%, "Add $70.00 more to check out", and checkout is disabled.

### 10.5 Admin overview, waiting on payment

Unpaid Zelle/check orders LW-10482 $312.04 + LW-10479 $571.20 + LW-10474 $301.48 + LW-10466 $1,440.00 =
**$2,624.72** across 4 payments (2 Zelle, 2 check).

### 10.6 Mixed carton defaults

S = 24, M = 4, so per = 6. Adding MX488 twice and MX4102 twice = 4 blocks = 24 pieces, 2 distinct products → valid.
Adding a 5th distinct product → blocked ("up to 4 products"). 18 of 24 → "Add 6 more pieces to fill it".
