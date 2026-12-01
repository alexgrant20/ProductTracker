# ADR-0002: A pre-order becomes a sale on pickup

- Status: Accepted
- Date: 2026-12-01

## Context

The shop needs pre-orders (customer orders now, picks up later). The app already rules that a sale date can never be in the future, and revenue, profit and stock are all driven by sales.

## Decision

A pre-order is a separate record, not a sale. While it waits it adds no revenue or profit and does not change stock. When the customer picks it up, it is converted into a normal Sale through the existing `Sale::checkout()`, dated at the pickup time.

Selling prices are **locked when the pre-order is placed**: each pre-order item stores its selling price, and the sale on pickup uses those prices, not the product's current price. Cost price is taken at pickup (handover), as for any sale (ADR-0001), so profit reflects the latest cost. `Sale::checkout()` therefore accepts prices supplied by the pre-order.

While a pre-order is open (not picked up, not cancelled) everything may be edited: items, quantities, pickup date/time and note. Existing items keep their locked price for any new quantity (one line per product); only newly added products take the product's price at edit time and are then locked. The deposit does not change, and an edit is rejected if the new total would be lower than the deposit.

Deleting the sale created by a pickup undoes the pickup: stock is restored as for any deleted sale, and the pre-order returns to open with its deposit unchanged.

## Consequences

- Dashboard, History, profit (ADR-0001) and the no-future-date rule keep working unchanged.
- A cancelled pre-order needs no report correction.
- Stock is only reduced at pickup, like a normal sale. Nothing is reserved when the pre-order is placed, because the goods are usually baked later: the baker adds stock ("+ Stock") after baking. If stock is short at pickup, the error links to "+ Stock" for that product (user decision, 2026-12-01).
- Money taken before pickup is recorded as a deposit, from 0 up to the full total; see ADR-0003. A fully paid pre-order still becomes a sale only on pickup.

## Rejected alternative

Count a pre-order as revenue on the order date: reports would include money and stock that are not certain yet, and cancellations would need corrections.
