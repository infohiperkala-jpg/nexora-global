# Payments and ledger foundation

## Implemented

- Payment methods have explicit `not_connected` / `connected` state and are disabled by default.
- Gateway implementations must implement `App\Contracts\Payments\PaymentGateway` and be explicitly registered in `config/payments.php`.
- A payment attempt snapshots order amount and currency, has a customer/order-scoped idempotency key and stores only provider-issued references.
- Checkout redirects only to a validated HTTPS URL returned by a registered provider driver. Uncertain provider-call outcomes are held in `requires_review` and block another attempt until reconciled, avoiding accidental double charges.
- Webhooks are accepted only from a registered, active, connected driver that verifies the provider signature and normalizes the event.
- Webhook event IDs are unique per payment method. Duplicate deliveries are acknowledged without posting the ledger twice.
- Successful verified payment checks the exact amount and currency, locks the payment and order, changes order status to paid and creates a balanced two-entry ledger transaction.
- Ledger source uniqueness prevents more than one payment posting for the same payment attempt.
- Provider credentials use Laravel encrypted-array casting at the model boundary; secrets must never be logged or rendered in admin screens.

## Accounting treatment in this phase

A successful collection posts:
- Debit: `PAYMENT_CLEARING` (asset)
- Credit: `CUSTOMER_ORDER_LIABILITY` (liability)

Funds remain a liability pending fulfillment and later vendor settlement. This is not revenue recognition, vendor payout, processor-fee booking, tax accounting or a full chart of accounts. Entries are immutable by application convention; correction and reversal workflows are future work.

## Not connected / not included

- No real provider driver or credentials are included. `config/payments.php` intentionally has an empty driver registry.
- Refund attempts and refund webhook events use separate tables and a `RefundGateway` contract/registry. A driver must implement both payment and refund contracts; none is registered by default.
- Refund initiation checks the returned-quantity value, captured payment amount and cumulative reserved refund amount using exact decimal string arithmetic. Provider events must match refund reference, original payment reference, amount and currency and are deduplicated per method.
- Verified refund successes are held as `verified_pending_accounting` until an administrator posts a settlement-aware journal. The journal reverses commission, recovers unpaid vendor payable, records a vendor recovery receivable when proceeds were already paid, and credits payment clearing. It is idempotent per refund attempt. See `docs/REFUND_ACCOUNTING.md`.
- Payment methods remain unavailable until an administrator provisions a reviewed driver and completes sandbox verification.
- No fake success, manual paid toggle, credit balance, installment credit decision, refund or payout is implemented. An uncertain checkout response requires manual reconciliation before another attempt.
- Failed/cancelled provider events mark an attempt but do not change the order to paid.
- A provider-specific signature scheme, checkout API, refund API and reconciliation import must be implemented and tested against official provider documentation before enabling that provider.
- The database stores a payload hash, not the raw webhook body. Avoid logging cardholder data or sensitive provider payloads.

## Required production safeguards

- Keep TLS enabled and protect provider secrets with the application encryption key; back up the key securely.
- Configure provider webhook URLs and signature secrets only in the provider-specific driver.
- Verify provider event timestamp/replay window and event ownership in each driver. Provider API calls must use the stable payment attempt number as the provider-side idempotency key.
- Run daily reconciliation against provider settlement reports.
- Add refund/reversal journals before allowing refunds.
- Obtain market-specific tax, payment, consumer-protection and accounting review.

## Routes

- `GET /account/orders/{order}/payment` — owner-only payment page.
- `POST /account/orders/{order}/payment-attempts` — owner-only attempt creation, throttled.
- `POST /webhooks/payments/{paymentMethod:code}` — provider-verified webhook endpoint.
