# Changelog

## 0.1.0-dev — Development checkpoint

- Phase 038 weighted-average inventory valuation foundation.
- cPanel installer and secure version updater are specified in `docs/CPANEL_INSTALLER_AND_UPDATER.md`; implementation is pending.
- See `docs/PROJECT_CHECKPOINT.md` for the resume point and verified scope.


## Unreleased — 2026-12-01

- Added per-store sales invoice profiles and sequential numbering.
- Added proforma, official and informal invoice workflows from marketplace order snapshots.
- Added official invoice readiness gates, immutable issued records and audited void history.
- Added isolated invoice administration styling and phpMyAdmin installer schema.
- Verified in GitHub Actions run 46665441678: 94 tests, 414 assertions, SQLite and MySQL migrations plus installer import.


## Unreleased — 2026-12-01

- Added supplier invoice draft submission against purchase orders.
- Added admin three-way quantity matching against posted, uninvoiced goods receipt quantities.
- Added exact GRNI value allocation across partial invoices and native accounts-payable journal posting.
- Added dedicated supplier invoice AP and purchase-price / FX variance account mappings.
- Verified in GitHub Actions run 46668502710: 98 tests, 437 assertions, SQLite and MySQL migrations plus phpMyAdmin installer import.
