# ADR-0006: Customers are stored in their own table

- Status: Accepted
- Date: 2026-12-01

## Context

Pre-orders and unpaid sales must say who the buyer is: who picks the goods up, and who still owes money.

## Decision

- A `customers` table holds each customer once: name (required) and phone (optional).
- A pre-order requires a customer. A sale requires a customer when it is not settled at once (unpaid). A normal cashier sale settled at once may have no customer; the existing free-text note stays.
- A Customers page lists, adds and edits customers, and shows each customer's pre-orders and sales.
- Forms that need a customer (pre-order, unpaid sale at the cashier) use one search-or-add field: type a name or phone, pick a match, or choose "+ Add '<name>'" to create the customer without leaving the form (user decision: seamless flow).

## Consequences

- Regular customers' history (and what they still owe) is visible in one place.
- One more page to build and maintain.

## Rejected alternative

Customer name and phone as plain text on each pre-order or sale: less code, but no customer history and duplicate spellings.
