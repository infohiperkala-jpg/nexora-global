# Settlement-aware refund accounting

## Administrator flow

1. A delivered order item is returned, inspected and moved to `refund_pending`.
2. The administrator initiates a full or partial provider refund using a unique idempotency key.
3. A registered provider driver must verify the signed webhook and exact refund reference, original payment reference, amount and currency.
4. The verified event changes the attempt to `verified_pending_accounting`; it does not itself post money.
5. An administrator reviews the verified attempt and uses **Post refund journal**. Only this action posts the ledger reversal and updates the return request to `partially_refunded` or `refunded`.

## Journal allocation

The service reads the original vendor fulfillment settlement journal and reconstructs its commission basis points from the stored settlement memo. It validates that the original journal's vendor net plus commission equals gross and that gross matches the store's original order lines.

For each verified refund amount:

- Debit `PLATFORM_COMMISSION_REVENUE` for the proportional commission reversal, capped by the original line commission less prior accounted reversals.
- Debit `VENDOR_PAYABLE` for the vendor portion that is still payable.
- Debit `VENDOR_RECOVERY_RECEIVABLE` for the remainder if the vendor proceeds have already been paid or withdrawn.
- Credit `PAYMENT_CLEARING` for the exact provider-verified refund amount.

The journal is balanced per currency. The refund attempt has a unique ledger transaction reference and the ledger source is unique per refund attempt, making repeated accounting requests idempotent. The vendor profile, order item and refund attempt are locked during posting.

## Limits and safety

- Cumulative refund attempts across all return requests for an order line cannot exceed that line's recorded value.
- Amounts are handled as decimal strings and integer minor units with nine fractional places, without floating-point arithmetic.
- A return is only marked `refunded` when accounted refund attempts for that return reach its refundable cap; otherwise it is `partially_refunded`.
- A vendor recovery receivable records amounts owed by a vendor after their payable has already been paid. Automated recovery, offsets against future vendor earnings, disputes and write-offs are not yet implemented.
- Shipping and tax allocation remain unsupported by the existing delivery settlement foundation; the refund service requires the original seller settlement to match its order lines.
- This is not a substitute for provider sandbox certification, legal/accounting policy review or real-world reconciliation.

## Database

Migration: `2026_11_30_000022_add_settlement_aware_refund_accounting`.

Fresh phpMyAdmin installations include the added columns and `VENDOR_RECOVERY_RECEIVABLE` account in `database/sql/INSTALL_ALL.sql`.
