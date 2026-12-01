# NEXORA GLOBAL — Native accounting core

This module is an in-product accounting engine. It does not install, call, synchronize with, or require Sepidar, Rahkaran, or another external accounting product.

## Foundation delivered

- Hierarchical chart of accounts with parent-child relationships, account class, normal balance, level, posting-control flag, system protection and active state.
- Fiscal years and independently closable accounting periods.
- Journal headers with document/accounting dates, unique numbering, optional source identity and draft/posted status.
- Journal lines retain transaction currency, base-currency debit/credit and an explicit exchange-rate snapshot.
- Referential restrictions prevent deleting accounts, periods, or journals already used by accounting records.

## Accounting invariants

- Journal posting must be implemented through a service that locks the journal and period, checks the fiscal year and period are open, rejects inactive or non-posting accounts, validates positive one-sided amounts, and balances both transaction currency and base currency.
- Posted journals are immutable. Corrections must be represented by a separate reversal journal; never edit a posted document in place.
- A source identity is unique to prevent an operational event from creating duplicate accounting journals.
- Exchange rates and base-currency amounts are stored as historical snapshots; reports must not recalculate old journals using today's rates.

## Not yet included

This is the schema/model foundation only. Admin chart-of-accounts UI, journal-entry workflow, approval limits, period-close service, opening balances, trial balance, general ledger, balance sheet, income statement, cash flow, cost centers, projects, subledgers, inventory valuation, tax, payroll, bank reconciliation and year-end closing are subsequent modules. No production deployment or accounting certification is claimed.
