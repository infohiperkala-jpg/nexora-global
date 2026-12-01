# Order workflow adapter

The generic workflow engine now has an optional, explicitly scoped adapter for the order domain.

## Fixed integration contract

The adapter looks only for the active workflow with code `order_lifecycle` and entity type `order`. Its initial active status must have the code `pending_payment`. It mirrors the authoritative order status only when an active target status with the exact domain code exists and an explicit active transition connects the current mirror status to that target.

The first supported domain events are checkout creation (`pending_payment`), verified payment settlement (`paid`), buyer cancellation of an unpaid order (`cancelled`), and final administrator-confirmed delivery (`delivered`). Hooks are scheduled after the surrounding database transaction commits.

## Safety boundaries

- The order table remains authoritative for order state. Payment verification remains authoritative for `paid`; all seller fulfillments and their ledger settlement remain authoritative for `delivered`.
- The adapter never updates orders, payment attempts, inventory, fulfillment records or ledger entries.
- Workflow configuration cannot mark an order paid, delivered or cancelled. Those domain changes still require their existing business services and guards.
- If the workflow definition, matching status or transition is missing or disabled, the mirror is left unchanged. This never blocks a committed checkout, verified webhook or delivery settlement.
- Adapter failures are logged with order ID and exception class only; provider payloads and secrets are not logged.
- Existing orders are not backfilled automatically. The adapter starts a mirror when a supported event is synchronized and a correctly configured initial state exists.

## Administrator setup

At `/admin/workflows`, create one active definition with code `order_lifecycle` and entity type `order`. Add active statuses whose codes match the domain values you want to mirror, beginning with `pending_payment`. Configure explicit transitions for each permitted domain progression. Do not create a transition merely to expose a label; the corresponding domain event must still occur independently.

The initial integration intentionally does not offer a generic admin action to move an order. It also does not yet expose workflow history on the buyer or administrator order screens.

## Verification

Feature tests cover successful mirroring through a configured transition and safe no-op behavior when the transition is missing. The existing payment, fulfillment and order services continue to enforce their own financial, inventory and authorization invariants.
