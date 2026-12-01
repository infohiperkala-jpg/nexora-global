# Verified refund processing foundation

## Current flow

1. An administrator moves an inspected return request to `refund_pending`.
2. The administrator submits an amount and idempotency key from the return review screen.
3. The application locks the return request, selects its verified successful payment, and checks that the amount is positive and no greater than the returned quantity's unit-price value or the captured payment amount.
4. Pending, uncertain, verified-but-not-accounted and accounted refund attempts reserve their amount. Decimal calculations use string arithmetic at nine fractional digits; PHP floating-point arithmetic is not used.
5. The configured driver must implement both `PaymentGateway` and `RefundGateway`. The registry rejects unconnected methods and unregistered drivers.
6. The driver creates a provider refund using the stable refund attempt number as its provider-side idempotency key and verifies refund webhooks using the provider's signature and replay protections.
7. A webhook is accepted only when the refund reference, original payment reference, amount and currency match the stored attempt. Provider event IDs are unique per payment method.
8. A verified success is stored as `verified_pending_accounting`. Failed and cancelled events are stored distinctly.

## Deliberate accounting hold

This phase does **not** mark a return request as refunded and does **not** post a reversal journal. Return requests are for delivered items, and delivery settlement may already have moved the original customer liability into vendor payable and platform commission. A generic debit to customer liability / credit to payment clearing would therefore be incorrect in many real cases.

Before a refund can be marked accounted, a subsequent accounting phase must calculate and validate the original settlement allocation for the affected order line, recover the vendor net amount under an explicit vendor recovery/negative-balance policy, reverse the platform commission proportionally, handle any already-paid vendor balance, and post balanced currency-specific entries exactly once. Until that is implemented, verified refunds remain held for accounting review.

## Provider integration status

- No payment or refund provider driver is registered by default.
- No credentials are included; methods remain disabled unless explicitly connected.
- A driver must implement the payment and refund contracts, provider-side idempotency, signature verification, replay-window validation, event ownership checks and official sandbox tests.
- A driver that only supports checkout/webhooks but not refunds is rejected by the refund registry.
- Provider initiation errors are treated as uncertain and held in `requires_review`; do not retry with a new idempotency key until reconciled.

## Database

Migration: `2026_11_30_000021_create_refund_processing_tables`.

The migration creates `refund_attempts` and `refund_webhook_events`. Both are included in `database/sql/INSTALL_ALL.sql` for fresh phpMyAdmin installations.

## Remaining work

- Vendor recovery receivable and settlement-aware reversal journals are implemented; automated recovery/offset and dispute/write-off policy remain outstanding.
- Refund reconciliation UI and safe retry/recovery tooling for uncertain provider outcomes.
- Provider adapters and sandbox certification.
- Disputes, chargebacks, fees, tax adjustments and regulatory review.
