# Supplier invoices, receipt matching and accounts payable

## Implemented foundation

- Vendors can submit a supplier invoice draft against an approved purchase order.
- Invoice currency is constrained to the purchase-order currency; the invoice stores its own explicit transaction-to-base exchange-rate snapshot.
- Invoice lines reference purchase-order lines and preserve invoiced quantity and unit-cost snapshots.
- Admin review matches each invoice quantity only against posted goods-receipt quantities that have not already been invoiced.
- A supplier invoice line can allocate across multiple posted receipts. The final allocation consumes the exact remaining GRNI value so partial invoice allocations do not lose rounding residue.
- Duplicate invoicing of received quantities is blocked under row locks and transaction boundaries.
- Matching snapshots the GRNI value and invoice value in the fiscal-year base currency.
- Posting debits GRNI, credits accounts payable, and posts the difference to a configured purchase price / FX variance expense account. Exact matches need no variance account.
- The journal is idempotently linked to the supplier invoice and posted through the native journal service. Posted journals and matched invoice snapshots are immutable.
- Each store can configure accounts payable and purchase price / FX variance accounts in addition to inventory and GRNI accounts.

## Controls and limitations

- Tax amounts are not guessed. Supplier invoices with a non-zero tax amount cannot be posted until the jurisdiction-specific tax treatment and tax ledger mapping are implemented.
- The invoice must use the purchase order's transaction currency. Exchange rate is an explicit invoice snapshot, not an external live quote.
- Matching is limited to posted goods receipts. Unreceived goods, service charges, freight allocations, supplier credits, debit notes and invoice-level non-stock charges are not supported yet.
- Variance currently combines purchase-price and FX differences in the configured variance account; separate realized/unrealized FX accounting is not implemented.
- Vendor submission is a draft only. An administrator performs matching and accounting posting.
- This is not a full accounts-payable payment/aging/settlement module; payment scheduling, remittance, bank payment matching and supplier statements remain outstanding.

## Accounting entries

Goods receipt:
- Debit inventory asset
- Credit GRNI liability

Supplier invoice:
- Debit GRNI for the matched receipt valuation
- Credit accounts payable for the invoice value in base currency
- Debit or credit the configured purchase price / FX variance account for the difference

All entries use the fiscal-year base currency for journal lines, while the supplier invoice retains its original currency and exchange-rate snapshots.
