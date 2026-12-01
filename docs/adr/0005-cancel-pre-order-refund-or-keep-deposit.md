# ADR-0005: Cancelling a pre-order: refund or keep the deposit

- Status: Accepted
- Date: 2026-12-01

## Context

A pre-order may hold a deposit (ADR-0004). It can be cancelled by the customer, by the shop, or because it was never picked up.

## Decision

- A cancelled pre-order is kept with status `cancelled`; it is never deleted.
- If it has a deposit, cancelling asks for exactly one of two options:
  1. **Refund**: the deposit is returned to the customer. Nothing is recorded as revenue.
  2. **Keep deposit**: the deposit is forfeited and counted as revenue **on the cancellation date**. It is recorded as a sale with one sale item "Forfeited deposit" (no product, price = deposit, cost price 0, quantity 1, profit = deposit), settled with the deposit's payment method. No stock changes.
- Without a deposit, cancelling needs no choice.
- A pre-order that is never picked up is cancelled manually the same way.
- Deleting a "Forfeited deposit" sale undoes the cancellation: the pre-order returns to open with its deposit unchanged.

## Consequences

- This is the one exception to "revenue on handover" (ADR-0003): a kept deposit is revenue without goods.
- Recording it as an ordinary sale keeps the dashboard, History and profit queries unchanged.

## Rejected alternatives

Always refund (kept deposits would be invisible) and always keep (shop-side cancellations could not be recorded correctly).
