# GraciaBakeHouse application design

GraciaBakeHouse records daily sales using Laravel 13, Livewire 4, and MariaDB through XAMPP. Livewire's `wire:navigate` handles navigation, and the app supports PWA installation.

## Requirements

| ID | Area | Behavior |
|----|------|----------|
| R1 | Sign-in | One shop owner signs in with email and password to access the app. |
| R2 | Products | Create, edit, and delete products with a name, optional text category, cost price, selling price, and stock. Add stock from the product list. |
| R3 | Sales | Record one or more products per sale, one payment method (Cash, Transfer, or QRIS), and an optional note or customer name. The sale date defaults to now and may be set earlier. The cashier rejects future dates. |
| R4 | Stock | Checkout reduces stock automatically and rejects a sale when stock is insufficient. Manual stock additions increase the current quantity. |
| R5 | Corrections | Delete an incorrect sale to restore its stock, then record it again if needed. |
| R6 | Receipts | Print a receipt or share it through Web Share or WhatsApp. |
| R7 | Dashboard | Filter by Today, 7 days, 30 days, This month, or a custom range. Show revenue, profit, sale count, average per sale, a daily chart, five top products, and low stock at or below `LOW_STOCK` (default 5). |
| R8 | Interface | English UI and dates, whole IDR amounts such as Rp 15,000, and mobile-first navigation. |
| R9 | PWA | The manifest and service worker enable installation and an offline fallback page. Recording sales requires a connection. |
| R10 | Implementation | Keep the code small and use dashboard queries without subqueries. |

| R11 | Pre-orders (v2) | Take, edit, pick up and cancel pre-orders per ADR-0002 and ADR-0005. Share an order slip via WhatsApp. |
| R12 | Payments (v2) | One optional deposit and one settlement per order (ADR-0004). Sales may be left unpaid and settled later (ADR-0003). |
| R13 | Customers (v2) | Customer list and detail; search-or-add field in forms (ADR-0006). |
| R14 | Dashboard (v2) | "Right now" figures: Deposits held, Unpaid, Pickups today. |

Out of scope are multiple users and roles, editing sales, discounts, cash change, stock intake history, dark mode, offline data entry, installments, and undoing a settlement.

## Database

| Table | Fields and relationships |
|-------|--------------------------|
| `users` | ID, name, unique email, and password. |
| `products` | ID, name, optional indexed category, unsigned cost price, selling price, and stock. |
| `sales` | ID, indexed `sold_at`, payment method (`cash`, `transfer`, or `qris`), optional note, and unsigned total. |
| `sale_items` | ID, sale ID with cascade delete, nullable product ID with null on delete, recorded product name, selling price, cost price, quantity, subtotal, and signed profit. |

Sale items retain product names and prices so editing or deleting a product preserves earlier sales. Money is stored as integer IDR. Checkout uses a conditional stock decrement inside a database transaction. If any product has insufficient stock, the whole sale and its stock changes roll back.

The dashboard counts sales and sums their totals over the selected range. It joins sale items to sales to aggregate daily revenue and profit, fills missing days with zeros, and ranks products by summed subtotal. The low-stock list sorts qualifying products by stock and shows up to 10. [Profit storage decision](adr/0001-store-profit-at-sale-time.md)

### v2: customers, pre-orders, deposits and settlement

Implements ADR-0002 to ADR-0006. The app is not deployed, so the existing create migration is edited in place and the database rebuilt with `php artisan migrate:fresh --seed`.

```mermaid
erDiagram
    customers ||--o{ pre_orders : places
    customers |o--o{ sales : "buys (optional)"
    pre_orders ||--|{ pre_order_items : contains
    products |o--o{ pre_order_items : "ordered as"
    pre_orders |o--o| sales : "becomes (pickup or kept deposit)"
    sales ||--|{ sale_items : contains

    customers {
        bigint id PK
        string name
        string phone "nullable, index"
        timestamps _
    }
    pre_orders {
        bigint id PK
        bigint customer_id FK "restrict on delete"
        date pickup_date
        time pickup_time "nullable"
        string note "nullable"
        bigint_unsigned total "sum of items, kept on save"
        bigint_unsigned deposit "default 0, <= total"
        string deposit_method "nullable: cash|transfer|qris"
        datetime deposit_paid_at "nullable"
        string status "open|picked_up|cancelled"
        datetime cancelled_at "nullable"
        bigint sale_id FK "nullable, unique, null on delete"
        timestamps _
    }
    pre_order_items {
        bigint id PK
        bigint pre_order_id FK "cascade on delete"
        bigint product_id FK "nullable, null on delete"
        string product_name "snapshot"
        int_unsigned price "locked selling price"
        int_unsigned qty
        bigint_unsigned subtotal
    }
    sales {
        bigint customer_id FK "NEW nullable, restrict on delete"
        bigint_unsigned deposit "NEW default 0, carried from pre-order"
        string deposit_method "NEW nullable"
        string payment_method "CHANGED: settlement method, nullable"
        datetime settled_at "NEW nullable, index; null = unpaid"
    }
```

Rules (enforced in app code inside DB transactions):

| Case | `sales` row |
|------|-------------|
| Normal cashier sale, paid now | `deposit` 0, `payment_method` set, `settled_at` = `sold_at` |
| Cashier sale, pay later | `customer_id` required, `payment_method` null, `settled_at` null |
| Pre-order pickup | items at locked `price`, `cost_price` from product at pickup; `deposit`/`deposit_method` copied; settled now (`payment_method` set, or null if deposit = total) or left unpaid |
| Cancel, keep deposit | one sale item "Forfeited deposit" (no product, price = deposit, cost 0, qty 1, profit = deposit); `deposit` = total; `settled_at` = cancel time |
| Settle an unpaid sale | set `payment_method` and `settled_at` once (whole balance) |

Pre-order state is read from one row: `open`; `picked_up` (has `sale_id`); `cancelled` with `sale_id` = deposit kept, without `sale_id` = deposit refunded (or none). Deleting a sale that a pre-order points to sets that pre-order back to `open` (same transaction as the stock restore).

Derived values and dashboard queries (no subqueries):

```sql
-- balance due of one sale
CASE WHEN settled_at IS NULL THEN total - deposit ELSE 0 END
-- Unpaid card (all time) and per customer
SELECT SUM(total - deposit) FROM sales WHERE settled_at IS NULL;
SELECT customer_id, SUM(total - deposit) FROM sales WHERE settled_at IS NULL GROUP BY customer_id;
-- Deposits held
SELECT SUM(deposit) FROM pre_orders WHERE status = 'open';
-- Pickups today / pre-order list
SELECT ... FROM pre_orders JOIN customers ON customers.id = pre_orders.customer_id
 WHERE status = 'open' ORDER BY pickup_date, pickup_time IS NULL, pickup_time;
```

Indexes: `pre_orders (status, pickup_date)`, `sales.settled_at`, `customers.phone`, `customers.name`.

## Pages

The desktop sidebar and mobile bottom navigation show Dashboard, Cashier, History, and Products. Emerald marks primary actions, slate is neutral, amber flags low stock, and rose marks destructive actions. The UI uses a system font and tabular numerals for amounts.

| Page | URI | Livewire view | Layout and behavior |
|------|-----|---------------|---------------------|
| Dashboard | `/` | `dashboard.blade.php` | Period filters, summary cards, daily revenue bars and profit line, top products, and low stock. Clicking a bar opens History with that date. |
| Cashier | `/cashier` | `cashier.blade.php` | Product search and category filters. Product cards add to the cart and disable at the stock limit. The cart sits beside the picker on desktop and below it on mobile. Saving opens the receipt. |
| History | `/sales` | `sales.blade.php` | Date picker and previous/next day buttons, daily total and sale count, receipt links, and delete confirmations. |
| Receipt | `/sales/{sale}` | `receipt.blade.php` | Sale date, note, sale items, total, payment method, and Print, Share, and New sale actions. Print hides navigation and actions. |
| Products | `/products` | `products.blade.php` | Search, category filter, selling and cost prices, stock, and create/edit/delete controls. Add and edit forms appear as bottom sheets on mobile. A dashboard stock link opens `/products?stock={id}`. |
| Sign-in | `/login` | `login.blade.php` | Centered form with email, password, and Remember me. |

All page views are in `resources/views/pages/`.

### v2 pages: pre-orders, customers, deposits and settlement

Brief (impeccable `shape`, Operate mode). Extends the incumbent visual system; no new colors, fonts or component styles. Product context: `PRODUCT.md`.

- **Job and audience:** the owner at a laptop at the counter (phone secondary). Tasks: take a pre-order while the customer waits or chats on WhatsApp, hand it over at pickup, record pay-later sales, settle them, and see money held and owed.
- **Success:** a pickup takes two clicks from the pre-order list; every rupiah on the dashboard is explainable (revenue, deposit held, balance due).
- **Scale:** fewer than 10 open pre-orders, so plain lists with day headers; no calendar, no baking summary.
- **Anti-goals:** no new visual style, no modal-heavy flows beyond the three confirmations (Pick up, Cancel, Settle), no installments.

Navigation: sidebar gets **Dashboard, Cashier, Pre-orders, History, Customers, Products**. Mobile bottom nav keeps 5 slots: Dashboard, Cashier, Pre-orders, History, **More** (sheet with Customers, Products, Sign out).

| Page | URI | View | Layout and behavior |
|------|-----|------|---------------------|
| Cashier (changed) | `/cashier`, `/cashier?pre_order={id}` | `cashier.blade.php` | Segmented switch at the top: **Sale / Pre-order**. Same product picker and cart in both modes. Sale mode adds **Paid now / Pay later**; Pay later hides the method chips and requires a customer. Pre-order mode: product cards are not limited by stock; shows Customer (required), Pickup date (required, today or later) + time (optional), Deposit amount (0 to total) + method (shown only when deposit > 0), note; Save opens the order slip. `?pre_order={id}` loads an open pre-order for editing (locked prices shown as-is; new products at current price; error if total < deposit). |
| Pre-orders | `/pre-orders` | `pre-orders.blade.php` | Tabs **Open** (default) / Picked up / Cancelled. Open list sorted by pickup date then time, under day headers (**Overdue** in amber, Today, Tomorrow, then dates). Row: pickup date/time, customer + phone, items summary, total, deposit, **balance**; actions **Pick up**, Edit, Slip, Cancel. Empty state: "No open pre-orders" + button "New pre-order" (opens Cashier in Pre-order mode). |
| Pick up (dialog) | on Pre-orders | | Items with locked prices, total, deposit, balance due. Balance > 0: method chips (Cash / Transfer / QRIS) or **Pay later**. Confirm creates the sale and opens its receipt. Short stock: inline error per product with a "+ Stock" link to `/products?stock={id}`; deleted product: "Product was deleted, edit the pre-order". |
| Cancel (dialog) | on Pre-orders | | With deposit: two radio options **Refund deposit** / **Keep deposit (counts as revenue today)**, then Confirm. Without deposit: plain confirm. |
| Order slip | `/pre-orders/{preOrder}` | `pre-order-slip.blade.php` | Same card style as the receipt: "Pre-order #id", customer, pickup date/time, items with locked prices, total, deposit (method), balance due, status. Actions: Print, **Share** (WhatsApp text), Edit (open only). |
| History (changed) | `/sales` | `sales.blade.php` | Row shows customer name when set and an amber **Unpaid · Rp X due** badge with a **Settle** button. Toggle **Unpaid only** lists all unpaid sales of any date, oldest first, with the total due. |
| Settle (dialog) | on History, Customer detail | | Balance due (whole amount), method chips, Confirm. Sets settled now. |
| Receipt (changed) | `/sales/{sale}` | `receipt.blade.php` | Adds customer, a "Deposit (method)" line when deposit > 0, and either "Paid (method)" or an amber "Balance due Rp X" line. |
| Customers | `/customers` | `customers.blade.php` | Search by name or phone; rows: name, phone, open pre-orders count, **unpaid balance**; "+ Customer" and Edit open the existing bottom-sheet form (name required, phone optional). Delete only when the customer has no pre-orders or sales; otherwise the button is disabled with the reason. |
| Customer detail | `/customers/{customer}` | `customer.blade.php` | Header with name, phone (tap to WhatsApp), total unpaid. Sections: Open pre-orders, Unpaid sales (Settle), Recent sales (last 10). |
| Dashboard (changed) | `/` | `dashboard.blade.php` | New row **Right now** above the period filters (not period-filtered): Deposits held, Unpaid (links to History › Unpaid only), Pickups today (links to Pre-orders). Existing period cards unchanged. |

Shared component: **customer search-or-add field** (`resources/views/components/customer-picker.blade.php` or a small Livewire component). Typing filters customers by name or phone (max 5 matches, "name · phone"); the last option is **+ Add "typed name"**, which reveals an optional phone input and creates the customer on save. Keyboard: arrows + Enter.

States the builder must cover: empty lists (pre-orders, customers, unpaid), overdue pre-orders, short stock at pickup, deleted product in a pre-order, edit total below deposit, customer delete blocked, pay-later without customer (validation), deposit greater than total (validation).


### v3: Telegram admin bot

Decision record: [ADR-0007](adr/0007-telegram-admin-bot.md). No new tables (drafts in cache, 15 minutes per chat).

| Piece | Behavior |
|-------|----------|
| `POST /telegram/webhook` | CSRF-exempt. Reject unless `X-Telegram-Bot-Api-Secret-Token` matches `TELEGRAM_WEBHOOK_SECRET` and `message.from.id` is in `TELEGRAM_ADMIN_IDS`. Always answer Telegram with HTTP 200 quickly. |
| `OrderParser` | One class, no AI. `menu()` numbers every variant (product id, then variant id) for `/menu`. `parse()` reads a fixed template: first line `PO` or `SALE`, then `Name:`, `Pickup:` (`DD-MM` or `DD-MM-YYYY`, optional `HH:MM`), `<qty>x <menu number> [option names]`, `Deposit:` (PO), `Pay:` (`cash`/`transfer`/`qris`/`later`, SALE), `Note:`. Output: `type`, `customer_name`, `items[{variant_id, option_ids, qty}]`, `pickup_date`, `pickup_time`, `deposit`, `deposit_method`, `payment`, `note`. A template error replies with the line and the problem; a message that is not a template gets the template back. Spec: [telegram template orders](superpowers/specs/2026-12-04-telegram-template-orders-design.md). |
| Telegram client | Laravel HTTP client to `api.telegram.org/bot{token}/sendMessage`. No extra package. |
| `php artisan telegram:set-webhook` | Registers `APP_URL/telegram/webhook` with the secret. |
| Config (`.env`) | `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET`, `TELEGRAM_ADMIN_IDS` (comma-separated). |

Bot messages (English):

```
Pre-order draft
Customer: Bu Sari (new customer)
Pickup: Sat 6 Dec 2026, 15:00
- 2 × Pandan Sponge Cake  Rp 240,000
Total Rp 240,000 · Deposit Rp 50,000 (Transfer) · Balance Rp 190,000
Reply OK to save or CANCEL to discard.
```
```
Several customers match "Sari":
1. Sari · 0812…   2. Sari W. · 0857…
Reply with a number, or NEW to add a new customer.
```
```
Saved: Pre-order #12 (link to the order slip)
```
Sale drafts show the sale date and "Paid (Cash)" or "Pay later". Validation errors from the existing rules (short stock, deposit above total, past pickup date, pay later without customer) are sent back as the reply and the draft stays open for a corrected message or CANCEL.

### v4: product variants and options — database

Decision record: [ADR-0008](adr/0008-product-variants-and-options.md). The create migration is edited in place and rebuilt with `migrate:fresh --seed` (not deployed).

```mermaid
erDiagram
    products ||--|{ product_variants : "has (at least one)"
    products }o--o{ option_groups : "option_group_product"
    option_groups ||--|{ options : contains
    product_variants |o--o{ sale_items : "sold as"
    product_variants |o--o{ pre_order_items : "ordered as"

    products {
        bigint id PK
        string name
        string category "nullable, index"
        timestamps _
    }
    product_variants {
        bigint id PK
        bigint product_id FK "cascade on delete"
        string name "nullable: null = the hidden single variant"
        int_unsigned price
        int_unsigned cost_price
        int_unsigned stock
        timestamps _
    }
    option_groups {
        bigint id PK
        string name "e.g. Sugar level"
        timestamps _
    }
    options {
        bigint id PK
        bigint option_group_id FK "cascade on delete"
        string name "e.g. Low"
        int_unsigned extra_price "default 0"
        boolean is_default "exactly one per group (app rule)"
    }
    option_group_product {
        bigint product_id FK "cascade"
        bigint option_group_id FK "cascade; PK (product_id, option_group_id)"
    }
    sale_items {
        bigint product_variant_id FK "REPLACES product_id; nullable, null on delete"
        string product_name "snapshot label incl. variant, e.g. Milk Coffee 1 L"
        string options "NEW nullable snapshot label, e.g. Sugar level: Low"
        bigint_unsigned price "unit price = variant price + option extras"
        int_unsigned cost_price "variant cost at handover"
    }
    pre_order_items {
        bigint product_variant_id FK "REPLACES product_id; nullable, null on delete"
        string product_name "snapshot label incl. variant"
        json option_ids "NEW: chosen option ids, for editing and line identity"
        string options "NEW nullable snapshot label"
        int_unsigned price "locked unit price incl. option extras"
    }
```

Changes from v3: `products.price`, `products.cost_price`, `products.stock` move to `product_variants`; the unique index `pre_order_items (pre_order_id, product_id)` is dropped because one variant may appear on several lines with different options.

Rules for the implementation:

| Topic | Rule |
|-------|------|
| Line identity | A cart line key is `variantId` + the sorted chosen option ids. Same key adds quantity; a different key is a new line. Lines without option groups have an empty option list. |
| Defaults | Every attached group must resolve to exactly one option; a missing choice takes the group's default. Saving a group requires exactly one default. |
| Unit price | `variant.price + sum(option.extra_price)`; profit = `(unit price − variant.cost_price) × qty`. Pre-orders keep their locked unit price; at pickup only `cost_price` is read fresh. |
| Stock | Checked and decremented **per variant after summing all lines of that variant** (two lines of the same variant with different options draw from one stock). Restored per line on delete. |
| Labels | `product_name` = product name, plus " " + variant name when the variant has a name. `options` = every chosen option as "Group: Option", joined by ", ", so receipts are unambiguous. |
| Deleted variant/option | Pre-order items keep their snapshot; pickup fails with "Product was deleted, edit the pre-order." when the variant is gone or an `option_ids` entry no longer exists. |
| Queries (no subqueries) | Low stock: `product_variants JOIN products ... WHERE stock <= ?`. Top products: `GROUP BY sale_items.product_name` (label already includes the variant). Catalog for cashier/bot: products with variants and option groups eager-loaded. |
| Seed | Demo data uses a few multi-variant products (e.g. Milk Coffee 250 ml / 1 L) and one option group "Sugar level" (No, Low, Normal default) attached to drinks. |

### v4 pages: variants and options

Brief (impeccable `shape`, Operate mode). Extends the incumbent visual system (emerald accent, slate neutrals, system font, `chip`/`btn`/`field`/`card` utilities, bottom sheet on mobile and centered dialog on desktop). No new colors or component styles. Product context: `PRODUCT.md`.

- **Job:** at the counter the owner adds "2 × Milk Coffee 1 L, low sugar" in as few clicks as before; in the back office they set up sizes, prices, stock and option groups once.
- **Success:** a product without variants and option groups is still **one click** to add; any other product is at most **card → choice → Add**.
- **Anti-goals:** no product detail pages, no nested modals, no per-line option editing in the cart (remove and add again).

| Page / part | Behavior |
|-------------|----------|
| Cashier product card | Shows product name, price ("from Rp 12,000" when variants differ) and stock (sum of variants, or "2 sizes"). One variant and no option groups: click adds to the cart as today. Otherwise click opens the **item picker**. In Sale mode a card is disabled only when every variant is out of stock. |
| Item picker (dialog / bottom sheet) | Title = product name. **Size** chips (only when more than one variant): "250 ml · Rp 12,000 · Stock 8"; out-of-stock variants disabled in Sale mode, allowed in Pre-order mode. One chip row per attached option group, default preselected, extra price shown on the chip ("Extra shot +Rp 5,000"). Quantity stepper. Primary button "Add · Rp 30,000" (live unit price × qty). Esc / backdrop closes. Keyboard: chips are radio groups (arrow keys), Enter adds. |
| Cart line | First line "Milk Coffee 1 L"; second line, small and muted: "Sugar level: Low". Qty stepper and remove as today. Same variant + same options merges. |
| Products page | Each product row shows its category and option groups as small chips; below it one compact sub-row per named variant: name, price, cost, stock badge, **+ Stock**. A product with one hidden variant keeps today's single-row look. |
| Product form (existing bottom sheet) | Name, category, then **Variants**: rows of Name (optional when only one row) · Price · Cost · Stock, "+ Add size", remove row (not the last one). Then **Option groups**: checkboxes of all groups. Validation: at least one variant; names required and unique when there are two or more rows. |
| Option groups | Second tab on the Products page: **Products / Option groups** (route `/options`; no new nav item). Group card: name, options with extra price, default marked, "Used by N products". Form: group name, rows of Option name · Extra price (Rp) · Default (radio), "+ Add option". Delete a group only when no product uses it (button disabled with reason). |
| + Stock | Per variant. The dashboard "Low stock" link opens `/products?stock={variantId}`. |
| Dashboard | Low stock and Top products show the variant label ("Milk Coffee 1 L"). Nothing else changes. |
| Receipt, order slip, History, Pick up dialog | Item label plus the muted options line, same as the cart. |
| Telegram bot | Draft lines "2 × Milk Coffee 1 L (Sugar level: Low)  Rp 24,000". |

Item picker wireframe (desktop dialog, mobile bottom sheet):

```
Milk Coffee                                   ✕
Size     [250 ml · Rp 12,000 · 8] [1 L · Rp 40,000 · 0]
Sugar    [No] [Low] [Normal ✓]
Shot     [Single ✓] [Extra shot +Rp 5,000]
Qty      [ − ] 2 [ + ]
                          [ Add · Rp 24,000 ]
```

States the builder must cover: all variants out of stock (Sale mode), product with option groups but one variant (picker without the Size row), group with no default (cannot be saved), deleting the last variant (blocked), deleted variant/option in an open pre-order (pickup error), long variant and option names (wrap, never overflow at 390 px).
