# ADR-0001 — Store profit at sale time

Accepted on 2026-12-01.

## Context

The dashboard reports profit. Product cost prices and selling prices can change. The previous SQL calculation subtracted the recorded `cost_price` from `price` in `sale_items`. MySQL requires signed operands when that subtraction produces a negative result.

## Decision

Calculate each sale item's profit once during checkout using the prices at the time of sale. Multiply the difference between selling price and cost price by quantity. Store the result in the signed `sale_items.profit` column so it can represent a loss.

## Consequences

- Editing a product's prices leaves historical reports unchanged.
- Dashboard queries can use `SUM(profit)`. The price columns in `sale_items` can be unsigned.
- To correct a historical sale with an incorrect cost price, delete the sale and record it again with the correct cost price.

## Rejected alternative

Recalculating profit from current cost prices would let later price changes alter historical reports.
