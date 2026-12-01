# Supplier invoice payments and AP aging

Phase 042 adds a controlled, administrator-recorded supplier payment workflow.

## Workflow

1. A supplier invoice must already be matched to posted goods receipts and posted to accounts payable.
2. An administrator records the payment date, payment reference, method, amount, invoice currency, invoice FX snapshot and a linked active bank/cash ledger account.
3. The service locks the invoice and its posted payments, computes the remaining invoice amount, and rejects zero/negative or overpayment amounts.
4. A payment reference is unique per invoice. Repeating an identical posted request returns the existing payment; reusing the reference with different payment details is rejected.
5. The service posts a balanced native journal: debit accounts payable and credit the linked bank/cash asset account. Posted payment rows and journals are immutable.

## Currency controls

The payment currency and exchange-rate snapshot must exactly match the supplier invoice. The bank/cash ledger account and open accounting period must use the purchase order's base currency. The final payment consumes the exact remaining base-currency amount so prior decimal rounding does not leave a residual balance.

This intentionally blocks payment-time FX remeasurement and realized FX gain/loss until separate configured accounts and a reviewed revaluation policy are implemented. Supplier invoice tax remains blocked when non-zero.

## Administrator page

- GET `/admin/supplier-payments`
- POST `/admin/supplier-payments`

The page lists posted supplier invoices, payment history, due dates, paid totals and remaining balances. It shows basic open / overdue / settled status. Formal 0–30 / 31–60 / 61–90 / 90+ aging buckets are not yet implemented.

## Important boundaries

- This module records a payment that has already occurred externally. It does not initiate a bank transfer, send a cheque, or call a bank API.
- Payment reference and administrator identity provide an audit anchor, but uploading remittance evidence is a follow-up phase.
- Supplier statement import/reconciliation, credit/debit notes, multi-invoice payment allocation, scheduled payment runs and automated reminders are not implemented.
- Before using this module operationally, configure a valid per-store accounts-payable mapping, a linked bank/cash ledger account, and an open fiscal period in the correct base currency.
