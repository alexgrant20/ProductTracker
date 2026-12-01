# ADR-0008: Product variants and options

- Status: Accepted
- Date: 2026-12-01

## Context

Some products come in variants with their own price and stock (e.g. 250 ml and 1 L). Some products have options such as sugar level (No / Low / Normal) that may add to the price. Not every product has variants or options.

## Decision

- Every product has **at least one variant**. A product without variations has exactly one variant that the UI hides, so all code handles products the same way (no "has variants" branching).
- Selling price, cost price and stock move from `products` to the variant. **Every variant tracks stock** (user decision): there are no untracked products.
- Options carry an extra price (may be Rp 0) and no stock.
- Options live in reusable **option groups** (e.g. "Sugar level": No +Rp 0, Low +Rp 0, Normal +Rp 0) managed on their own small page and attached to any number of products. Changing an extra price is done once, in the group.
- Each group is **single choice with a default** (e.g. Sugar level defaults to Normal); the cashier only touches it to change it. Multi-choice groups (toppings) are out of scope for now.
- Options have an **extra selling price only, no cost price**: the whole extra price counts as profit.
- Sale items and pre-order items snapshot the variant name, chosen options and their prices, like the existing price snapshot (ADR-0001), so editing a variant or option never changes recorded sales.
- Dashboard "Top products" counts **per variant** ("Milk Coffee 1 L" and "Milk Coffee 250 ml" are separate rows); options are not split out.

Defaults applied without a separate question (consistent with earlier ADRs):

- A cart line is one variant plus one choice per attached option group. The same variant with the same choices adds to the quantity; different choices make a separate line.
- Unit price of a line = variant price + extra prices of the chosen options. Pre-orders lock this whole unit price when placed (ADR-0002); cost price is the variant's cost at handover.
- Stock and "Low stock" are per variant.
- A deleted variant or option inside an open pre-order behaves like a deleted product: pickup asks to edit the pre-order first.
- The Telegram bot's product list includes variants and option groups; draft lines read like "2 × Milk Coffee 1 L (Sugar level: Low)".
- The app is not deployed, so the create migration is edited in place and rebuilt with `migrate:fresh --seed`.

## Consequences

- Price, cost and stock code moves from products to variants across cashier, pre-orders, pickup, receipts, dashboard, products page and the bot.
- One new page (Options) and a product form that manages variants and attached option groups.
- Multi-choice groups (toppings) and option cost prices need a new decision later.
