# NEXORA GLOBAL — Native accounting core

This module is an in-product accounting engine. It does not install, call, synchronize with, or require Sepidar, Rahkaran, or another external accounting product.

## Foundation delivered

- Hierarchical chart of accounts with parent-child relationships, account class, normal balance, level, posting-control flag, system protection and active state.
- Fiscal years and independently closable accounting periods.
- Journal headers with document/accounting dates, unique numbering, optional source identity and draft/posted status.
- Journal lines retain transaction currency, base-currency debit/credit and an explicit exchange-rate snapshot.
- Referential restrictions prevent deleting accounts, periods, or journals already used by accounting records.

## Accounting invariants

- `JournalPostingService` creates draft journals and posts them only after locking the journal, period and fiscal year; it checks open dates, active posting accounts, positive one-sided amounts and balanced base-currency totals.
- Posted journals and their lines are protected from model-level update/delete operations. Corrections must be represented by a separate reversal journal; never edit a posted document in place.
- A source identity is unique to prevent an operational event from creating duplicate accounting journals.
- Exchange rates and base-currency amounts are stored as historical snapshots; reports must not recalculate old journals using today's rates.

## Not yet included

The administrator screen at `/admin/accounting` creates hierarchical accounts and fiscal years with monthly periods, accepts manual multi-line journal drafts (currently two entry rows in the UI; the service supports up to 50), and lists recent journals for posting. Each line stores transaction currency, debit/credit, base debit/credit and an exchange-rate snapshot. The user must provide the base-currency amounts; automatic rate sourcing and conversion controls are a later step. A posted-only trial balance is now displayed on the accounting dashboard, using the base-currency snapshots stored on posted journal lines and excluding drafts. General ledger, balance sheet, income statement, cash flow, approval limits, period-close service, opening balances, cost centers, projects, subledgers, inventory valuation, tax, payroll, bank reconciliation and year-end closing are subsequent modules. No production deployment or accounting certification is claimed.
