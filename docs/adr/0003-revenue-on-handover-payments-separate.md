# ADR-0003: Revenue is counted on handover; payments are recorded separately

- Status: Accepted
- Date: 2026-12-01

## Context

Two new needs pull in opposite directions:

- A pre-order may be paid partly (deposit) or fully before pickup.
- An order may be picked up before it is paid.

The dashboard's "Revenue" has to mean one thing for both to stay consistent.

## Decision

- Revenue (and profit, ADR-0001) is counted when goods are **handed over**, i.e. when a Sale exists. A sale counts in full on its sale date whether it is paid or not.
- Money is recorded separately as **payments** belonging to a pre-order (deposit) or a sale.
- A pre-order paid in full stays a pre-order until pickup (ADR-0002); it is not turned into a sale at payment time.
- A sale picked up without full payment is **unpaid** with a **balance due**; later payments settle it.
- The dashboard adds two figures: **Deposits held** (money received, goods not handed over) and **Unpaid** (goods handed over, money not received), which explain the gap between cash in the drawer and revenue.

## Consequences

- Revenue, profit, History and the no-future-date rule stay as they are.
- Each sale's payment status (paid / unpaid) is derived from its payments versus its total.
- Pre-ordered goods that are baked later never need stock before pickup.

## Rejected alternative

Revenue = money received: one sale would be split across several dates (deposit, settlement), and profit would have no clear date.
