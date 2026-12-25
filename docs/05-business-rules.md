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
| Buyer, company `declined` | No | No. The owner can apply again from the account page (§8.3) |
| Admin / Super admin | Yes | No (staff do not place orders in v1) |

## 2. Selling units and quantities

- Each product has 1–3 **selling units**: `single` (piece, pack or bottle), `display`, `carton`. Each has its own
  `price_cents`, `base_qty`, `order_step` and `min_qty`.
- Stock is counted in **base units** (`products.base_unit`). Ordering `q` selling units needs `q × base_qty` base units.
- **Colors:** for products with color variants, the buyer sets a quantity per color ("Order by color").
  - On `single` units, colors mix freely ("Mix any colors"); for lip products and hair beads, quantities go by the dozen (§4).
  - On `carton` units, each carton holds one color (`one_variant_per_unit`, "One color per carton"). The quantity per color is a
    number of cartons.
- The quantity **of each color** must be a multiple of `order_step`, and the line total ≥ `min_qty`. The steppers move by
  `order_step`.
- A line cannot exceed available stock (`stock_on_hand − stock_reserved`) for any variant. The UI caps the stepper and
  shows "Low stock" when the variant is under its threshold. Taking **less** is always allowed, also when the stock has dropped below
  what would be left in the cart.
- An enabled unit needs a **price above $0** to be published. A draft may miss it.
- **Checkout checks every line again:** the product is active, the unit is on and priced, each color is on, steps and stock fit. A line that
  no longer fits sends the buyer back to the cart with the reason.

## 3. Offers

### 3.1 Eligibility

An offer applies to a cart line when **all** of these hold:

1. Its status is **Active** (not paused, `starts_at ≤ now`, and `ends_at` is null or in the future). The dates of the form are days
   **at the store**: an offer runs from 00:00 on the first day to 23:59:59 on the last, in the warehouse time zone (stored in UTC).
2. Its target matches the line's product: the product id is listed (`products`), or its category is (`category`), or its brand is (`brand`).
3. `unit_scope` is `any` or equals the line's unit type.
4. The line quantity ≥ `min_qty` (when set).

### 3.2 Offers do not combine

When several offers are eligible for the same line, the engine applies **only the one with the largest saving for the buyer**.
Ties go to the offer that ends soonest. Free shipping still applies on top ("Offers do not combine. Free shipping over
`[$500]` still applies.").

### 3.3 Formulas

Let `p` = regular unit price in cents, `q` = quantity in selling units, `lot` = how many units a store orders at a time (12 for a pack of hair
beads, 24 for a box of 24, otherwise 1). Unit prices are rounded **half-up to the cent before** multiplying.

**Every number of an offer counts lots** ([ADR-041](10-decisions-and-open-questions.md)): "$2 off", "from 3" and "buy 5" mean $2 off a dozen, from 3 dozen and
buy 5 dozen for hair beads, just like for a product that has one price for the whole dozen.

| Type | `value` | Effective unit price | Line total | Auto badge |
|---|---|---|---|---|
| `percent` | bp | `round(p × (1 − value/10000))` | `q × unit` | "20% off" |
| `amount` | cents | `(p × lot − value) / lot` | `round(q × (p × lot − value) / lot)` | "$X off" |
| `buy_x_get_one` (X) | X | `p` (shown as `p × X/(X+1)` on Sales cards) | `(q − ⌊q/(lot × (X+1))⌋ × lot) × p` | "Buy X, get 1 free" |
| `carton_price` | cents | `value` (carton unit only) | `q × value` | "Carton deal" |

- **An offer never makes a product free.** An `amount` that is not smaller than the price of a lot does nothing for that product, and the offer form
  refuses it, as it refuses 100% off.
- The line's **saving** = `q × p − line total`. The order's `discount_cents` = Σ savings ("Offers −$41.76").
- **Buy-X-get-1 hints** in the cart: if `q mod (X+1) = X`, show "add 1 more and it is free". Otherwise show
  "every (X+1)th {unit} is free", prefixed by "N {unit}s free ·" when N > 0.

### 3.4 The price the store shows

- Product cards and the product page show what the **smallest order** pays, the same amount the cart charges. An offer whose
  `min_qty` is larger than that does not lower the price; its own line says when it starts: "$18.00 a bottle when you buy 10
  bottles or more".
- The minimum is part of the offer's words wherever it is advertised, also for visitors without prices: "10% off from 10 bottles"
  on cards, "From 10 bottles, until December 31" on Sales, and in the ready text of the home page posters.
- The amount is written the way buyers order: hair beads count in dozens, and so does `min_qty` (3 is "3 dozen"). A minimum that every order
  meets is not mentioned.
- "Lowest price first" and "Highest price first" in the catalog sort by the amount on the card (a dozen of beads), not by the price of one pack.
- On the product page the price of one follows the chosen quantity: 9 bottles × $20.00, 10 bottles × $18.00.

## 4. Sold by the dozen: lip gloss, lip oil and hair beads

These products are sold **by the dozen (or by a box of another number) only**, with no displays or cartons. Only perfume is sold another way (by the bottle or the
carton). There are two ways, set per **category** (`categories.dozen_mode`, Super admin → Categories → "How its products are
sold"):

| Mode | Categories | Price | + adds | Selling unit |
|---|---|---|---|---|
| `whole` "By the dozen or box, one price for all of it" | Lip gloss, Lip oil | for the whole dozen ($24.00 / dozen) | 1 dozen | `single`, `base_qty` 12, `order_step` 1 |
| `each` "By the dozen or box of one color" | Hair beads | per pack ($1.00 / pack) | 12 packs of a color | `single`, `base_qty` 1, `order_step` 12 |
| `off` "Any unit" | Perfume | per selling unit | 1 unit | as set on the product |

- **How many are inside is set per product**: "How many pieces inside?" on the product form, from 2 to 10,000, 12 unless somebody changes it
  (`selling_units.box_qty`, null = 12; [ADR-038](10-decisions-and-open-questions.md)). One product has one number. A dozen is always 12: any other
  number is written out everywhere, "$30.00 a box of 24", "2 boxes of 24", so nobody expects 12 and gets 24. Everything below that says 12 or dozen
  means the number of the product.
- Changing the number: the price of the box is asked for again (`whole`; a price per pack stays), open carts go up to full boxes, the stock is
  counted in the new boxes (240 pieces = 20 dozen = 10 boxes of 24), and orders keep the number they were sold with (`order_lines.lot_qty`,
  `base_qty_per_unit`).
- `App\Services\DozenRule` gives every product of the category, now or added later, that one selling unit and turns its display
  and carton units off.
- **Stock is counted in dozens** for every product sold by the dozen: the product list, the product form (stock, reserved, low-stock
  warning) and "only N dozen in stock" messages. Each color counts its full dozens; loose packs show next to it ("1 dozen + 6
  packs"). A color with fewer than 12 left is out of stock. The database keeps pieces and packs (`stock_on_hand`), so older
  orders and their reservations stay right.
- Offers apply to the unit: 15% off $24.00 is $20.40 a dozen. **"Buy X, get 1 free" counts dozens** in both modes.
- Hair beads: 6 Pink + 6 Black is refused, even though it adds up to 12 packs. A color with 18 left can be ordered once.
- Changing the mode converts prices ($2.00 each ↔ $24.00 a dozen) and open carts (72 pieces ↔ 6 dozen, odd quantities round up).
  It needs a single price on every product of the category. Choosing "Any unit" leaves the products as they are. A product that already counts in
  dozens (`base_unit` = `dozen`) would become 12 dozen, so the change is refused and names the product.
- Moving one product to a category that counts another way converts the price in the product form ($2.00 a piece ↔ $24.00 a dozen) and asks to look at it again.
- Reordering an older order adds the same number of pieces in today's unit, up to full boxes. A note says when that is more than last time.
- Quick order: `MX488, 2 dozen`, `MX488, 24 pieces` and `MX488, 2` all mean two dozen; `238, 4 dozen` and `238, 4` are both 48 packs, `238, 48 packs` too.
  For a box of 24, `2`, `2 boxes`, `2 boxes of 24`, `4 dozen` and `48 pieces` are the same; `3 dozen` (36) and `2 boxes of 12` are refused with the reason.

## 5. Cart totals, minimum order and shipping

```
regular_subtotal = Σ lines (q × p)            (mixed lines: q × carton price)
discount         = Σ offer savings
subtotal         = regular_subtotal − discount
shipping         = see table below
tax              = see §6
total            = subtotal + shipping + tax
```

- **Two rules with a switch each** (Admin → Settings → Orders, [ADR-039](10-decisions-and-open-questions.md)): the smallest order, **off** unless the owner switches it on, and free
  shipping, **on**. A rule that is off is not mentioned anywhere (cart, order bar, home, help, welcome email) and keeps its amount for later. Read both
  through `App\Domain\Pricing\OrderRules`, never from the settings.
- **Smallest order**, when on: checkout is allowed only when `subtotal ≥ minimum` (`[$250]`). The cart shows "Add $X more to
  check out" and a progress bar of `subtotal / minimum`. The checkout page and `POST /checkout` refuse a smaller order too. When off, any cart that is not
  empty can be ordered.
- **Free shipping**, when on: once nothing is missing to the smallest order, the bar measures `subtotal / free_shipping` (`[$500]`) and shows "Add $X more
  and shipping is free". When off, ground shipping costs the same on every order.
- **Products with free shipping** (`products.ships_free`, "Free shipping" on the product form, [ADR-040](10-decisions-and-open-questions.md)): when **every** product in the cart has it, shipping is $0.00,
  the order goes by ground and the checkout does not ask how to send it (no express, no pickup; whatever `shipping_method` is sent along is ignored). One
  other product in the cart brings the normal prices and choices back for the whole order. It does not depend on the free shipping switch, and the
  smallest order still counts.
- The top message is the owner's own text. Settings shows a warning when it still promises a rule that is off.

| Method | Price | Availability |
|---|---|---|
| Ground (3–5 business days) | `0` if every product ships free, or if free shipping is on and `subtotal ≥ free_shipping`, else `ground` (`[$25.00]`) | Always |
| Express (1–2 business days) | `express` (`[$45.00]`), never free | Hidden if any line is `ground_only` (perfume) |
| Pick up at the warehouse | `0`; ready next business day | Only if `pickup_enabled` |

## 6. Tax

- An order is **tax-exempt** when the company has a **current resale certificate** at placement: `accepted` and not
  expired. The cart shows "Exempt with your resale certificate" and tax $0.00.
- If there is no current certificate:
  - if `tax.charge_tax_without_certificate` is on, then `tax = round(subtotal × rate(state))`, where `state` is the ship-to state
    (for pickup, the warehouse state) and the rate comes from `tax_rates` (Admin → Settings → Tax). **A state without a rate blocks the
    order** and tells the buyer why; a state where no tax is due needs the rate 0;
  - if it is off, tax is 0. This is a business risk, so the setting defaults to on.
- In v1 only merchandise is taxed (shipping taxability varies by state; see Q-13 in [10](10-decisions-and-open-questions.md)). Automated tax (for example Stripe Tax) is
  Phase 2.
- At checkout the buyer confirms: "By placing the order you confirm these items are for resale under your certificate on file." Without a
  certificate the sentence ends at "resale".

## 7. Stock and holds

| Event | Stock effect |
|---|---|
| Order placed (any method) | Reserve base units per variant (`stock_reserved += q`), with a `stock_reservations` row per variant |
| Card order still unpaid in Stripe after 60 min | Cancel the PaymentIntent and the order, release the reservations. If the card was charged, the order becomes `paid` instead |
| Zelle/check order placed | `hold_expires_at` = end of the business day `hold_business_days` (`5`) business days after placement, in the warehouse time zone |
| Check marked deposited | The hold lasts at least 5 more business days, so the stock is still there when the check clears. If the hold had expired, the stock is reserved again first |
| 1 business day before the hold ends | Once per hold (an extended hold gets a new warning): email the buyer ("Your stock is held until …") and the admins |
| Hold expires unpaid | Release the reservations, set `hold_expired_at`, flag the order **Hold expired** in Admin → Orders. The order stays `awaiting_payment`; the admin can cancel it, or extend the hold (which re-reserves if stock allows). The store no longer reads "We are holding your products" and gets no payment steps: the home page, the order and the confirmation ask it to write to us before it pays |
| Payment confirmed after the hold expired | Re-reserve before moving to `paid`. If stock is short, nothing changes (the payment stays "to confirm"), the admin is warned and must adjust the order or refund |
| Order shipped (or picked up) | `stock_on_hand −= q`, `stock_reserved −= q`, reservations consumed, `stock_movements` reason `ship` |
| Order cancelled | Release any active reservations |
| Admin stock edit | The **difference** typed in the form is applied to today's stock, so units that shipped while the form was open stay shipped. `stock_movements` reason `adjust` / `receive`, with the user and a note |

## 8. State machines

Every step locks the order row, reads it again and then changes the payment, the order and the stock in one transaction. The back office
sends the status it shows (`expected_status`); if the order or payment has moved on, for example after a double click or because a
colleague was faster, nothing changes and the admin is told.

### 8.1 Order

```mermaid
stateDiagram-v2
    [*] --> awaiting_payment: order placed
    awaiting_payment --> paid: payment confirmed (Stripe webhook / admin marks paid or check cleared)
    awaiting_payment --> cancelled: admin or store cancels / card abandoned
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
| `awaiting_payment` → `cancelled` | a person of the store | Zelle and check orders only, until the store says it sent the money or the check is deposited. Stock released |
| → `cancelled` | admin | Reason required; stock released. The history says what is left to do with the money ("Refund the card in Stripe", "Send $X back to the store"). Refunds are done in Stripe |
| `awaiting_payment`, `paid`, `packing` → `cancelled` | system (webhook) | The **whole** card payment was refunded in Stripe: stock released, nobody packs it. A part refund, or a refund after shipping, changes only the payment |

- **Every cancelled order is emailed to the store**, whoever cancelled it, with the reason an admin wrote and what happens to its money.
- **The total the buyer saw is the total of the order.** The checkout sends `expected_total`; when prices, offers, tax or shipping changed since the page was
  opened, nothing is placed and the page shows the old and the new total.

Labels for the store: `awaiting_payment` → *Waiting for payment*; `paid`/`packing` → *Packing*; `shipped` → *On the way* (or *Ready to pick up*);
`delivered` → *Delivered* (or *Picked up*); `cancelled` → *Cancelled*. The back office tells `paid` (*To pack*) from `packing` (*Packing now*).
Where is my order: Order placed, Payment confirmed, Packing, On the way, Delivered.

### 8.2 Payments

```mermaid
stateDiagram-v2
    state CardStripe {
        [*] --> processing
        processing --> paid: payment_intent.succeeded
        processing --> failed: payment_intent.payment_failed
        failed --> paid: the buyer tries another card
        paid --> refunded: charge.refunded
    }
    state Zelle {
        [*] --> waiting
        waiting --> zelle_paid: The money arrived (confirmation number optional)
    }
    state BusinessCheck {
        [*] --> photo_received: order placed with a photo (stored as waiting)
        photo_received --> received: Mark deposited (check number, read from the photo)
        received --> cleared: Mark cleared
    }
```

- **Zelle and check are offered only when Settings holds a real payee.** The sample text the store starts with (`[payments@…]`, in square brackets) counts as
  empty: the method is not in the checkout, and Settings asks for the payee or to turn the method off. Older orders without a payee say to ask us.
- Zelle *paid* and check *cleared* move the order to `paid`. Checks show "Photo received" / "Deposited" stage pills.
- A check is paid with a **photo** (JPG, PNG or WebP, up to 10 MB), required at checkout. Nothing is mailed. The buyer can replace the
  photo until the check is marked deposited. Check orders placed before this rule can add one from the order page.
- Admins match Zelle payments by the **memo = order number**. The confirmation number is optional.
- **"I sent the money"** (`payments.buyer_sent_at`): the store says it paid by Zelle. It changes no status; the back office shows it on the payment and the
  store cannot cancel the order itself any more.
- **Reminder:** an admin can email a store that the money is not there, or that the photo of its check is not clear, once a day at most for each.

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

- **Apply** asks for no file. A store that has a resale certificate adds it under Business documents, also while it waits for approval.
- **Approve** needs a current certificate only when `tax.require_certificate_to_approve` is on (default off): not rejected, and not expired by its own date or
  the date the admin enters. Effects: welcome email, prices
  visible, `approved_at`.
- **Ask for a document** emails the contact (with the admin's note). **Decline** emails the reason and how to reapply.
- **Reapply:** the owner of a declined store signs in and opens *Apply again*. The form is filled in with the last details, and the
  account, password and EIN stay. It creates a new application for the same company.
- **Renewed certificate:** an approved or on-hold store uploads one under Business documents. Staff are emailed and see it under Customers →
  *Certificate to review*, where they accept it (with its expiry date) or reject it with a reason. The store is emailed either way. Until it is
  accepted, the certificate on file counts. Accepting it does not lift a hold. An admin can ask a store for a new certificate by email, once a day at most.
- **A certificate that ended** changes only the sales tax ([§6](#6-tax)). The store can still order.
- **Invited again:** staff who are invited a second time get a new link and the older one stops working. An admin cannot replace an invitation that only a super admin may cancel.
- **Team:** the owner can invite people once the store is approved and their own email is verified, at most 20 an hour. A pending invitation can be
  cancelled, which ends its link. The owner chooses what the person may do: order only, or the same as the owner. A removed member can be invited again and keeps the same account, if its email address was verified; otherwise a new
  account is made.
- **Email address:** changing it needs the password. The old address gets a notice, and the new one has to be verified before the next order.
- **Certificates:** a store can have at most 5 waiting for review.
- **On hold:** the store can sign in and see prices but cannot order. It is used when a certificate expires (manual in v1; the
  job only marks *Certificate expiring*) or for payment issues.

## 9. Numbers, rankings and helpers

- **Order number:** `AW-` + a sequence starting at `[10000]`, assigned in the placement transaction. Older orders keep `LW-`; the count goes on from them.
- **Best sellers this month:** on the 1st of each month, rank active products for the previous calendar month by
  **reorders** (the number of distinct companies that bought the product in 2 or more orders), ties broken by units sold. Store the top 10
  in `best_seller_rankings`. When the ranking is shorter, the home page fills it up to 10 with the products that sold best since the start of last month (`BestSellers`). #1 is "Most reordered".
- **Sales** (admin overview): the money that came in today, this calendar month, the last one and this calendar year, in the time zone of the store.
  - A payment counts **once it is confirmed, on that day**, not on the day of the order: a card when Stripe charged it, Zelle when an admin marks it
    paid, a check when an admin marks it cleared. A check that is only deposited does not count yet.
  - The amount is what the store paid: the order total with shipping and tax, less refunds made in Stripe.
  - A cancelled order is no sale, even if it was paid: its money goes back. Refunds and cancellations lower the period in which the order was paid.
  - Each amount is compared with **the whole period before it**: yesterday, the month before, last year. That is also so while the current one is still
    running (the owner's choice), so today, this month and this year usually show a decrease until they are nearly over.
  - Without sales in the earlier period the change is shown as 0%.
  - "Orders today" on the same screen is something else: every order placed today, paid or not.
- **Visitors:** every visitor counts **once a day**, and a month is the sum of its days (somebody who comes on 3 days counts 3 times).
  - People with an account count by their account, on all their devices together. Guests count by their IP address, so people behind one
    connection are one guest (with IPv6: the first half of the address).
  - A guest who signs in later that day counts only as their account, and their address is not a new guest after they sign out.
  - Staff and search engine robots are not counted. Days follow the time zone of the store.
  - The page compares the last 7 or 30 days, or this year until today, with as many days before. It compares nothing until people were counted on all of those days.
  - A visit is a `GET /api/session` of the React app: opening the site, or coming back to its tab.
- **New in the catalog:** products with `new_until ≥ today` (publish date + 30 days when "Show under New" is on).
- **Reorder:** copy a past order's lines (with color splits) into the cart at **today's prices and offers**. Skip archived
  products and cap at available stock, listing what changed in a flash message.
- **Category numbers:** a category shows the count and photos of its own products and of its sub-categories. A category with nothing to buy is not shown in the store.
- **Packing slip:** amounts per color are written the way they are packed ("White 2 dozen"), not in packs.
- **Quick order parser:** one line per item, `SKU[,| ] qty [unit]`. Item numbers may hold any character (`AB/12.5`); only a header line
  ("SKU, quantity") is skipped, and every other line is reported. Units (case-insensitive, singular or plural): `piece`, `pc`,
  `pack`, `bottle` → single; `dozen`, `dz` → 12 singles; `display`, `box` → display, or the box of a product sold by the box (`2 boxes of 24`); `carton`, `case` → carton. A number without a unit counts what the
  product is ordered by: dozens for everything sold by the dozen, bottles for perfume. Errors per line: unknown SKU, unit not sold, quantity not a multiple of the step, not enough stock. CSV takes the
  same three columns (`sku,quantity,unit`). Products with colors get an even split across in-stock colors, and the buyer can
  edit the split in the cart. The split goes in full steps (a dozen of each bead color) and skips colors without enough stock.

## 10. Worked examples (use as test fixtures)

### 10.1 The example cart and order LW-10482 (ground shipping)

| Line | Unit | Qty | Regular | Offer | Total | Saving |
|---|---|---|---|---|---|---|
| MX488 Bow and pearl keychain lip gloss | Dozen @ $24.00 | 6 | $144.00 | Buy 5 dozen get 1 → 5 × $24.00 | **$120.00** | $24.00 |
| #321 Hair beads 9 mm value pack (Pink 24 · Black 24 · Lime 12) | Pack @ $1.00 | 60 | $60.00 | 20% → $0.80 | **$48.00** | $12.00 |
| #238 Jelly hair beads (assorted) | Pack @ $0.60 | 48 | $28.80 | 20% → $0.48 | **$23.04** | $5.76 |
| MX471 Flower strap moisturizing lip gloss | Dozen @ $24.00 | 4 | $96.00 | none | **$96.00** | $0.00 |

- `regular_subtotal` = $328.80, `discount` = **$41.76**, `subtotal` = **$287.04**
- Minimum `[$250]` met, when it is on. Free shipping not reached (`$287.04 < [$500]`, "Add $212.96 more for free shipping").
- Ground `[$25.00]` → **total $312.04**. Express → $332.04. Pickup → $287.04.
- Tax $0.00 (certificate on file).

### 10.2 Offer prices shown on the Sales page

| Product | Regular | Offer | Shown |
|---|---|---|---|
| #313 Hair beads 18 mm | $1.40 / pack | 20% | $1.12 |
| #256 Wood hair beads 18 mm | $0.83 / pack | 20% | $0.66 (0.664 rounds to 0.66) |
| #486 Hair beads 12 mm | $1.00 / pack | 20% | $0.80 |
| emilie Bunny keychain lip oil | `[$24.00]` / dozen | 15% | `[$20.40]` |
| MX488 / MX4102 | `[$24.00]` / dozen | Buy 5 dozen get 1 | `[$20.00]` effective ("6 dozen for the price of 5") |
| Afnan 9pm carton (24 bottles) | `[$540.00]` | Carton price | `[$486.00]` |

### 10.3 Buy-5-get-1 hints

For a unit sold one by one, here a $24 display. Products sold by the dozen use the same table with dozens: "1 dozen free ·
every 6th dozen is free".

| q | Free | Line total @ $24 | Hint |
|---|---|---|---|
| 4 | 0 | $96 | every 6th display is free |
| 5 | 0 | $120 | add 1 more and it is free |
| 6 | 1 | $120 | 1 display free · every 6th display is free |
| 12 | 2 | $240 | 2 displays free · every 6th display is free |

### 10.4 Minimum order

Switched on, a cart at $180.00 shows "Add $70.00 more to check out", progress 72%, and checkout is disabled. Switched off, the same cart goes to
checkout.

### 10.5 Admin overview, waiting on payment

Unpaid Zelle/check orders LW-10482 $312.04 + LW-10479 $571.20 + LW-10474 $301.48 + LW-10466 $1,440.00 =
**$2,624.72** across 4 payments (2 Zelle, 2 check).

### 10.6 Dozens

| Order | Result |
|---|---|
| MX488 6 dozen | accepted: $120.00, 1 dozen free, 72 pieces of stock |
| #321 Pink 12 · Black 24 | accepted, 36 packs |
| #321 Pink 6 · Black 6 | refused: "… (Pink) is sold by the dozen: 12, 24, 36 packs and so on." |
| #321 Orange 24 with 18 in stock | refused: "only 1 dozen in stock"; the stepper stops at 12 |

## 11. Home page: posters and category pictures

- **Posters** belong to an offer. One shows only when it is switched on, its offer is live, and at least one product of the offer is in the store. Pausing or ending the offer
  takes the poster away; there is no separate date. Without posters the area is gone.
- A **ready** poster writes itself from the offer: "20% off", "all hair beads", "From $5.76 a dozen, until December 31". Every part can be replaced by own words. The price is sent only
  to people who may see prices. The button opens the category, brand or product of the offer, or the Sales page.
- An **own** poster is two pictures (computer and phone) with a description for screen readers.
- **Category pictures** stand under the posters, the same before and after signing in. Without a poster they come first. All their words are in the picture, and a press opens the products of the category.
  At most 12. Each has a wide picture for computers (2576 × 880), a tall one for phones (1080 × 1350) and a description for screen readers. A category that is hidden takes its picture
  along. Without pictures the area is gone.
- A store starts with three pictures that come with the platform: perfume, lip gloss and hair beads (`HomePicturesSeeder`, files in `backend/database/seeders/images/home`). They are
  added once, when the store has no picture yet.
- **The picture of all products** stands above "I want to look first", for visitors. The ready one is `frontend/src/assets/all-products.webp` and shows products that were active on
  24 December 2026. Admins and super admins can put an own picture there (1500 × 720) and go back to the ready one. It does not change by itself when products come or go.
- **Until an admin opens Admin → Home page** the store makes the posters by itself, one for each of the first four live offers of the Sales page. Opening
  the page saves these as a start (`home.started`), and from then on only the saved ones show.
- A new offer gets a poster when "Show a poster on the home page" is on.
- **Top message:** at most 80 letters. With a last day it leaves at midnight after that day, in the time zone of the store. A link to a category or product that is not in the store any more
  is left out; the message stays.
