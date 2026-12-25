# 02 — Screen Inventory

Every screen of the platform: its route, its React page, who may open it, and what people do there. The look comes from the
[new design canvas](https://claude.ai/artifact/H3G32JLBsDdvcaJjiizv5v) (92 screens, approved by the owner on 24 December 2026, see
[ADR-034](10-decisions-and-open-questions.md)). It replaces the
[first canvas](https://claude.ai/artifact/J4fEaB6cSnWC44ZhKmVCFG). The screens named `Phone-…` are the same routes on a phone, not separate pages (§6).

Conventions:

- Page components live in `frontend/src/pages/…`; `frontend/src/router.tsx` maps each route to its page and to the thunk that loads its data from `GET /api/<same path>`.
- The props of a page are the `Props` type at the top of its file. This document says what a screen is for, not every field.
- "Access" refers to the guards and policies in [06-routes-and-endpoints.md](06-routes-and-endpoints.md).
- Prices are **left out** of the response unless the viewer is an approved buyer or staff.

## 1. Store: open to everybody

| Screen in the design | Route | Page component | What people do there |
|---|---|---|---|
| Main, MainNoOffers | `/` (guest) | `storefront/home` | Posters of the live offers (the area is gone when no offer runs), the title with photos the admin chose, three ways to begin, categories, best sellers, new products, how to start, brands, questions |
| HomeBuyer | `/` (approved store) | `storefront/home` | "Hello, Dana": what needs attention (an order to pay, a certificate that ends), the posters, order again, quick order, categories, best sellers, new products, brands |
| Catalog | `/catalog/{category?}` | `storefront/catalog` | Pictures of the categories, filters (brand, how it is sold, bead size and color where they exist, on sale, in stock), sorting, search (`?q=`), pages. Order from the card |
| ProductColors, ProductPerfume | `/products/{slug}` | `storefront/product` | Photos, the way to buy, a number for every color, the total, the offer in words, details, delivery, "Stores also buy" |
| Brands | `/brands` | `storefront/brands` | All brands from A to Z; one opens the catalog with its products |
| Sales | `/sales` | `storefront/sales` | Every live offer with its last day, filter by kind (`?kind=`), order from the card |
| QuickOrder | `/quick-order` | `storefront/quick-order` | Type item numbers one by one, paste a list, or upload a CSV file. The list is checked and priced before it goes to the cart. Guests see what the page is for |
| Help | `/help` | `storefront/help` | Answers about accounts, ordering, paying and delivery, with the store's own numbers, and how to reach a person |

## 2. Store: accounts

| Screen in the design | Route | Page component | Access | What people do there |
|---|---|---|---|---|
| Apply | `/apply` | `auth/apply` | guest, or the owner of a declined store | "Wholesale registration" in four short steps on one page. No file is asked for (ADR-028) |
| SignIn | `/login` | `auth/login` | guest | Sign in, forgot password, open an account |
| ForgotPassword, ResetPassword | `/forgot-password`, `/reset-password/{token}` | `auth/forgot-password`, `auth/reset-password` | guest | |
| Invitation | `/invitations/{token}` | `auth/invitation` | guest | Make a password and join a store or the team |
| CheckEmail | `/verify-email` | `auth/verify-email` | signed in | Send the link again; also says why a link did not work (`?link=old`, `other`, `wait`) |
| ConfirmPassword | `/confirm-password` | `auth/confirm-password` | signed in | "Is it still you?" before a protected change |
| Pending | `/account` | `account/pending` | a store that is not approved | Where the application stands and what to do now; send a document that was asked for; apply again |
| MyOrders | `/account/orders` | `account/orders/index` | buyer | Filter, open an order, see how to pay, put it in the cart again |
| OrderDetail | `/account/orders/{order}` | `account/orders/show` | same store | What to do now (pay, "I sent the money", add the photo of the check, track the box), where the order is, what was ordered, cancel an unpaid order, print |
| Addresses | `/account/addresses` | `account/addresses` | buyer | Add, change, remove, choose the main one |
| Documents | `/account/documents` | `account/documents` | buyer | Send a resale certificate; see which one counts and until when |
| Team | `/account/team` | `account/team` | buyer; changes: owner of the store | Invite a person and choose what they may do; remove |
| Profile | `/settings/profile` | `settings/profile` | signed in | Name, email and password on one page. `/settings/security` leads here |

## 3. Store: ordering

| Screen in the design | Route | Page component | Access | What people do there |
|---|---|---|---|---|
| Cart | `/cart` | `cart/show` | can order | Change numbers and colors, remove, see how much is missing to the smallest order and to free shipping, when they are on |
| Checkout | `/checkout` | `checkout/show` | can order, cart not empty and at the minimum when there is one | Four numbered steps on one page: where, how (left out when everything ships free), paying, notes. The total stays in view |
| PayCard | `/checkout/orders/{order}/pay` | `checkout/pay` | same store | Stripe Payment Element |
| OrderPlaced | `/orders/{order}/placed` | `checkout/confirmation` | same store | The next step for the chosen way to pay, then what happens |

## 4. Back office

One layout (`layouts/admin-layout`) with a menu in groups. A badge counts what waits: orders, payments, new stores.
"Warehouse lead" (`packing` scope) sees only Orders. The parts marked *super admin* are hidden from admins, and so is every explanation
("How do I…?" and the questions under a page).

One order, store or customer opens through the address (`?selected=`), and the forms of categories, brands and offers through `?edit=new` or
`?edit={id}`, so the back button of the browser closes them.

| Menu | Screen in the design | Route | Page component | What people do there |
|---|---|---|---|---|
| Every day | AdminHome | `/admin` | `admin/overview` | "To do now" in the order to do it, today's numbers, sales of the last 7 days, what sold most, sales by month and year |
| | AdminOrders, AdminOrderDetail | `/admin/orders` | `admin/orders` | Opens on what has to be packed, oldest first. Tick the lines while packing, type the tracking number, send. Print one packing list or all |
| | AdminPayments | `/admin/payments` | `admin/payments` | Zelle: "The money arrived" or remind the store. Checks: look at the photo, deposited, cleared, or ask for a new photo. Cards are for information |
| | AdminStores, AdminStoreReview | `/admin/applications` | `admin/applications` | Read what the store wrote, tick three checks, approve, ask a question or refuse |
| | AdminCustomers, AdminCustomerDetail | `/admin/customers` | `admin/customers` | Search, orders and spending, check a new certificate or ask for one, private note, stop or start a store |
| What you sell | AdminProducts, AdminProductForm | `/admin/products`, `/admin/products/create`, `/admin/products/{product}/edit` | `admin/products/index`, `admin/products/form` | Four numbered steps: what it is, photos, how it is sold and the price, stock. The rest is under "More details". The card of the product shows beside the form |
| | AdminCategories | `/admin/categories` | `admin/categories` | Name, photo, how its products are sold; order with arrows |
| | AdminBrands | `/admin/brands` | `admin/brands` | Name and logo |
| | AdminOffers | `/admin/offers` | `admin/offers` | What kind of offer, on what, from when to when, with a poster or without; the result in one sentence; switch on and off |
| How the store looks | AdminHomePage | `/admin/home-page` | `admin/home/index` | The offer posters and the category pictures: which, in what order, on or off; add or change a picture; the picture of all products |
| | AdminPoster | `/admin/home-page/poster/{poster?}` | `admin/home/poster` | A ready poster (words and color) or two pictures of their own, with a preview for computer and phone |
| | AdminTopMessage | `/admin/top-bar` | `admin/top-bar` | One short message above the store, with a link and a last day |
| | AdminColors *(super admin)* | `/admin/appearance` | `admin/appearance` | Choose one of 9 color sets, try it on the store first |
| Settings and system | AdminSettings | `/admin/settings` | `admin/settings` | Order rules, delivery, ways to pay, sales tax, contact, emails to the team, people who work here |
| | AdminVisitors *(super admin)* | `/admin/visitors` | `admin/visitors` | People of the last 7 days, 30 days or this year beside the days before, and month by month |
| | AdminServer *(super admin)* | `/admin/server` | `admin/server` | Is everything all right; then the numbers. Reloads every 5 s while the tab is in view |
| | AdminBackups *(super admin)* | `/admin/backups` | `admin/backups` | Make a backup, download it after the password. Reloads every 3 s while one runs |
| Help | AdminHelp *(super admin)* | `/admin/help` | `admin/help` | How to do each job, step by step. Others are sent to their first page |

## 5. Shared by every screen

From `GET /api/session` (`App\Support\SessionPayload`, kept in the `session` Redux slice): `auth.user`, `can` (abilities such as `seePrices`,
`order`, `admin`, `superAdmin`), the cart badge and total, `topBar`, `theme` (palette variables), the categories of the menu and the store's public
settings (smallest order, free shipping, ways to pay, contact).

- **Header:** Home, All products, Shop by category, Brands on one side; Wholesale registration (not for signed-in people), Sales, Quick order and Help
  on the other; search, account and cart above. "My account" opens a small menu (`components/lw/account-menu.tsx`): My Store (`/account`; staff: Name and password)
  and Sign out. On phones both are on the account page, from the menu at the bottom.
- **Swipers** (`components/lw/swiper.tsx`, posters and category pictures of the home page): circles in the middle under the picture, one press goes to a picture;
  also by finger, by dragging with the mouse and from the keyboard. They go round in both directions: after the last picture comes the first. They move by
  themselves every 6 seconds and have no pause button (ADR-034); they wait while somebody uses them, and stand still for people who asked their device for less motion.
- **Categories of the home page** (`CategoryTiles` in `components/lw/categories.tsx`, `ArrowSwiper`): four in view, two on a phone, and "All products" at the end. Only people move them:
  with the button on each side, by dragging with the mouse, or with a finger, round in both directions. No circles. The buttons show while the mouse is over the row or the
  keyboard is in it, and always on touch screens. A card has a square photo and its words in the middle.
- **Product rows of the home page** (best sellers, new products; `ProductRow` in `storefront/home`): up to four products stand side by side. From five on the row
  is the same `ArrowSwiper` as the categories: four in view, three on a tablet, one and a part of the next on a phone. The server sends the 10 best sellers
  (docs/05) and at most 12 new products.
- **How to start buying** (only before signing in): three cards, each with a picture of our own page in a drawn phone: the form, the page while we check the store, the cart with the ways to pay
  (two pages in one picture, a little shorter than the real ones).
  The pictures are files in `frontend/src/assets/how-to-start/` (680 × 940, taken at a width of 340 px); take new ones when those pages change. Never one with a price: visitors do not see prices.
- **Brands of the home page** ("Shop by brand", `BrandTiles` in `components/lw/brands.tsx`, `ArrowSwiper`): every brand with something to buy, from A to Z. Six in view, five on a
  narrow computer screen, four on a tablet, two on a phone. A white frame with the logo from Admin → Brands and the name on its lower edge; a brand without a logo shows the photo of a product.
  A press opens the products of the brand.

## 6. On a phone

- Up to 900 px the menu is a bar at the bottom of the screen (ADR-030) and the header keeps the logo, help and search.
- Tables become cards (`DataTable`). Steps, forms and summaries stack; buttons take the full width.
- The cart shows as a bar above the menu while somebody shops: the total and how much is missing.
- The back office has a "Menu" button at the top. Everything works on a phone, including packing.

## 7. Not in the design canvas

`checkout/pay` errors, the 404 page and the printed packing list follow the same components. *Saved lists* (`/account/lists`) stay in phase 2.
