# Returns and refund workflow foundation

## Buyer eligibility

- A buyer may request a return only for an item in their own order.
- The order must have a successful payment attempt whose amount and currency exactly match the order total.
- The specific seller fulfillment for the item must be confirmed delivered.
- The return window is read from the database-backed platform setting `returns.window_days` (default: 30 days; bounded to 0–365).
- Multiple requests for one order line cannot exceed the purchased quantity. Quantities use three-decimal integer arithmetic, not floating-point comparisons.

## Review lifecycle

1. Buyer submits a reason and optional note.
2. An administrator approves or rejects the request.
3. For an approved request, an administrator records receipt/inspection of the returned item.
4. The request can then move to `refund_pending` for external payment reconciliation.

## Financial safety boundary

- Approval is not a refund.
- Item receipt is not a refund.
- `refund_pending` is not a completed refund.
- This phase does not mark a request refunded and does not create reversal ledger entries.
- No payment provider refund adapter is connected. A later refund integration must verify the provider's signed refund event, exact amount/currency, payment reference, idempotency and refund state before recording a completed refund and its balanced accounting journals.
- Do not use an administrator note or manually typed reference as a substitute for provider verification.

## Routes

- Buyer: `POST /account/orders/{order}/returns`
- Administrator: `GET /admin/returns`
- Administrator: `POST /admin/returns/{returnRequest}/review`
- Administrator: `POST /admin/returns/{returnRequest}/received`
- Administrator: `POST /admin/returns/{returnRequest}/refund-pending`

Migration: `2026_11_30_000019_create_order_return_requests_table`; included in the phpMyAdmin installer.
