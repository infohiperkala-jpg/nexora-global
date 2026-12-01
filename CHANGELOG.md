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

## Unreleased — 2026-12-01 — Phase 042

- Added manual partial and final supplier invoice payments with invoice-scoped idempotency and overpayment protection.
- Added immutable payment records and balanced native accounts-payable / bank-account journal posting.
- Added basic supplier invoice due, overdue, paid and outstanding views with isolated admin CSS.
- Added the supplier payment table to the phpMyAdmin installer.
- Verified in GitHub Actions run 46678374590: 101 tests, 448 assertions, SQLite and MySQL migrations plus phpMyAdmin installer import.
- See `docs/SUPPLIER_INVOICE_PAYMENTS.md` for currency restrictions and operational boundaries.
- Built the PHP 8.4 production-dependency cPanel ZIP in run 46678689215; the package does not yet include a guided installer/updater.

## Unreleased — 2026-12-01 — Phase 043

- Added private PDF/image remittance evidence upload for posted supplier payments.
- Added SHA-256, uploader and payment-date metadata in the digital archive.
- Added payment-level evidence links and isolated admin UI styling.
- Supplier statement reconciliation remains a separate future phase. Verified in CI run 46680926574: 102 tests, 454 assertions, PHP lint, SQLite/MySQL migrations and phpMyAdmin SQL import.

## Unreleased — 2026-12-01 — Phase 044

- Added manual supplier statement records with period, currency and opening/closing balances.
- Added exact matching of supplier invoice and payment lines using reference, date, currency and amount.
- Prevented reusing posted invoices/payments across statements and added exact closing-balance proof.
- Locked matched lines and completed statements; added admin UI, isolated CSS, tests and phpMyAdmin schema.
- CSV/OFX/MT940 import, automated suggestions and discrepancy journals remain future work. Verified in CI run 46682778832: 104 tests, 461 assertions, PHP lint, SQLite/MySQL migrations and phpMyAdmin SQL import.

## Unreleased — 2026-12-01 — Phase 045

- Added strict supplier statement CSV intake (UTF-8 comma-delimited schema, 10 MiB and 10,000-row limits).
- Added per-supplier SHA-256 duplicate detection and private original-file storage with authenticated download.
- Added transactional row import, source metadata, admin UI, tests and phpMyAdmin installer schema.
- OFX/MT940/CAMT.053, OCR and fuzzy matching remain future work. Verified in CI run 46684553376: 106 tests, 470 assertions, PHP lint, SQLite/MySQL migrations and phpMyAdmin SQL import. PHP 8.4 cPanel dependency package built in run 46684553259.

## Unreleased — 2026-12-01 — cPanel first-run installer and bridge

- Added the HTTPS-only first-run wizard, private environment generation, empty-MySQL guard, APP_KEY generation, SQL import, first Super Admin and installation lock.
- Added public_html index and installer bridges plus dotfile-protection rewrite rules.
- Added no-SSH installation guide for the user's /home/nokiya/nexora_app and /home/nokiya/public_html layout.
- Verified package workflow 46685286012 on PHP 8.4: 106 tests, 470 assertions, production dependencies and ZIP artifact. No live-host deployment is claimed.
