# 06 — Routes and Endpoints

All routes are in `routes/web.php`, grouped by area. Pages return `Inertia::render(...)`. Mutations follow the Inertia
pattern: `POST/PUT/PATCH/DELETE` → redirect back with flash and validation errors. The few JSON endpoints are marked
**JSON**.

## 1. Middleware groups

| Alias | Class | Rule |
|---|---|---|
| `auth`, `verified`, `guest` | Laravel / Fortify | Standard |
| `buyer` | `EnsureBuyer` | `role = buyer` |
| `can-order` | `EnsureCanOrder` | Buyer, company `approved`, email verified |
| `admin` | `EnsureAdmin` | `role ∈ {admin, super_admin}` |
| `fulfilment` | `EnsureFulfilmentAccess` | Admin, super admin, or admin with `packing` scope |
| `super-admin` | `EnsureSuperAdmin` | `role = super_admin` |
| `throttle:apply` | RateLimiter | 5 per hour per IP |

## 2. Public storefront

| Method | URI | Controller@action | Page / response |
|---|---|---|---|
| GET | `/` | `Storefront\HomeController@show` | `storefront/home` |
| GET | `/catalog/{category:slug?}` | `Storefront\CatalogController@index` | `storefront/catalog` (query: `q`, `sort`, `brand[]`, `sold_as[]`, `bead_size[]`, `color[]`, `in_stock`, `on_sale`, `page`) |
| GET | `/products/{product:slug}` | `Storefront\ProductController@show` | `storefront/product` |
| GET | `/sales` | `Storefront\SalesController@index` | `storefront/sales` (query: `kind`) |
| GET | `/search/suggest` | `Storefront\SearchController@suggest` | **JSON**: top 8 products/brands for the header search box |

## 3. Auth and apply

| Method | URI | Controller | Notes |
|---|---|---|---|
| GET/POST | `/login`, `/logout`, `/forgot-password`, `/reset-password/{token}`, `/email/verify…` | Fortify (starter kit) | Restyled to the design |
| GET | `/apply` | `Auth\ApplyController@create` | `auth/apply`; `guest` |
| POST | `/apply` | `Auth\ApplyController@store` | `guest`, `throttle:apply`; multipart (certificate); creates the company, owner user, application and document; logs the user in; redirects to `/account` |
| GET | `/invitations/{token}` | `Auth\InvitationController@show` | Accept a team invite and set a password |
| POST | `/invitations/{token}` | `Auth\InvitationController@store` | |

## 4. Buyer account (`auth`, `buyer`)

| Method | URI | Controller@action | Notes |
|---|---|---|---|
| GET | `/account` | `Account\DashboardController` | Redirects to orders when approved; otherwise `account/pending` |
| GET | `/account/orders` | `Account\OrderController@index` | `account/orders/index` (query: `status`) |
| GET | `/account/orders/{order}` | `Account\OrderController@show` | policy `view` |
| POST | `/account/orders/{order}/reorder` | `Account\ReorderController` | `can-order`; flash lists skipped or capped items |
| GET/POST/PUT/DELETE | `/account/addresses[/{address}]` | `Account\AddressController` | resource |
| GET | `/account/documents` | `Account\DocumentController@index` | |
| POST | `/account/documents` | `Account\DocumentController@store` | Upload a certificate; moves `info_requested` → `pending` |
| GET | `/account/documents/{document}/file` | `Account\DocumentController@file` | Redirects to a 5-minute signed URL |
| GET/POST/DELETE | `/account/team[/{user}]` | `Account\TeamController` | Owner only (policy) |

## 5. Cart and checkout (`auth`, `buyer`, `can-order`)

| Method | URI | Controller@action | Notes |
|---|---|---|---|
| GET | `/cart` | `Cart\CartController@show` | `cart/show` |
| POST | `/cart/lines` | `Cart\CartLineController@store` | Body: `product_id`, `selling_unit_id`, `items: [{variant_id, quantity}]`. Merges with an identical line |
| PATCH | `/cart/lines/{line}` | `Cart\CartLineController@update` | Body: `quantity` or `items[]`; step and stock validated |
| DELETE | `/cart/lines/{line}` | `Cart\CartLineController@destroy` | |
| POST | `/cart/mixed-cartons` | `Cart\MixedCartonController@store` | Body: `blocks: [{product_id, variant_id}]`; validates §4 rules |
| POST | `/cart/quick-order` | `Cart\QuickOrderController@store` | Body: `lines` (text) **or** `file` (CSV). Returns per-line errors in the `quickOrder` error bag |
| GET | `/checkout` | `Checkout\CheckoutController@show` | Redirects to `/cart` below the minimum |
| POST | `/checkout` | `Checkout\CheckoutController@store` | Body: `address_id` or `new_address{}`, `shipping_method`, `payment_method`, `po_number`, `warehouse_note`. Zelle/check: redirects to the confirmation. Card: returns to the page with `clientSecret` (Inertia prop) |
| POST | `/checkout/orders/{order}/payment-intent` | `Checkout\PaymentIntentController` | **JSON**: recreates the client secret if the page was reloaded (card orders still `processing`) |
| GET | `/orders/{order}/placed` | `Checkout\ConfirmationController` | `checkout/confirmation`; policy `view`; also the Stripe `return_url` |

## 6. Admin (`auth`, `admin` unless noted)

| Method | URI | Controller@action | Middleware / notes |
|---|---|---|---|
| GET | `/admin` | `Admin\OverviewController` | |
| GET | `/admin/orders` | `Admin\OrderController@index` | `fulfilment`; query `status`, `q`, `selected` |
| GET | `/admin/orders/{order}` | `Admin\OrderController@show` | `fulfilment`; partial reload into the detail panel |
| POST | `/admin/orders/{order}/transition` | `Admin\OrderTransitionController` | `fulfilment`; body `to`, `carrier`, `tracking_number`, `note`. Cancelling needs `admin` |
| POST | `/admin/orders/{order}/extend-hold` | `Admin\OrderHoldController` | Re-reserves stock |
| GET | `/admin/orders/{order}/packing-slip` | `Admin\PackingSlipController` | `fulfilment`; PDF stream |
| GET | `/admin/applications` | `Admin\ApplicationController@index` | query `tab`, `selected` |
| POST | `/admin/applications/{application}/approve` | `Admin\ApplicationDecisionController@approve` | body `checklist{}` |
| POST | `/admin/applications/{application}/request-document` | `…@requestDocument` | body `note` |
| POST | `/admin/applications/{application}/decline` | `…@decline` | body `note` (required) |
| GET | `/admin/documents/{document}/file` | `Admin\DocumentFileController` | 5-minute signed URL |
| GET | `/admin/payments` | `Admin\PaymentController@index` | query `tab` |
| POST | `/admin/payments/{payment}/advance` | `Admin\PaymentAdvanceController` | body `reference`; Zelle waiting→paid; check mailed→received→cleared |
| GET | `/admin/mixed-cartons` | `Admin\MixedCartonRulesController@edit` | |
| PUT | `/admin/mixed-cartons` | `…@update` | Saves settings + category and product switches |
| GET | `/admin/customers` | `Admin\CustomerController@index` | query `status`, `q`, `selected` |
| PATCH | `/admin/customers/{company}` | `Admin\CustomerController@update` | private note |
| POST | `/admin/customers/{company}/hold` · `/reactivate` | `Admin\CustomerHoldController` | body `reason` (hold) |
| GET | `/admin/settings` | `Admin\SettingsController@edit` | |
| PUT | `/admin/settings` | `Admin\SettingsController@update` | Validated per group; busts the cache |
| POST | `/admin/team/invitations` | `Admin\TeamInvitationController@store` | `super-admin` |
| PATCH/DELETE | `/admin/team/{user}` | `Admin\TeamController` | `super-admin`; change role or remove |

## 7. Super admin (`auth`, `super-admin`)

| Method | URI | Controller | Notes |
|---|---|---|---|
| GET/POST | `/admin/products`, `/admin/products/create` | `Admin\ProductController` | index / create / store (`status` = `active` or `draft`) |
| GET/PUT/DELETE | `/admin/products/{product}[/edit]` | `Admin\ProductController` | DELETE = archive |
| POST | `/admin/products/{product}/media` | `Admin\ProductMediaController@store` | Multipart; also `PATCH …/media/order`, `DELETE …/media/{media}` |
| POST | `/admin/products/{product}/stock` | `Admin\StockAdjustmentController` | body `variant_id`, `delta`, `reason`, `note` |
| GET/POST/PUT/DELETE | `/admin/categories[/{category}]` | `Admin\CategoryController` | |
| GET/POST/PUT/DELETE | `/admin/brands[/{brand}]` | `Admin\BrandController` | Logo upload |
| GET/POST/PUT | `/admin/offers[/{offer}]` | `Admin\OfferController` | |
| POST | `/admin/offers/{offer}/toggle` | `Admin\OfferToggleController` | Pause or resume |
| GET | `/admin/top-bar` | `Admin\TopBarController@edit` | |
| POST | `/admin/top-bar` | `Admin\TopBarController@publish` | Creates a new message row; earlier rows become history |
| GET/PUT | `/admin/appearance` | `Admin\AppearanceController` | body `palette` ∈ the 8 keys |
| GET | `/horizon` | Horizon | gate `viewHorizon` = super admin |

## 8. Webhooks

| Method | URI | Handler | Events |
|---|---|---|---|
| POST | `/stripe/webhook` | Cashier webhook controller, plus a `WebhookReceived` listener (`HandleStripeEvent`) | `payment_intent.succeeded`, `payment_intent.payment_failed`, `charge.refunded` |

CSRF is excluded for this route only. The signature is verified with the webhook secret. Processing is idempotent by event id
(`processed_webhooks`).

## 9. Policies (summary)

| Policy | Rules |
|---|---|
| `OrderPolicy` | Buyer: `view` own company's orders. Staff: `view` all; `transition` per [05 §8.1](05-business-rules.md#81-order) roles; `cancel` admin only |
| `CompanyPolicy` | Buyer owner: `update` own, `manageTeam`. Admin: `view`, `hold`, `note` |
| `ApplicationPolicy` | Admin: `decide` (not packing-only) |
| `BusinessDocumentPolicy` | Owner/member of the same company or admin: `view`; owner: `create` |
| `PaymentPolicy` | Admin (not packing-only): `advance` |
| `ProductPolicy`, `CategoryPolicy`, `BrandPolicy`, `OfferPolicy` | Super admin: all writes. Everyone: `view` active items |
| `SettingsPolicy` | Admin: `update` (team section: super admin) |

## 10. Inertia conventions

- **Shared props:** see [02 §5](02-screen-inventory.md#5-shared-ui-every-buyer-page). Admin layout counters are **deferred props**,
  so they never slow the main response.
- **Partial reloads** for list + detail screens (Admin orders, applications, customers): selecting a row requests
  `only: ['selected']`.
- **Prefetch** catalog and product links on hover. **Infinite scroll** in the catalog grid.
- **Forms** use `useForm` with typed data. Server validation errors appear inline next to fields, matching the design's labels.
- Route helpers are typed and generated for TypeScript (whatever the starter kit ships with), so no URLs are hard-coded in components.
