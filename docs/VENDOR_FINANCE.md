# Vendor finance and withdrawal foundation

This phase adds administrator-controlled commission rates, seller-visible ledger balances, withdrawal requests, and a controlled manual payout workflow.

## Commission configuration

- A platform default commission rule is seeded at 10% (1,000 basis points).
- An administrator can set a platform default or a vendor-specific override, with an effective timestamp.
- Rates are stored as integer basis points (0–10,000), not floating-point percentages.
- A vendor override takes precedence over the active platform default.
- Rules are configuration only at this stage. They are not yet applied to order completion because the order lifecycle does not yet include verified fulfillment/delivery and vendor earnings posting. Existing ledger entries are never rewritten when a rate changes.

## Seller balance and withdrawal

- Seller balances are derived from posted VENDOR_PAYABLE ledger entries, grouped by vendor and currency. No editable wallet balance is stored.
- Pending withdrawal requests reserve the requested amount; approval transfers it out of vendor payable into a separate withdrawal liability, so it is not double-counted.
- The seller can request a withdrawal only against a positive ledger-backed balance.
- Administrator approval moves the amount from VENDOR_PAYABLE to VENDOR_WITHDRAWAL_PAYABLE in a balanced journal.
- Marking a request paid requires an external payout reference and moves the amount from withdrawal payable to payment clearing. This records a payout performed outside the application; it does not initiate a bank transfer or claim provider integration.
- State transitions are locked and checked transactionally. Duplicate ledger posting is blocked by unique source identifiers.

## Current limitations

- The current checkout/payment lifecycle does not yet generate vendor earnings or commission journals. Consequently, new installations normally show zero seller payable until a later fulfillment/settlement phase posts real vendor earnings.
- No bank account or payout credentials are collected or stored in this phase.
- No real payout provider, refund provider, tax withholding, processor fee allocation, or currency conversion is connected.
- A payout reference is an administrator-supplied external evidence identifier; the platform does not independently verify it.
- Finance operations should not be treated as production-ready until fulfillment, seller earnings posting, reconciliation, authorization hardening, and market-specific compliance are complete.

## Files and setup

The migration 2026_11_30_000017_create_vendor_finance_tables.php adds the vendor dimension to ledger entries, commission rules, withdrawal requests, and the required ledger accounts. The phpMyAdmin installer database/sql/INSTALL_ALL.sql includes the matching schema and seed data.

Seller Center: /vendor/finance

Administrator: /admin/finance
