# 01 — Product Requirements

## 1. Vision

Give independent US beauty supply stores, salons, boutiques and pharmacies one place to restock wholesale cosmetics
fast. They can order exactly the unit that fits their shelf (dozen, bottle or carton), see
wholesale prices only after verification, and pay the way small businesses actually pay (card, Zelle, check).
Give the wholesaler's team a simple back office that turns orders into packed, shipped boxes.

### Goals

- A store can apply, be approved, and place its first order within one business day.
- Reordering a past order takes two clicks.
- Every Zelle and check payment is matched to its order, and none ships unpaid.
- The owner can add a product, launch an offer or change what the home page shows without a developer.

### Non-goals (v1)

- Selling to consumers (B2C). The platform is wholesale only, for businesses that resell.
- Markets outside the US, other currencies, or other languages.
- Native mobile apps. The web app is fully responsive.
- Net 30 / invoice terms (Phase 2, asked for later).
- Carrier label purchase or rate shopping. Admins type the carrier and tracking number by hand in v1.

## 2. Roles and personas

| Role | Who | Can do |
|---|---|---|
| **Guest** | Visitor, not signed in | Browse home, catalog, product and sales pages. Prices are hidden. Can apply and sign in. |
| **Pending buyer** | Has applied, not approved yet | Sign in, see application status, browse. Prices stay hidden. Cannot order. |
| **Buyer — owner** | Store owner (`[Buyer name] · Owner`) | Everything a buyer can do, plus manage team members, addresses and business documents. |
| **Buyer — member** | Store staff invited by the owner | Browse with prices, build carts, place orders, see the store's orders. |
| **Admin** | Wholesaler staff | Overview, orders, applications, payments, customers, settings, products, categories, brands, offers, the home page, the top message, and the team (admins and packing-only). |
| **Admin — packing only** | Warehouse lead | Packing queue and order fulfilment steps only (paid → packing → shipped → delivered, tracking, packing lists). |
| **Super admin** | Business owner | Everything an admin can do, plus the colors of the store, the number of visitors, the state of the server, backups and giving, changing or removing the super admin role ([ADR-024](10-decisions-and-open-questions.md)). |

> On the screens the roles are called "Super admin", "Admin" and "Warehouse lead" (packing only).

## 3. Features and user stories

The screens are listed in [02](02-screen-inventory.md). Acceptance criteria (AC) are the testable minimum.

### 3.1 Public storefront

**Home**

- As a guest, I see what the business sells and how to get access, so I can decide to apply.
  - AC: One short message above the store, when an admin wrote one.
  - AC: A poster for every live offer the admin switched on. Without a live offer the area is gone ([05 §11](05-business-rules.md#11-home-page-posters-and-category-pictures)).
  - AC: Under the offers, wide pictures of the categories, chosen by the admin. A press on a picture opens the products of its category (ADR-035).
  - AC: "Everything you need to fill your shelves": three ways to begin (look first, order by item number, open an account).
  - AC: Categories, best sellers of the month, new products, how to start buying in three steps with a picture of each, the brands and the questions stores ask.
- As a buyer, I continue where I stopped.
  - AC: What needs me first: an order to pay, a certificate that ends. Then the posters and the category pictures, the same as for a guest. Then my last orders with "Add these to my cart", quick order, categories, the 10 best sellers
    of the month, new products (30 days after they were added) and the brands.
- As a guest, I never see real wholesale prices.
  - AC: For guests and unapproved buyers the server sends **no price values**. The place of the price says "Sign in to see the price".

**Catalog**

- As a buyer, I find what to restock.
  - AC: Categories with pictures. Filters: brand, how it is sold, bead size and color (only where products have them), on sale, in stock. Sorting: best sellers, newest, price, item number.
  - AC: A card shows the photo, item number, name, number of colors, the offer, the price of one unit and what is inside. A product without colors is ordered on the
    card; one with colors opens its page.
  - AC: Search finds the product name, brand and item number.

**Product page**

- As a buyer, I choose how to buy it and how many of each color.
  - AC: Photos one by one. The ways to buy it, each with its price and what is inside.
  - AC: Every color has a sample, its stock in words and a number field with minus and plus. The total follows. Hair beads go by 12 of a color
    ([05 §4](05-business-rules.md#4-sold-by-the-dozen-lip-gloss-lip-oil-and-hair-beads)).
  - AC: The offer in one sentence with its last day. "What does by the dozen mean?" beside the choice. Perfume says that it travels by road only.
  - AC: Details, how it is packed, delivery, and "Stores also buy".

**Sales**

- As a buyer, I see every live offer in one place: the offers with their last day, a filter by kind, and the products with old and new price.

**Brands and Help**

- AC: All brands from A to Z with the number of products and what they make.
- AC: Answers about accounts, ordering, paying and delivery with the real numbers of the store, and its phone and email once they are filled in under Settings.

### 3.2 Accounts

**Wholesale registration**

- As a store owner, I apply with my business details.
  - AC: One page in numbered parts: the store, the tax number (EIN, explained beside the field), the address, the person and a password. No file is asked for (ADR-028).
  - AC: A required statement that the store buys to sell again.
  - AC: Afterwards I am signed in and see where my application stands. The account is `pending`.
  - AC: Admins receive a "New account application" email if that alert is on.
  - AC: The links to the registration are hidden for people who are signed in, except the owner of a declined store.

**Sign in**

- AC: Email, password (can be shown), "Forgot password?" and a link to open an account. Login is rate limited.
- AC: Signing in opens the home page for an approved store, its application for a store that waits, and the back office for staff.

**My account**

- As a buyer, I follow my orders, see what I owe, and order again.
  - AC: Filters: All / Waiting for payment / Packing / On the way / Delivered, with counts. "See how to pay" for unpaid orders, "Add these to my cart" for all others
    (today's prices and stock).
  - AC: One order says first what to do now, then where it is (five steps), then what was ordered.
  - AC: "I sent the money" on a Zelle order tells the team to look for it. An unpaid order can be cancelled until then ([05 §8.1](05-business-rules.md#81-order)).
  - AC: Addresses, business documents, people in my store (the owner chooses what an invited person may do) and name and password on one page. *Saved lists* is phase 2.

### 3.3 Ordering

**Cart**

- AC: Every line has its colors, the price of one unit, the offer, minus and plus in whole steps, the total and "Remove". "1 of your 6 dozen is free", or how many more are needed.
- AC: The summary says how much is missing to the **smallest order**, then to **free shipping**, each only while the owner has it switched on; then products, savings, shipping, sales tax and total. Below the smallest order the button
  leads back to the products.

**Checkout**

- AC: Step 1, *Where should we send it?*: a saved address or a new one.
- AC: Step 2, *How should it get there?*: Ground (3–5 business days, `[$25.00]`, free over `[$500]` while free shipping is on), Express (1–2 business days, `[$45.00]`), pick up at the warehouse (free, only when it is on).
  Perfume in the cart: ground or pickup. Only products with free shipping in the cart: this step is not there, the order goes by ground for free.
- AC: Step 3, *How do you want to pay?*: Card (Stripe Payment Element on the next page), Zelle (who to send it to and how much), Check (payable to, amount, and a required photo of the
  check; nothing is mailed). Only the methods that are on appear.
- AC: Step 4: own order number and a note for the warehouse, both optional.
- AC: The page after the order says the next step: for Zelle the amount, the address and the order number to write in the memo, each with a copy button, and until when we hold the products.
- AC: Emails: order confirmation (all methods) and payment instructions (Zelle).
- AC: The buyer can add or replace the check photo on the order page until the check is deposited.

**Quick order and order again**

- AC: Item numbers one by one, a pasted list (`MX488, 2 cartons`), or a CSV file with `sku,quantity,unit`. The list is checked first: name, price, what is wrong in words, and similar
  item numbers for a typing mistake. Then all good lines go to the cart.
- AC: A number alone means what the product is ordered by: `238, 4` is 4 dozen.
- AC: "Add these to my cart" copies a past order and says what is not sold any more or out of stock.

### 3.4 Back office: every day

**Today**

- AC: "To do now" in the order to do it: payments to check, orders to pack, new stores, certificates, products that are almost sold out. Each with one button. Nothing to do shows nothing.
- AC: Sales today, the last 7 days, waiting for payment, and people on the site (super admin; admins see new orders). A bar for each of the 7 days and what sold most this week.
- AC: **Sales by month and year**: this month, last month and this year with the number of paid orders and the change. Only confirmed money counts
  ([05 §9](05-business-rules.md#9-numbers-rankings-and-helpers)).

**Orders**

- AC: Opens on what has to be packed, the longest wait first. Tabs: To pack / Waiting for payment / On the way / Delivered / Cancelled / All. Search looks through every order.
- AC: One order: a list to tick while packing, the colors of each line, then who takes the box and the tracking number, and the email to the store. One packing list (PDF) or all of the
  orders to pack in one file.
- AC: The admin can cancel an order with a reason and hold the products of an unpaid order longer.

**Payments**

- AC: Zelle: the order number to look for, "The money arrived" with one more question, or "Not there yet, remind the store". A store that pressed "I sent the money" shows it.
- AC: Check: the photo, the check number, "I deposited it" → "The check cleared", or "The photo is not clear" (the store gets an email).
- AC: The confirmation number of Zelle is optional. A store gets one reminder a day at most.
- AC: Confirming a payment moves the order to packing. Card refunds and disputes are handled in Stripe.

**New stores**

- AC: What the store wrote, a link to the address on a map, the certificate if there is one, three checks to tick (the store is real, the tax number matches, the certificate is readable).
- AC: **Approve** (welcome email, prices turn on), **Ask the store a question** (email), **Refuse** (email with the reason and how to apply again).
- AC: If the setting "Require a resale certificate to approve" is on (it is off by default), Approve needs a valid certificate.

**Customers**

- AC: Search by name or state. Tabs: All / Can’t order / Certificate ends soon / New certificate to check.
- AC: One customer: orders, spending, contact, certificate ("Ask for a new certificate" sends an email, once a day at most), a private note, stop or start the store. A stopped store can look
  but not order.

**Settings**

- AC: Orders (smallest order and free shipping, each with a switch and an amount, how long unpaid products are held), delivery, ways to pay, sales tax with the rate of each state, how stores reach us, emails to the team, and the
  people who work here (invite, choose what they can open, remove).
- AC: Every box says what stores see when it changes. Values drive the cart, checkout, emails and the help page.

### 3.5 Back office: products and how the store looks (admin and super admin)

**Products**

- AC: Four numbered steps: what it is; photos (the first is the cover, arrows change the order); how it is sold and for how much; how many there are, per color. Everything else is under "More details".
- AC: "Free shipping" can be switched on for a product. The store shows it on the card, the product page and the cart line.
- AC: Products sold by the dozen ask how many are inside: 12, or another number like 24. The price, the stock and the warning level follow it.
- AC: "Add a color" shows every color of the owner's list at once: press one or several. A color that is missing is added there with its name and shade,
  and stays for the next product. Arrows change the order of the colors in the store.
- AC: Stock and the warning level are in dozens or boxes for products sold that way. "Put it in the store" or keep it hidden. The card stores will see is beside the form.
- AC: The list has search and tabs (all, in the store, hidden, almost sold out, taken out).

**Categories and brands**

- AC: Category: name, the category it belongs to, how its products are sold (any unit / a dozen or box at one price / a dozen or box of one color) and a photo. Arrows change the order in the menu.
- AC: Brand: name and logo (without a logo the first letter shows). One with products cannot be deleted.

**Offers**

- AC: Three questions: what kind (a lower price, free dozens, a price for the carton), on what (products, a category, a brand), and from when to when. The result is written as one sentence.
  "More rules": only from a number, only one way to buy, own words on the gold label.
- AC: "Show a poster on the home page" makes the poster with the offer. The list shows on, starts later, off and ended, with a switch.

**Home page** *(added in the new design)*

- AC: Which posters show and in what order; a poster shows only on the days of its offer. Ready posters (own words, three colors) or two pictures of their own, for computer and phone.
- AC: Up to 12 category pictures: the category it opens, one picture for computers (2576 × 880) and one for phones (1080 × 1350), and what the picture says. Order, on and off.
  - AC: The picture of all products above "I want to look first" (1500 × 720): the ready one of the platform, or an own one. One press goes back to the ready one.
- AC: Both can move by themselves or stand still. Changes that are not saved yet stay while the admin looks at another page.

**Top message**

- AC: Up to 80 letters, a link (sales, all products, a category, a product, registration) with its words, and a last day after which it leaves by itself. Earlier messages can be used again.

**Colors** *(added; not in the first design)*

- AC: Only the super admin picks one of the 9 color sets. "Try it on the store" shows it only to them. "Use these colors" changes every page at once.

**Visitors** *(added; not in the first design)*

- AC: Only the super admin sees how many people visit the site: the last 7 days, 30 days or this year beside the days before, the new stores and orders of the same days, and a table of the
  last 12 months, each split into signed-in and guests.
- AC: A person with an account counts once a day, whatever device they use. A guest counts once a day per IP address ([05 §9](05-business-rules.md#9-numbers-rankings-and-helpers)).

**Server** *(added; not in the design)*

- AC: Only the super admin sees the server: how much of the processor, the memory and each disk is in use, with a warning when the disk or the memory is 90 % full.
- AC: The page also shows what the server is (machine, operating system, software and their versions), the programs that use the most memory, whether the web server, PHP, the database and the email queue run, and how much room the database, the photos and documents, the backups and the logs take. The numbers update every 5 seconds while the page is open.

**Backups** *(added; not in the design)*

- AC: Only the super admin makes a backup (database, photos and documents) with one button, sees its progress and the list of backups. Nothing is backed up by itself, except the database before an update of the site.
- AC: A download asks for the password every time. The page warns when the last full backup is older than 7 days, and when it does not hold the APP_KEY.
- AC: The page explains how a backup is put back. That is done on the server (`sudo amana restore`), never from the site.

## 4. Notifications (email)

| Trigger | To | Notes |
|---|---|---|
| Application submitted | Buyer + admins (if alert on) | Buyer: "Application received" |
| Document requested | Buyer | Asks for a signed resale certificate upload |
| Application approved | Buyer | Welcome + sign-in link. Prices now visible |
| Application declined | Buyer | Reason + how to apply again |
| Order placed | Buyer + admins (if alert on) | Card: receipt. Zelle/check: payment instructions + hold deadline |
| "I sent the money" pressed (Zelle) | Admins (if alert on) | Look for it in Zelle |
| Payment reminder, or the photo of a check is not clear | Buyer | Sent by an admin, once a day at most |
| Payment confirmed (Zelle/check) | Buyer + admins (if alert on) | Moves to packing |
| Stock hold expiring | Buyer + admins | 1 business day before the hold ends (see [05](05-business-rules.md#7-stock-and-holds)) |
| Order shipped | Buyer | Carrier + tracking number |
| Certificate expiring | Buyer + admins | 30 days before expiry (configurable) |
| New certificate asked for | Buyer | Sent by an admin from Customers, once a day at most |
| Team invitation | Invitee | Admin team or buyer team |
| Email address of an account changed | The old address | The new address gets the verification email |

## 5. Non-functional requirements

- **Performance:** catalog and product pages load in under 2.5 s LCP on 4G mid-range phones. Product images are served responsive (thumb, card, zoom sizes).
- **Easy to understand:** a shop owner who rarely uses a computer can order without help. Plain words, one main button per part of the screen, numbered steps, and an explanation
  beside everything that is hard (EIN, resale certificate, dozen, Zelle).
- **Accessibility:** WCAG 2.2 AA, see [07 §6](07-design-system.md#6-accessibility-rules-mandatory-wcag-22-aa).
- **Security:** see [03-architecture.md §9](03-architecture.md#9-security).
- **Reliability:** order placement and payment confirmation are idempotent. Stripe webhooks are retried safely.
- **Auditability:** every admin action that changes money, status or access is logged with actor and timestamp.
- **Responsive:** every screen, the back office too, works from 390 px to very wide screens without scrolling sideways. Tables become cards on a phone.
  Phones and tablets have the menu at the bottom of the screen (ADR-030).

## 6. Phase 2 (explicitly later)

- Net 30 payment terms for trusted accounts.
- Saved lists (shopping lists) in the buyer account.
- Automated sales-tax calculation (for example Stripe Tax) instead of a manual state rate table.
- Carrier integrations (labels, live rates, tracking webhooks).
- Downloadable invoices (the footer "Invoices" link) and statements.
- External search engine (Meilisearch) if the catalog outgrows the database driver.
