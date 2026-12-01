# GraciaBakeHouse glossary

| Term | Code or route | Meaning | Avoid |
|------|---------------|---------|-------|
| Product | `Product` | An item sold by the shop (name, category, attached option groups). Its prices and stock live on its variants. | |
| Variant | `ProductVariant` | A sellable version of a product with its own selling price, cost price and stock (e.g. 250 ml, 1 L). Every product has at least one; a product without variations has one hidden variant. [ADR-0008](adr/0008-product-variants-and-options.md) | Size, SKU |
| Option group | `OptionGroup` | A reusable single-choice list with a default (e.g. Sugar level: No / Low / Normal), attached to any number of products. | Modifier, add-on |
| Option | `Option` | One choice in an option group with an extra selling price (may be Rp 0) and no cost price or stock. | Topping |
| Cost price | `cost_price` | The shop's cost per unit. | |
| Selling price | `price` | The price the customer pays per unit. The UI may use “Price”. | |
| Profit | `profit` | Selling price minus cost price, multiplied by quantity. Each sale item stores its profit using prices at the time of sale. It can be negative. [ADR-0001](adr/0001-store-profit-at-sale-time.md) | Margin |
| Stock | `stock` | Units available. Checkout reduces stock. Adding stock or deleting a sale increases it. | |
| Low stock | `LOW_STOCK` | Stock at or below the configured threshold. | |
| Sale | `Sale` | One sale event with one or more sale items, one total, one payment method, and one receipt. | Transaction, order, invoice |
| Sale item | `SaleItem` | One product line in a sale, with the recorded product name, selling price, cost price, quantity, subtotal, and profit. | |
| History | `/sales` | The page that lists sales by date. | |
| Receipt | `/sales/{sale}` | The printable and shareable record of a sale. | |
| Pre-order | _not built yet_ | A customer's order to be picked up later. It is **not** a sale: it adds no revenue or profit and does not touch stock. On pickup it is converted into a normal Sale (dated at pickup) through the existing checkout, even when it was paid in full in advance. Selling prices are locked when the pre-order is placed; cost price is taken at pickup. [ADR-0002](adr/0002-pre-order-becomes-sale-on-pickup.md) | Order (alone), booking |
| Pickup date | `pickup_date`, `pickup_time` | When the customer will collect a pre-order. Date is required (today or later when placed); time is optional. Pre-orders are listed by date, then time (no time last). | Due date, delivery date |
| Customer | _not built yet_ | A buyer stored once with a name (required) and phone (optional). Required on every pre-order and on every unpaid sale; optional on a sale settled at once. [ADR-0006](adr/0006-customers-table.md) | Client, member |
| Revenue | dashboard | Total of sales **handed over** to customers in the period, paid or not. Not the money received. [ADR-0003](adr/0003-revenue-on-handover-payments-separate.md) | Income, cash in |
| Payment | _not built yet_ | Money received from a customer, recorded separately from the goods. At most **two** per order: one deposit and one settlement. [ADR-0004](adr/0004-one-deposit-one-settlement.md) | Installment |
| Deposit | _not built yet_ | The single optional payment on a pre-order before pickup, from 0 up to the full total, with its own payment method. Carried over to the sale on pickup. | DP, down payment |
| Settlement | _not built yet_ | The single payment that pays the **whole** remaining balance of a sale, at pickup or later, with its own payment method. A normal cashier sale is settled at once. | Partial payment |
| Cancelled pre-order | _not built yet_ | A pre-order that will not be picked up. Kept, never deleted. Its deposit is either **refunded** (no revenue) or **kept** (forfeited, revenue on the cancellation date). [ADR-0005](adr/0005-cancel-pre-order-refund-or-keep-deposit.md) | Deleted order |
| Deposits held | dashboard | Total deposits on pre-orders not yet picked up: money in hand for goods not yet given. | |
| Balance due | _not built yet_ | Sale total minus deposit, until the sale is settled; then 0. A sale with balance due > 0 is **unpaid** (picked up, not yet settled). | Debt, credit |
| Unpaid | dashboard | Total balance due over all unpaid sales: goods given, money not yet received. | Receivable (in UI) |

Sale date (`sold_at`): when the sale happened; defaults to now, may be changed to an earlier time to record a missed sale, never in the future.
