# 06 — Routes and Endpoints

All endpoints are JSON, in `backend/routes/api.php`, served under **`/api`** and grouped by area. The paths in the tables
below are written **without** the `/api` prefix, because they are also the paths of the React screens: the screen
`/account/orders` loads `GET /api/account/orders`. Exceptions: the home screen `/` loads `GET /api/home`, the admin overview
`/admin` loads `GET /api/admin/overview`, and Fortify's endpoints are under `/api/auth/*` (§3).

- **Reads** return the data of the screen (what used to be the Inertia page props).
- **Changes** (`POST/PUT/PATCH/DELETE`) return `{"ok": true}`, optionally with `"redirect": "/path"` (the app opens that
  screen), `"toast": {"type", "message"}`, and for cart changes `cartCount` + `cartQty`. Validation errors are 422
  `{"message", "errors": {field: [..]}}`; a business-rule failure is 422 with a `toast`.
- **Access** failures are 401 (not signed in), 403 with an optional `redirect`, 409 (already signed in, on apply/invitation
  screens), 423 (confirm the password first).
- Files opened in a browser tab stay in `routes/web.php` without the prefix: `GET /documents/{document}/file` (signed) and
  `GET /admin/orders/{order}/packing-slip`, `GET /admin/orders/packing-slips` and `GET /payments/{payment}/check-photo`. Any other page visited on the API host redirects to the React app.

## 1. Middleware groups

| Alias | Class | Rule |
|---|---|---|
| `auth:sanctum`, `verified` | Sanctum / Laravel | Session cookie of the React app (SPA authentication) |
| `guest-only` | `EnsureGuest` | 409 with `redirect` when already signed in. `guest-only:reapply` lets in the owner of a declined store |
| `buyer` | `EnsureBuyer` | `role = buyer` |
| `can-order` | `EnsureCanOrder` | Buyer, company `approved`, email verified |
| `staff:admin` | `EnsureStaff` | Super admin, or admin without the `packing` scope |
| `staff:super` | `EnsureStaff` | `role = super_admin` |
| `staff:fulfilment` | `EnsureStaff` | Admin, super admin, or admin with `packing` scope |
| `throttle:api` | RateLimiter | Every `/api` route: 300 per minute per account, per IP when signed out |
| `throttle:checkout`, `throttle:quick-order` | RateLimiter | 10 and 30 per minute per account. A quick order has up to 300 lines |
| `throttle:open-invitation`, `throttle:staff-invitations` | RateLimiter | 20 per minute per IP; 30 per hour per account |
| `throttle:apply` | RateLimiter | 5 per hour per IP |
| `throttle:login` | RateLimiter | 20 per minute and 100 per hour per IP. Apart from it, 5 wrong passwords close an account for 15 minutes: 422 with `errors.locked` |
| `throttle:password-reset` | RateLimiter | Forgot and reset password together: 6 per minute, 30 per hour per IP |
| `throttle:team-invitations`, `throttle:certificates` | RateLimiter | 20 and 10 per hour per store |

A reached limit answers **429**; the app shows "Too many attempts".

`EnsureStaff`, `EnsureBuyer` and `EnsureCanOrder` run before the order or store in the address is looked up, so a 403 or 404 does not tell which
numbers exist. `EveryRouteTest` reads the list of routes itself: a new route without protection fails there.

## 2. Public storefront

| Method | URI | Controller@action | Page / response |
|---|---|---|---|
| GET | `/` | `Storefront\HomeController@show` | `storefront/home` |
| GET | `/catalog/{category:slug?}` | `Storefront\CatalogController@index` | `storefront/catalog` (query: `q`, `sort`, `brand[]`, `sold_as[]`, `bead_size[]`, `color[]`, `in_stock`, `on_sale`, `page`) |
| GET | `/products/{product:slug}` | `Storefront\ProductController@show` | `storefront/product` |
| GET | `/sales` | `Storefront\SalesController@index` | `storefront/sales` (query: `kind`) |
| GET | `/brands` | `Storefront\BrandController` | `storefront/brands`: brands with a product in the store |

`/help` and `/quick-order` are screens without data of their own: they use the session.

## 3. Auth and apply

| Method | URI | Controller | Notes |
|---|---|---|---|
| GET | `/sanctum/csrf-cookie` | Sanctum | 204; sets the `XSRF-TOKEN` cookie. Called at start-up and after sign-in |
| GET | `/session` | `SessionController` | Shared data of every screen (user, `can`, cart badge, top bar, theme, store rules). Also counts the visitor of the day |
| POST | `/auth/login`, `/auth/logout`, `/auth/forgot-password`, `/auth/reset-password`, `/auth/email/verification-notification`, `/auth/user/confirm-password` | Fortify (headless) | Login answers `{"redirect"}` (`App\Http\Responses\LoginResponse`); the app first opens the page the person asked for (`lib/navigation.ts`), if the account may see it. The screens `/login`, `/forgot-password`, `/reset-password/{token}`, `/verify-email`, `/confirm-password` are React only. `forgot-password` answers the same for every address |
| GET | `/auth/email/verify/{id}/{hash}` | Fortify | Signed link from the email (a browser visit); redirects to `FRONTEND_URL/account?verified=1`. Signed out: to `/login`, and the link goes on after sign-in. A link that does not work goes to `/verify-email?link=`: `old` (older than an hour, changed, or for an earlier address), `other` (another account is signed in) or `wait` (more than 6 tries an hour). With `Accept: application/json` it stays a 403 or 429 |
| GET | `/apply` | `Auth\ApplyController@create` | `auth/apply`; `guest-only:reapply`; `reapply` = the last details of a declined store |
| POST | `/apply` | `Auth\ApplyController@store` | `guest-only:reapply`, `throttle:apply`; a declined store gets a new application on the same account; otherwise creates the company, owner user and application; logs the user in; `redirect: /account` |
| GET | `/invitations/{token}` | `Auth\InvitationController@show` | Accept a team invite and set a password |
| POST | `/invitations/{token}` | `Auth\InvitationController@store` | A removed buyer with a verified address gets the same account back |
| GET/PATCH | `/settings/profile` | `Settings\ProfileController` | Any signed-in user, 10 changes per hour. Body `name`, `email`; a new `email` needs `current_password` |
| PUT | `/settings/password` | `Settings\SecurityController@update` | From the same screen; body `current_password`, `password`, `password_confirmation`. `GET /settings/security` still answers, but no screen uses it |

## 4. Buyer account (`auth`, `buyer`)

| Method | URI | Controller@action | Notes |
|---|---|---|---|
| GET | `/account` | `Account\AccountController@show` | Redirects to orders when approved; otherwise `account/pending` |
| GET | `/account/orders` | `Account\OrderController@index` | `account/orders/index` (query: `status`) |
| GET | `/account/orders/{order}` | `Account\OrderController@show` | policy `view` |
| POST | `/account/orders/{order}/reorder` | `Account\OrderController@reorder` | `can-order`; the toast lists skipped or capped items |
| POST | `/account/orders/{order}/sent` | `Account\OrderController@sent` | "I sent the money" of an unpaid Zelle order; the second time changes nothing |
| POST | `/account/orders/{order}/cancel` | `Account\OrderController@cancel` | Unpaid Zelle and check orders ([05 §8.1](05-business-rules.md#81-order)); otherwise 422 |
| GET/POST/PUT/DELETE | `/account/addresses[/{address}]` | `Account\AddressController` | resource |
| GET | `/account/documents` | `Account\DocumentController@index` | |
| POST | `/account/documents` | `Account\DocumentController@store` | `throttle:certificates`; upload a certificate; moves `info_requested` → `pending`. 422 with 5 waiting |
| GET | `/account/documents/{document}/file` | `Account\DocumentController@file` | Redirects to a 5-minute signed URL |
| GET/POST/DELETE | `/account/team[/{user}]` | `Account\TeamController` | Changes: owner only. POST: body `name`, `email`, `access` (`member` or `owner`), `throttle:team-invitations`, approved store and verified email (`canInvite`) |
| DELETE | `/account/team/invitations/{invitation}` | `Account\TeamController@cancelInvitation` | Owner only; own store, not accepted yet |

## 5. Cart and checkout (`auth`, `buyer`, `can-order`)

| Method | URI | Controller@action | Notes |
|---|---|---|---|
| GET | `/cart` | `Cart\CartController@show` | `cart/show` |
| POST | `/cart/lines` | `Cart\CartLineController@store` | Body: `product_id`, `selling_unit_id`, `items: [{variant_id, quantity}]`. Merges with an identical line |
| PATCH | `/cart/lines/{line}` | `Cart\CartLineController@update` | Body: `quantity` or `items[]`; step and stock validated |
| DELETE | `/cart/lines/{line}` | `Cart\CartLineController@destroy` | |
| POST | `/cart/quick-order/check` | `Cart\QuickOrderController@check` | Body: `lines` (text) **or** `file` (CSV). Reads the list and puts nothing in the cart: product, amount, price, the problem in words and similar item numbers per line |
| POST | `/cart/quick-order` | `Cart\QuickOrderController@store` | The same body; good lines go to the cart. Per-line results in `quickOrder` |
| GET | `/checkout` | `Checkout\CheckoutController@show` | Redirects to `/cart` when the cart is empty or below the minimum (when it is on) |
| POST | `/checkout` | `Checkout\CheckoutController@store` | Body: `address_id` or `new_address{}`, `shipping_method`, `payment_method`, `po_number`, `warehouse_note`, `check_photo` (image, required for checks), `expected_total` (cents on the screen; another total → 422 `checkout`, nothing is placed). Zelle/check: `redirect` to the confirmation. Card: `redirect` to `/checkout/orders/{order}/pay`, whose JSON holds `clientSecret` |
| POST | `/account/orders/{order}/check-photo` | `Account\OrderController@checkPhoto` | `check_photo` (image): add or replace it until the check is deposited |
| GET | `/payments/{payment}/check-photo` | `CheckPhotoController` | Web route: the private photo, for full admins and the store that paid |
| GET | `/checkout/orders/{order}/pay` | `Checkout\CardPaymentController` | `checkout/pay`: `clientSecret`, `publishableKey`, `returnUrl`, `payBy`, `declined` (why the last card failed), `error`. Same PaymentIntent after a reload; `redirect` when the order is already paid or cancelled |
| GET | `/orders/{order}/placed` | `Checkout\ConfirmationController` | `checkout/confirmation`; policy `view`; also the Stripe `return_url`. An unpaid card order gets `redirect` to the pay screen, a cancelled one to the order |

## 6. Admin (`auth`, `admin` unless noted)

| Method | URI | Controller@action | Middleware / notes |
|---|---|---|---|
| GET | `/admin` | `Admin\OverviewController` | |
| GET | `/admin/orders` | `Admin\OrderController@index` | `fulfilment`; query `status` (`pack` when empty; `await`, `shipped`, `delivered`, `cancelled`, `all`), `q` (looks through every order), `selected` (one order) |
| POST | `/admin/orders/{order}/transition` | `Admin\OrderController@transition` | `fulfilment`; body `expected_status` (required: the status on the screen), `carrier`, `tracking`. Marking paid needs `admin` |
| POST | `/admin/orders/{order}/extend-hold` | `Admin\OrderController@extendHold` | Re-reserves stock |
| POST | `/admin/orders/{order}/cancel` | `Admin\OrderController@cancel` | body `reason` (required) |
| GET | `/admin/orders/{order}/packing-slip` | `Admin\OrderController@packingSlip` | `fulfilment`; PDF stream (browser route) |
| GET | `/admin/orders/packing-slips` | `Admin\OrderController@packingSlips` | `fulfilment`; one PDF with every order to pack (browser route) |
| GET | `/admin/applications` | `Admin\ApplicationController@index` | query `tab`, `selected` |
| POST | `/admin/applications/{application}/approve` | `Admin\ApplicationController@approve` | body `checklist{}` |
| POST | `/admin/applications/{application}/request-document` | `…@requestDocument` | body `note` |
| POST | `/admin/applications/{application}/decline` | `…@decline` | body `note` (required) |
| GET | `/documents/{document}/file` | `DocumentFileController` | Browser route, signed for 5 minutes; the link comes with the store, customer or documents screen |
| GET | `/admin/payments` | `Admin\PaymentController@index` | query `tab` |
| POST | `/admin/payments/{payment}/advance` | `Admin\PaymentController@advance` | body `expected_status` (required: the status on the screen), `reference` (required for a check, optional for Zelle); Zelle waiting→paid; check waiting→received (deposited)→cleared |
| POST | `/admin/payments/{payment}/remind` | `Admin\PaymentController@remind` | body `about` (`money` or `photo`); an email to the store, once in 20 hours |
| GET | `/admin/customers` | `Admin\CustomerController@index` | query `status` (`review` = a renewed certificate waits), `q`, `selected` |
| POST | `/admin/certificates/{document}/accept` · `/reject` | `Admin\CustomerController` | Certificates sent after approval; body `expires_at` · `note` (required) |
| PATCH | `/admin/customers/{company}` | `Admin\CustomerController@update` | private note |
| POST | `/admin/customers/{company}/hold` · `/reactivate` | `Admin\CustomerController` | body `reason` (hold) |
| POST | `/admin/customers/{company}/ask-certificate` | `Admin\CustomerController@askCertificate` | Email that asks for a new certificate, once in 20 hours |
| GET | `/admin/settings` | `Admin\SettingsController@edit` | |
| PUT | `/admin/settings` | `Admin\SettingsController@update` | Validated per group; busts the cache. `tax_rates`: `{state: percent}`, null removes a rate |
| POST | `/admin/team/invitations` | `Admin\SettingsController@invite` | Role `super_admin`: only by a super admin |
| DELETE | `/admin/team/invitations/{invitation}` | `Admin\SettingsController@cancelInvitation` | Staff invitations only; role `super_admin`: only by a super admin |
| PATCH | `/admin/team/{member}` | `Admin\SettingsController@updateMember` | Change role, or `remove`. Not your own account; a super admin's account only by a super admin |

## 7. Store content (`auth:sanctum`, `staff:admin`)

| Method | URI | Controller | Notes |
|---|---|---|---|
| GET/POST | `/admin/products`, `/admin/products/create` | `Admin\ProductController` | index / create / store (`status` = `active` or `draft`) |
| GET/PUT/DELETE | `/admin/products/{product}[/edit]` | `Admin\ProductController` | DELETE = archive. Photos and stock are saved with the form (multipart). `media_known[]` and `variants_known[]` are the photos and colors the form was opened with: only those can be taken out, so what a colleague added meanwhile stays |
| GET/POST/PUT/DELETE | `/admin/categories[/{category}]` | `Admin\CategoryController` | |
| POST | `/admin/categories/{category}/move` | `Admin\CategoryController@move` | body `by`: −1 up, 1 down, among categories with the same parent |
| GET/POST/PUT/DELETE | `/admin/brands[/{brand}]` | `Admin\BrandController` | Logo upload |
| GET/POST/PUT | `/admin/offers[/{offer}]` | `Admin\OfferController` | `poster` (yes/no): the offer's ready poster on the home page |
| POST | `/admin/offers/{offer}/toggle` | `Admin\OfferController@toggle` | Pause or resume |
| GET/PUT | `/admin/home-page` | `Admin\HomePageController` | Posters and category pictures; PUT saves order, switches, the pictures and `look` (the picture of all products, null = the ready one) |
| POST | `/admin/home-page/pictures` | `Admin\HomePageController@uploadPicture` | `picture` and `size` (`computer`, `phone` or `look`: all products); answers its path for the next PUT |
| GET | `/admin/home-page/poster/{poster?}` | `Admin\HomePageController@poster` | The offers with their ready words, and one poster to change |
| POST/PUT/DELETE | `/admin/home-page/posters[/{poster}]` | `Admin\HomePageController` | Multipart; `image` and `image_phone` for an own poster |
| GET | `/admin/top-bar` | `Admin\ContentController@topBar` | Current message, earlier ones, categories and products to link to |
| POST | `/admin/top-bar` | `Admin\ContentController@publishTopBar` | body `text` (≤ 80), `link`, `linkId`, `linkText`, `endsOn`, `live`. A new row; earlier rows become history |
| GET/PUT | `/admin/appearance` | `Admin\ContentController` | `staff:super`; body `palette` ∈ the 9 keys. GET sends the variables of every set, to try one |
| GET | `/admin/visitors` | `Admin\VisitorController` | `staff:super`; query `period` (`7`, `30`, `year`): people, the days before, new stores and orders; then the months |
| GET | `/admin/server` | `Admin\ServerController` | `staff:super`; use of processor, memory and disks, and what the server runs |
| GET/POST | `/admin/backups` | `Admin\BackupController` | `staff:super`; list and status, or ask for a backup |
| POST | `/admin/backups/{backup}/{part}/link` | `Admin\BackupController@link` | `staff:super`; body `password`; answers a link for 2 minutes. `part` is `database` or `files` |
| GET | `/admin/backups/{backup}/{part}` (browser route) | `Admin\BackupController@download` | `staff:super`, signed, only for the person who asked |
| GET | `/horizon` | Horizon | gate `viewHorizon` = super admin |

## 8. Webhooks

| Method | URI | Handler | Events |
|---|---|---|---|
| POST | `/stripe/webhook` | Cashier webhook controller, plus a `WebhookReceived` listener (`HandleStripeEvent`) | `payment_intent.succeeded`, `payment_intent.payment_failed`, `charge.refunded` |

The route is registered in `bootstrap/app.php` without a middleware group, so it has no session and needs no CSRF token; Cashier's own routes are off. The signature is verified with the webhook secret; without `STRIPE_WEBHOOK_SECRET` the answer is
403. The payment is read from Stripe again instead of trusting the payload. Processing is idempotent by event id (`processed_webhooks`).

## 9. Policies (summary)

| Policy | Rules |
|---|---|
| `OrderPolicy` | Buyer: `view` own company's orders. Staff: `view` all; `transition` per [05 §8.1](05-business-rules.md#81-order) roles; `cancel` admin, or the store itself before it paid |
| `CompanyPolicy` | Buyer owner: `update` own, `manageTeam`. Admin: `view`, `hold`, `note` |
| `ApplicationPolicy` | Admin: `decide` (not packing-only) |
| `BusinessDocumentPolicy` | Owner/member of the same company or admin: `view`; owner: `create` |
| `PaymentPolicy` | Admin (not packing-only): `advance` |
| `ProductPolicy`, `CategoryPolicy`, `BrandPolicy`, `OfferPolicy` | Admin (not packing-only): all writes. Everyone: `view` active items |
| `SettingsPolicy` | Admin: `update` and the team; the super admin role: super admin only |

## 10. React app conventions

- **Shared data:** `GET /api/session` (see [02 §5](02-screen-inventory.md#5-shared-by-every-screen)), loaded once at
  start-up and after sign-in/out. Admin sidebar counters come from `GET /api/admin/counts`, so they never slow a screen.
- **List + detail screens** (Admin orders, applications, customers): selecting a row changes `?selected=` and keeps the page
  mounted while the new data loads.
- **Thunks:** one API function per endpoint in `frontend/src/features/<area>/<area>Api.ts`, one `createAsyncThunk` per
  function in `<area>Thunks.ts`. Screens load through `createScreenThunk`, changes through `createApiThunk`.
- **Forms** use `useThunkForm`. Server validation errors (from `rejectWithValue`) appear inline next to fields, matching the
  design's labels.
- Endpoint paths are written once, in the `*Api.ts` files.
