# Fiscal year-end close and opening balances

The native accounting module supports a controlled year-end sequence.

## Close a fiscal year

1. Close every accounting period except the final period.
2. Keep the final period open; it must end on the fiscal-year end date.
3. Ensure no draft journals remain in the year.
4. Select an active posting equity account whose normal balance is credit as the retained-earnings destination.
5. The year-end service creates and posts an immutable closing journal in the final period. Revenue balances are closed to debit and expense/cost balances to credit; the balancing net result is posted to retained earnings.
6. The service closes the final period and fiscal year in the same database transaction.

The close is idempotency-guarded by the journal source type and source ID. If there are no P&L balances, the year and final period can close without a zero-value journal.

## Open the next fiscal year

For a new open fiscal year immediately following a closed year, the administrator can post opening balances. The service carries forward cumulative posted base-currency balances for posting accounts classified as asset, liability, or equity. It excludes revenue, expense, and cost accounts, which should have been closed to retained earnings.

Each fiscal year stores its base-currency code when it is created. Journal posting checks that the platform default currency still matches that snapshot; changing the platform base currency mid-year blocks further posting until the original setting is restored. The opening journal is posted into the first open period of the new year and requires the previous and next fiscal years to share the same base-currency snapshot. The journal must balance exactly; if it does not, the operation is rejected for review. A unique source type/source ID prevents duplicate opening journals.

## Controls and limitations

- Posted journals and lines remain immutable.
- The close action does not silently close earlier periods; administrators must close them first.
- A draft journal anywhere in the year blocks year-end closing.
- Retained earnings account selection is explicit; the service does not guess an account by name.
- Base-currency snapshots on posted journal lines are used. The service does not recalculate historical FX rates.
- This is a year-end close and carry-forward foundation. It does not replace jurisdiction-specific statutory closing, tax adjustments, audit approval, consolidation, or retained-earnings appropriation workflows.

A new migration (`2026_12_01_000029_add_fiscal_year_base_currency_snapshot`) adds the fiscal-year currency snapshot. The phpMyAdmin installer includes the final column and records this migration.
