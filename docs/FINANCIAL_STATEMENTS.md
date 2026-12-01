# Financial statements

The admin route `admin.accounting.financial-statements` provides posted-entry-only trial balance, period income statement, and as-of-date balance sheet reports in the accounting base currency.

- Trial balance aggregates cumulative posted base-currency debit and credit totals through the selected end date.
- Income statement calculates revenue, expenses and costs for the selected date range.
- Balance sheet calculates assets, liabilities and equity through the selected end date and includes cumulative unclosed revenue/expense results in equity, so prior periods are not omitted merely because the user selected a shorter income-statement range.
- Draft journals are excluded. Posted journal rows are immutable.
- Decimal arithmetic for report totals uses the project's exact decimal helper; no binary floating-point aggregation is used in PHP.

Cash-flow statement is intentionally not exposed yet. The chart of accounts does not yet contain explicit cash-account and operating/investing/financing activity mappings. Publishing a categorized cash-flow statement before those mappings exist would require guessing based on account names or descriptions, so it remains a planned feature.

Route: `/admin/accounting/financial-statements?from=YYYY-MM-DD&to=YYYY-MM-DD`.
