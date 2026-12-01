# ADR-0004: At most one deposit and one settlement per order (for now)

- Status: Accepted
- Date: 2026-12-01

## Context

ADR-0003 separates payments from goods. Payments could be modeled as a `payments` table (any number of installments, mixed methods) or as fixed columns.

## Decision

For now an order has at most two payments:

1. **Deposit**: optional, on the pre-order before pickup, 0 up to the full total, one payment method.
2. **Settlement**: pays the whole remaining balance in one go, at pickup or later, one payment method.

They are stored as columns on the pre-order (deposit) and the sale (deposit carried over, settlement method and time). No `payments` table. Partial settlements and installments are not allowed.

## Consequences

- Fewer tables and no aggregation: balance due = total − deposit until settled, then 0.
- A normal cashier sale is a sale settled at once with no deposit, so the cashier flow does not change.
- If installments are needed later, migrate the columns into a `payments` table; this ADR is then superseded.

## Rejected alternative

A `payments` table with any number of payments: more flexible, but not needed yet (user decision, 2026-12-01).
