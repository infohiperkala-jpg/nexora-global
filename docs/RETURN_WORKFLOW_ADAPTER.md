# Return-request workflow adapter

The optional workflow definition uses:

- Workflow code: `order_return_lifecycle`
- Entity type: `order_return_request`
- Required initial status: `requested`

## Mirrored domain states

The adapter mirrors the authoritative return-request status only when the matching workflow status is active and an explicit active transition exists:

- `requested` — buyer submitted the request
- `approved` / `rejected` — administrator reviewed it
- `item_received` — administrator recorded receipt of the returned item
- `refund_pending` — administrator queued the case for external refund review

The service schedules synchronization after the surrounding database transaction commits. A missing workflow, status or transition is a safe no-op and cannot block the return operation. Adapter failures are logged with the request ID and exception class, without logging buyer notes or other request content.

## Financial boundary

This adapter is a status mirror only. It cannot approve a return, change the return request, issue a provider refund, mark a request as refunded, or create/reverse ledger entries. In particular, `refund_pending` is not proof of a refund.

There is intentionally no `refunded` workflow state wired by this phase. A future refund implementation must first verify a provider-signed event, match the payment reference, amount and currency, enforce idempotency, and post balanced reversal journals. Only then may a separate domain event mirror a completed refund.

## Configuration

Create an active workflow in the administrator workflow designer with entity type `order_return_request`, an active initial status `requested`, and the transitions required by the statuses above. The domain service remains authoritative if the workflow is absent or incompletely configured.

Tests cover the configured requested → approved → item_received → refund_pending path and safe behavior when a transition is missing.
