# 04 — Data Model

Conventions:

- Primary keys are `bigint` auto-increment `id`. Every table has `created_at`/`updated_at` unless noted.
- **Money** is stored as integer **cents** (`*_cents`). **Percentages** are stored in basis points (`*_bp`, 2000 = 20%).
- Enums are PHP backed enums, stored as `string` columns.
- Order data is **snapshotted**, so later edits to a product, price or address never change a placed order.

## 1. Entity-relationship overview

```mermaid
erDiagram
    COMPANIES ||--o{ USERS : "has team"
    COMPANIES ||--o{ ACCOUNT_APPLICATIONS : submits
    COMPANIES ||--o{ BUSINESS_DOCUMENTS : uploads
    COMPANIES ||--o{ ADDRESSES : has
    COMPANIES ||--o{ ORDERS : places
    USERS ||--o| CARTS : owns
    CARTS ||--o{ CART_LINES : contains
    CART_LINES ||--o{ CART_LINE_ITEMS : splits
    BRANDS ||--o{ PRODUCTS : makes
    CATEGORIES ||--o{ PRODUCTS : groups
    CATEGORIES ||--o{ CATEGORIES : parent
    PRODUCTS ||--o{ PRODUCT_MEDIA : shows
    PRODUCTS ||--o{ PRODUCT_VARIANTS : "comes in"
    PRODUCTS ||--o{ SELLING_UNITS : "sold as"
    PRODUCT_VARIANTS ||--o{ STOCK_MOVEMENTS : logs
    PRODUCT_VARIANTS ||--o{ STOCK_RESERVATIONS : holds
    OFFERS ||--o{ OFFER_TARGETS : targets
    ORDERS ||--o{ ORDER_LINES : contains
    ORDER_LINES ||--o{ ORDER_LINE_ITEMS : splits
    ORDERS ||--o{ ORDER_EVENTS : history
    ORDERS ||--o{ PAYMENTS : "paid by"
    ORDERS ||--o{ STOCK_RESERVATIONS : reserves
    PRODUCTS ||--o{ BEST_SELLER_RANKINGS : ranked
    USERS ||--o{ AUDIT_LOGS : performs
```

## 2. Accounts

### `companies` (a buyer store; the Cashier billable model)

| Column | Type | Notes |
|---|---|---|
| legal_name | string | |
| display_name | string | "Store name" from the application |
| business_type | enum | `beauty_supply`, `retail`, `salon`, `nail_salon`, `braiding_salon`, `boutique`, `pharmacy`, `convenience`, `online` |
| website | string null | Website or Instagram |
| ein | text (encrypted) | `encrypted` cast; lists show the last 4 digits only |
| phone | string null | |
| status | enum | `pending`, `info_requested`, `approved`, `declined`, `on_hold` |
| approved_at / approved_by | timestamp / fk users null | |
| hold_reason | string null | |
| private_note | text null | Admin-only ("Private note") |
| stripe_id, pm_type, pm_last_four | Cashier columns | One Stripe customer per store |

Index: `status`. The customer list status is **derived**: `on_hold` → On hold; else if the current certificate expires within
`[60]` days, or ran out → Certificate expiring; else Active. A store that never had one is Active.

### `users`

| Column | Type | Notes |
|---|---|---|
| name, email, password, email_verified_at, remember_token | | Fortify/starter-kit columns |
| role | enum | `buyer`, `admin`, `super_admin` |
| admin_scope | enum null | `packing` = "Admin · packing only" |
| company_id | fk companies null | Required for buyers |
| company_role | enum null | `owner`, `member` |
| last_login_at | timestamp null | |

### `account_applications`

| Column | Type | Notes |
|---|---|---|
| company_id | fk | A declined company can reapply, which adds a new row |
| submitted_by | fk users | |
| status | enum | `pending`, `info_requested`, `approved`, `declined` |
| checklist | json | `{ein_matches: bool, certificate_valid: bool, storefront_address: bool}` |
| decision_note | text null | Reason sent in the decline or document-request email |
| decided_by / decided_at | fk users null / timestamp null | |
| submitted_at | timestamp | Used for "Oldest waiting N days" |

### `business_documents`

| Column | Type | Notes |
|---|---|---|
| company_id | fk | |
| type | enum | `resale_certificate` (more types later) |
| disk, path, original_name, mime, size_bytes | | Private disk |
| issuing_state | char(2) null | |
| expires_at | date null | "Expires [MM/YYYY]" |
| status | enum | `pending_review`, `accepted`, `rejected`, `expired` |
| reviewed_by / reviewed_at | | |

The **current certificate** is the latest `accepted` one whose `expires_at` has not passed.

### `addresses`

`company_id`, `label`, `recipient`, `line1`, `line2`, `city`, `state` (char 2), `zip`, `phone`, `is_default`,
`is_storefront` (the address checked during the application).

### `team_invitations`

`email`, `company_id` (null for staff invites), `role`, `company_role`, `admin_scope`, `token_hash`, `invited_by`,
`expires_at`, `accepted_at`.

## 3. Catalog

### `brands`

`name`, `slug` (unique), `logo_path` null (the initial letter is used without a logo), `website`, `origin_country`, `about` (text),
`show_in_strip` (bool), `sort`. `website`, `origin_country`, `about` and `show_in_strip` are left from the first design: no screen fills or shows them now.

### `categories`

| Column | Type | Notes |
|---|---|---|
| parent_id | fk categories null | "Inside another category" |
| name, slug | string | slug unique |
| tile_color | enum | `mint` #CDEFE3, `peach` #FCDCC5, `butter` #F6EBB5, `sky` #D3E6F7, `blush` #F9D3DF, `sage` #E3E8D0. Not used by the new design; new categories get the default |
| cover_path | string null | |
| show_on_home | bool | Not used by the new design: the home page shows every category |
| dozen_mode | enum | `off`, `whole` (one price for the dozen or box: Lip gloss, Lip oil), `each` (a dozen or box at a time, priced each: Hair beads), see [05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads) |
| is_active, sort | | |

### `products`

| Column | Type | Notes |
|---|---|---|
| brand_id, category_id | fk | |
| name, slug | string | slug unique |
| item_number | string unique | "Item number" / SKU (for example `MX488`, `321`, `SH188-02`) |
| description | text | |
| base_unit | enum | `piece`, `pack`, `bottle`, `dozen`: the smallest thing stock is counted in. `dozen` is a box of 12 that is never split; it is refused in a category sold by the dozen, where `base_unit` names what one dozen is made of |
| status | enum | `draft`, `active`, `archived` |
| ground_only | bool | Perfume (flammable). Blocks Express |
| ships_free | bool | An order with only such products pays no shipping ([05 §5](05-business-rules.md#5-cart-totals-minimum-order-and-shipping)) |
| new_until | date null | "Show under New in the catalog" = published_at + 30 days |
| low_stock_threshold | int | In base units ("Warn me when stock is under") |
| attributes | json | Details tab: for example `bead_size_mm`, `material`, `best_for`, `concentration`, `size_ml`, `for`, `scent`, `made_in` |
| packaging | json | Packaging tab: bottle, box, carton, barcode, … |
| shipping_notes | json null | Overrides for the Shipping tab |
| scent_notes | json null | `[{title, notes, color}]` for perfume "How it smells" |
| published_at | timestamp null | |

Indexes: `status`, `(category_id, status)`, `(brand_id, status)`, full-text on `name, item_number` (used by the Scout database driver).

### `product_media`

`product_id`, `path`, `alt`, `sort` (0 = cover). Conversions are generated by a job.

### `product_variants`

| Column | Type | Notes |
|---|---|---|
| product_id | fk | |
| name | string | "Pink", "Hot pink", or "Default" for products without colors |
| hex | char(7) null | Swatch |
| stock_on_hand | int | Base units physically in the warehouse |
| stock_reserved | int | Base units held by unpaid or unshipped orders |
| is_active, sort | | |

Unique `(product_id, name)`. Available = `stock_on_hand − stock_reserved`. *Low stock* when available is below the product's
`low_stock_threshold` split across its active variants (or a per-variant override later).

### `colors`

`name` (unique), `hex`, `code` (unique, 2 to 6 letters or digits, for item numbers: `PNK`). The owner's own list for the product form. Products copy the name
and the dot into `product_variants`, so changing this list never changes a product.

### `selling_units`

| Column | Type | Notes |
|---|---|---|
| product_id | fk | |
| type | enum | `single` (piece or pack), `display`, `carton` |
| label | string | "Pack", "Piece", "Bottle", "Display of 12", "Carton of 60 displays" |
| base_qty | int | Base units in one selling unit (display of 12 = 12; carton of 60 displays = 720) |
| price_cents | int | Regular wholesale price per selling unit |
| box_qty | int null | Pieces in one dozen or box, for products sold that way. Null = 12 ([05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads)). A single unit counts as sold by the box when `base_qty` or `order_step` equals it |
| order_step | int | Quantity increments in the cart (12 for hair beads). Default 1 |
| min_qty | int | Default 1 |
| one_variant_per_unit | bool | `true` for cartons ("One color per carton") |
| is_enabled, sort | | |

Unique `(product_id, type)`.

### `stock_movements` (append-only)

`variant_id`, `delta` (±base units), `reason` (`receive`, `adjust`, `reserve`, `release`, `ship`, `return`), `order_id` null,
`user_id` null, `note`, `created_at`.

### `stock_reservations`

`order_id`, `variant_id`, `quantity` (base units), `expires_at` null (Zelle/check hold deadline), `released_at` null,
`consumed_at` null (set when shipped).

## 4. Pricing and offers

### `offers`

| Column | Type | Notes |
|---|---|---|
| name | string | Admin-only name ("Holiday hair beads") |
| badge | string null | Null means an automatic badge ("20% off", "Buy 5, get 1 free", "Carton deal") |
| type | enum | `percent`, `amount`, `buy_x_get_one`, `carton_price` |
| value | int | percent → bp; amount → cents off what a store orders at a time (a dozen of beads, a bottle, a carton); buy_x_get_one → X (buy X get 1); carton_price → cents |
| min_qty | int null | Minimum quantity, counted the same way: 3 = 3 dozen of beads or 3 bottles |
| target_type | enum | `products`, `category`, `brand` |
| unit_scope | enum | `any`, `single`, `display`, `carton` |
| starts_at, ends_at | timestamp null | |
| show_on_sales | bool | |
| mention_in_top_bar | bool | Not used by the new design: an offer gets a poster instead (`home_posters`) |
| paused_at | timestamp null | |
| created_by | fk users | |

Status is computed: `paused_at` → Paused; `now < starts_at` → Scheduled; `ends_at < now` → Ended; else Active.

### `offer_targets`

`offer_id`, `target_id` (a product, category or brand id, depending on `offers.target_type`). Unique `(offer_id, target_id)`.

## 5. Cart and orders

### `carts`

`user_id` (unique: one open cart per user), `company_id`, `updated_at`.

### `cart_lines`

| Column | Type | Notes |
|---|---|---|
| cart_id | fk | |
| product_id | fk | |
| selling_unit_id | fk | |
| quantity | int | Selling units, all colors together |

### `cart_line_items`

| Column | Type | Notes |
|---|---|---|
| cart_line_id | fk | |
| product_id | fk | |
| variant_id | fk | |
| quantity | int | Selling units of this color (they add up to `cart_lines.quantity`) |

### `orders`

| Column | Type | Notes |
|---|---|---|
| number | string unique | `AW-10482` (sequence starts at `[10000]`; older orders keep `LW-`) |
| company_id, placed_by | fk | |
| status | enum | `awaiting_payment`, `paid`, `packing`, `shipped`, `delivered`, `cancelled` |
| payment_method | enum | `card`, `zelle`, `check` |
| regular_subtotal_cents | int | Before offers |
| discount_cents | int | "Offers −$41.76" |
| subtotal_cents | int | After offers |
| shipping_method | enum | `ground`, `express`, `pickup` |
| shipping_cents | int | |
| tax_rate_bp / tax_cents | int | 0 when exempt |
| tax_exempt | bool | A valid certificate was on file at placement |
| total_cents | int | |
| ship_to | json | Address snapshot (or warehouse pickup) |
| po_number, warehouse_note | string null | |
| carrier, tracking_number | string null | Required to mark shipped (except pickup) |
| hold_expires_at | timestamp null | Zelle/check stock hold |
| hold_expired_at | timestamp null | Set by the job; admin decides to cancel or extend |
| placed_at, paid_at, packing_at, shipped_at, delivered_at, cancelled_at | timestamps | |
| cancel_reason | string null | |

Indexes: `(status, placed_at)`, `(company_id, placed_at)`, `placed_at`, `payment_method`.

### `order_lines`

| Column | Type | Notes |
|---|---|---|
| order_id | fk | |
| kind | enum | `single`. `mixed` only on orders placed before mixed cartons were removed ([ADR-018](10-decisions-and-open-questions.md)) |
| product_id | fk null | Kept for reorder and analytics |
| product_name, brand_name, item_number, image_path | snapshot | |
| unit_type, unit_label | snapshot | "Display of 12 · 1 free" |
| quantity | int | |
| base_qty_per_unit | int | Snapshot, for picking |
| lot_qty | int null | Snapshot: units in one dozen or box when the price is per pack (12 or 24 for hair beads), else 1. Null on orders before 25 December 2026, which were always by 12 |
| unit_price_cents | int | Regular price per unit at placement |
| free_units | int | Buy-X-get-1 free units |
| line_regular_cents | int | quantity × unit_price |
| line_total_cents | int | After the offer |
| offer_id | fk null; offer_label string null | |

### `order_line_items`

`order_line_id`, `product_id`, `variant_id`, `product_name`, `variant_name`, `quantity` (same meaning as in `cart_line_items`).

### `order_events`

`order_id`, `from_status` null, `to_status`, `actor_id` null (system), `note`, `created_at`. This drives the 5-step progress bar
and the audit trail.

### `payments`

| Column | Type | Notes |
|---|---|---|
| order_id | fk | |
| method | enum | `card`, `zelle`, `check` |
| status | enum | card: `processing`, `paid`, `failed`, `refunded`; zelle: `waiting`, `paid`; check: `waiting` (photo received), `received` (deposited), `cleared` |
| amount_cents | int | |
| reference | string null | Zelle confirmation (optional) or check number (required) |
| check_photo | string null | Path on the private disk. Required at checkout; empty on check orders placed before December 2026 |
| stripe_payment_intent_id | string null unique | |
| card_brand, card_last4 | string null | From the PaymentIntent's charge |
| refunded_cents | int | default 0 |
| buyer_sent_at | timestamp null | Zelle: the store pressed "I sent the money" |
| received_at, confirmed_at | timestamp null | |
| confirmed_by | fk users null | |

Indexes: `(status, confirmed_at)` for the sales figures, `(method, created_at)` for the list of card payments.

### `processed_webhooks`

`id` (Stripe event id, primary key), `type`, `processed_at`. Used for idempotency.

## 6. Content, settings and analytics

### `top_bar_messages`

`text_desktop` and `text_mobile` (the same text now, at most 80 letters on the form), `link_target` (`none`, `sales`, `catalog`, `category`, `product`,
`apply`), `link_id` null (the category or product), `link_text`, `ends_at` null (the end of the last day at the store), `color` (always `ink` for new
messages), `is_live`, `show_everywhere`, `published_at`, `unpublished_at`, `published_by`. The newest row is the current message; it shows while it is live and
`ends_at` has not passed. Earlier rows make up "Earlier messages".

### `home_posters`

`offer_id` (fk, cascade), `kind` (`ready` words and product photos, `own` pictures), `look` (`purple`, `pink`, `gold`), `big`, `name`, `line`, `button` (null: written from
the offer), `image_path`, `image_phone_path`, `alt` (own pictures), `is_on`, `sort`. See [05 §11](05-business-rules.md#11-home-page-posters-and-category-pictures).

### `home_pictures`

`category_id` (fk, cascade: the category it opens), `image_path` (computer), `image_phone_path` (phone), `alt` (what the picture says), `is_on`, `sort`. It took the place of
`home_photos` (ADR-035).

### `settings`

`group`, `key`, `value` (json), `updated_by`. Unique `(group, key)`. Accessed through the typed `Settings` service, which reads the table once per request.

| Group | Keys (defaults are design placeholders) |
|---|---|
| `store` | legal_name `[Company legal name]`, site_name "AMANA", support_email, support_phone, warehouse_location `[Warehouse district, city]`, timezone `[Warehouse time zone]`, approval_sla_text `[1 business day]` |
| `order_rules` | minimum_enabled `false`, minimum_cents `[25000]`, free_shipping_enabled `true`, free_shipping_cents `[50000]`, ground_cents `[2500]`, express_cents `[4500]`, hold_business_days `5`, pickup_enabled `true`, handling_text "1–2 business days" |
| `payments` | card_enabled, zelle_enabled, zelle_handle `[payments@…]`, zelle_name, check_enabled, check_payable_to |
| `tax` | require_certificate_to_approve `false`, charge_tax_without_certificate `true` |
| `alerts` | new_order `true`, new_application `true`, money_sent `true`, offline_payment_paid `false` |
| `appearance` | palette `purple_gold` |
| `home` | started `false` (the admin has opened Home page), posters_auto `true`, pictures_auto `true`, look_picture `null` (path of the own picture of all products; null = the ready one) (the swipers move by themselves) |
| `calendar` | holidays `[dates]` |

### `tax_rates`

`state` (char 2, unique), `rate_bp`, `updated_by`. A missing row blocks the order, a rate of 0 does not. Used only when an order is **not** tax-exempt (see [05 §6](05-business-rules.md#6-tax)).

### `best_seller_rankings`

`period` (date, first of month), `product_id`, `rank`, `reorder_count`, `units_sold`. Unique `(period, rank)`.

### `site_visits`

`visited_on` (date, in the time zone of the store), `visitor` (`user:{id}` or `ip:{hash}`), `ip_hash` (HMAC-SHA256 of the address with `APP_KEY`),
`kind` (`guest`, `buyer`, `staff`, `signed_in`). Unique `(visited_on, visitor)`. One row per visitor and day, written by `App\Services\Visits`
(see [05 §9](05-business-rules.md#9-numbers-rankings-and-helpers)). Only `guest` and `buyer` rows are counted.

### `audit_logs` (append-only)

`actor_id`, `action` (for example `application.approved`, `payment.marked_paid`, `order.transitioned`, `settings.updated`),
`subject_type`, `subject_id`, `changes` (json before/after), `ip`, `created_at`.

Actions that start with `suspicious.` are written by `App\Support\Suspicious` and deleted after 90 days; the others stay.

**Indexes in general.** MySQL and MariaDB index every foreign key themselves. The others were chosen with `EXPLAIN` on MariaDB with 60,000 orders,
3,000 stores and 150,000 log lines (migration `2026_12_24_000500_add_missing_indexes`): the admin overview needs a quarter of the time. Also there:
`business_documents (type, status, company_id)` and `account_applications (submitted_at)`. Searching inside a text (`LIKE '%…%'`) reads the whole table
by nature: under 0.1 seconds with these numbers.

## 7. Seed data

`DesignCatalogSeeder` loads the catalog shown in the design so staging matches the artboards:

- Brands: A&W Accessories, Afnan, Kayali, Muxi Lumina, Muxi Beauty, SarahHoo, QIAO XI beauty, emilie
- Categories: Lip gloss, Lip oil, Hair beads, Perfume
- Products: MX488, MX4102, MX471, MX425, SH188-02, QIAO XI plush lip gloss, emilie bunny lip oil, beads 238/321/486/313/256, Afnan 9pm Night Out, Kayali Yum Boujee Marshmallow | 81
- The 15 bead colors (Clear … Silver) with hex values
- The design's offers (Holiday hair beads 20%, Muxi Lumina buy 5 get 1, Lip oil launch 15%, MX488 carton deal, Back to school beads, ended)
- Demo stores and orders matching the admin artboards (LW-10420 … LW-10482)

Placeholder prices (`[$24.00]` etc.) are seeded as is and marked in [10](10-decisions-and-open-questions.md).
