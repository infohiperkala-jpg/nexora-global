# Bank accounts and statement matching

## Delivered foundation

- A bank account is linked to exactly one active posting asset account in the native chart of accounts.
- A reconciliation draft records the bank statement date, currency and reported ending balance.
- Statement rows can be entered manually with date, bank reference, description and signed amount (deposit positive, withdrawal negative).
- Each imported row can be matched once to a posted journal line on the linked ledger account.
- Matching requires exact transaction date, currency and signed transaction-currency amount. Base-currency snapshots remain unchanged and are not used to compare foreign-currency bank statements.
- A reconciliation can be completed only when it has at least one statement row and every entered row is matched. Completion records actor and timestamp; completed records are locked against further line entry or matching.
- Matching does not create, edit, post or reverse accounting journals. Unmatched items remain visible for investigation.

## Important scope limits

This is a controlled statement-line matching foundation, not yet a full bank reconciliation certification workflow. Statement rows are entered manually; CSV/OFX/MT940 import, duplicate-file detection, statement hash/signature, automatic candidate suggestions, tolerance rules, bank fees/interest posting, outstanding cheque/deposit roll-forward, book-vs-bank closing-balance proof, approval workflow, reversal/reopen procedure and bank API feeds are not implemented. The entered statement ending balance is retained as evidence but is not yet mathematically reconciled to a computed book balance. No bank provider is marked connected.

## Installation

The Laravel migration is `2026_12_01_000028_create_bank_reconciliation_tables`. The same tables and migration registry entry are included in `database/sql/INSTALL_ALL.sql` for import into a new empty MySQL 8 database through phpMyAdmin.
