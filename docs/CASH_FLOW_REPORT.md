# Cash-flow report

The native cash-flow report uses posted journal lines and the accounting base-currency snapshots. It does not import bank feeds or infer account classifications from account names.

## Account mapping

Each posting account may have one mapping: `cash`, `operating`, `investing`, `financing`, or `excluded`. Cash/bank ledger accounts must be asset accounts. For a journal with a cash movement, the counterpart accounts must all share one explicit category for the movement to be classified as operating, investing, or financing. Mixed categories and unmapped counterpart accounts are reported as unclassified. Journals that only move between mapped cash accounts, or whose counterparts are explicitly excluded, are shown separately as excluded.

## Calculation and controls

Opening and closing cash are cumulative posted base-currency debit less credit balances for mapped cash accounts immediately before the start date and through the end date. Each journal's net movement across all mapped cash accounts is counted once, preventing internal transfers from being double-counted. The five movement buckets reconcile arithmetically to the change in mapped cash.

A zero reconciliation difference is an internal ledger arithmetic check only. It is not proof of bank-statement completeness, IAS 7 compliance, external cash existence, or audit certification. Statement imports, bank feeds, formal cash-equivalent policy approval, and indirect-method reporting remain future work.
