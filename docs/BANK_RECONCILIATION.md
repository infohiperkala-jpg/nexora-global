# Bank accounts and statement matching

## Delivered foundation

- A bank account is linked to exactly one active posting asset account in the native chart of accounts.
- A reconciliation draft records the bank statement date, currency and reported ending balance.
- Statement rows can be entered manually with date, bank reference, description and signed amount (deposit positive, withdrawal negative).
- Each imported row can be matched once to a posted journal line on the linked ledger account.
- Matching requires exact transaction date, currency and signed transaction-currency amount. Base-currency snapshots remain unchanged and are not used to compare foreign-currency bank statements.
- A reconciliation can be completed only when it has at least one statement row and every entered row is matched. Completion records actor and timestamp; completed records are locked against further line entry or matching.
- Matching does not create, edit, post or reverse accounting journals. Unmatched items remain visible for investigation.

## Exact match suggestions and balance proof

The admin screen now analyzes unmatched statement rows against posted journal lines for the linked bank ledger account. A suggestion is shown only when exactly one unassigned posted line has the same accounting date, currency and signed transaction amount. Multiple candidates are marked ambiguous; no candidate is auto-matched. Suggestions do not mutate accounting records: an administrator must explicitly confirm each match.

For the statement date, the analysis totals posted journal debits and credits on the linked bank ledger account in the statement currency through that date. It compares the signed net ledger balance with the statement ending balance using decimal-string arithmetic. The difference is displayed on screen.

Completion is blocked unless every statement row is matched and the statement ending balance equals the posted ledger balance exactly. Missing bank fees, unposted deposits, incorrect opening balances or other differences must be investigated and recorded through the normal journal workflow before completion. The check assumes the bank ledger account has been maintained from its opening balance and that the statement currency corresponds to the journal-line currency.

## Remaining scope limits

Approval workflow, reversal/reopen procedure, tolerance rules, automated bank-fee/interest posting, outstanding cheque/deposit roll-forward, multi-currency translation and live bank API feeds remain outstanding. No bank provider is marked connected.

## Installation

The Laravel migration is `2026_12_01_000028_create_bank_reconciliation_tables`. The same tables and migration registry entry are included in `database/sql/INSTALL_ALL.sql` for import into a new empty MySQL 8 database through phpMyAdmin.
