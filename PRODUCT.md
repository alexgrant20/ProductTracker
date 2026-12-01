# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

The owner of GraciaBakeHouse, a small bakery, signed in as the only user. They record walk-in sales at the counter, take customer pre-orders, hand over orders at pickup, and check daily revenue and profit. The app is used mostly on a laptop/PC at the counter; it must still work on a phone (installable PWA).

## Product Purpose

Record every sale and pre-order of the bakery in one place so the owner knows daily revenue, profit, stock, money held as deposits, and money still owed by customers. Success: no sale or pre-order is lost, the dashboard numbers match the cash drawer once deposits held and unpaid sales are taken into account.

## Operating Context

- Walk-in sales are recorded at the counter through the Cashier page, usually while the customer waits.
- Pre-orders: fewer than 10 are open at a time. Customers order ahead, may pay a deposit (0 up to the full total), and pick up later on a pickup date (time optional). Goods are usually baked shortly before pickup; the owner adds stock after baking.
- After taking a pre-order the owner sends the customer a confirmation through WhatsApp (order slip with items, pickup date, deposit and balance), like the existing receipt share.
- Some customers pick up (or buy) without paying and settle later.

## Capabilities and Constraints

- Laravel 13 + Livewire 4 single-file pages, Tailwind 4, MariaDB (XAMPP). Code must stay minimal, no SQL subqueries.
- Codebase, UI and docs are English. Money is IDR shown as `Rp 15,000`.
- Domain terms and rules live in `docs/CONTEXT.md` and ADRs `docs/adr/0001`-`0006`: Sale, Pre-order, Customer, Deposit, Settlement, Balance due, Unpaid, Deposits held, Revenue on handover.
- At most one deposit and one settlement per order; prices locked when a pre-order is placed; stock reduced only at pickup.

## Brand Commitments

Name: GraciaBakeHouse. The existing UI (emerald accent, slate neutrals, system font) is the incumbent visual system.

## Evidence on Hand

Only demo seed data. No real customer data, testimonials or brand assets exist; do not fabricate them.

## Product Principles

1. Numbers must be explainable: every rupiah is either revenue, a deposit held, or a balance due.
2. Counter speed first: the common path (walk-in sale, pickup) takes the fewest steps.
3. Nothing silently changes: locked prices, kept history (cancelled pre-orders, customers with history are never deleted).
4. Small and boring code over clever features.
