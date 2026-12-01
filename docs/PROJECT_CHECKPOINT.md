# NEXORA GLOBAL — Project checkpoint

Last verified implementation checkpoint: **Phase 038 — weighted-average inventory valuation**.

Repository: https://github.com/infohiperkala-jpg/nexora-global  
Branch: `main`  
Last CI run recorded for this checkpoint: `46629461908` (reported successful; see GitHub Actions for the authoritative current status).

## Implemented through this checkpoint

- Laravel 13 / PHP 8.3+ modular monolith, MySQL 8 and phpMyAdmin schema installer.
- International multi-vendor marketplace foundation, dynamic catalog, storefront, carts, orders, vendor fulfillment, returns, payments/ledger foundations.
- Customer 360, private digital archive, support tickets and evidence attachments.
- Native double-entry accounting foundations: chart of accounts, fiscal years/monthly periods, immutable posted journals, reporting and guarded period/year closing.
- Bank reconciliation and inventory/procurement foundations.
- Product variants, multi-warehouse inventory, warehouse transfers, order reservations/consumption, cycle counts, purchase orders and partial goods receipts.
- Phase 038 adds foreign-currency purchase-cost snapshots, warehouse weighted-average valuation and immutable inventory valuation layers.

## Next development item

Continue with automatic accounting entries for purchase receipts, including explicit inventory-asset / GRNI account mapping, open-period validation, idempotency and tests. Do not claim receipt-to-ledger automation is implemented until verified.

## Required delivery work — cPanel installer and updater

The user requires an easy installation package for conventional cPanel shared hosting and an administrator module named **Version Updates / به‌روزرسانی نسخه**.

Planned capabilities:
1. A versioned release manifest and changelog, with semantic version numbers and compatibility metadata.
2. A guided first-install flow for environment checks, database connection, schema installation, APP_KEY generation, initial administrator creation and secure installer lock/removal.
3. A distributable ZIP package suitable for upload through cPanel File Manager. Keep application code and secrets outside the public document root wherever the host allows it.
4. An administrator-only updater screen that accepts a release ZIP upload, validates package structure, version, compatibility, checksum/signature and archive paths, stages files, takes/requests a database backup, runs reviewed migrations, records the release history and supports rollback of code where safe.
5. Uploads should support resumable/chunked transfer and a requested maximum package size of **2,000 MB**, but the UI must clearly report the effective server-side PHP/web-server limits. A PHP setting cannot override host-level limits; direct-to-private-temp or cPanel/CLI alternatives may be required.
6. Updates must never overwrite `.env`, user uploads, private documents, storage data or host-specific configuration. Do not execute arbitrary scripts from an uploaded archive.
7. Protect against CSRF, path traversal, ZIP bombs, symlinks, malicious PHP in public paths, interrupted updates and concurrent update attempts. Require a maintenance/lock strategy and audit log.
8. Keep the installer inaccessible after successful setup; never expose a public unauthenticated admin bootstrap route.
9. Add isolated CSS for the updater module and update README, shared-hosting guide, SQL installer/migrations and roadmap together.

## Hosting and security constraints

- The target is shared cPanel hosting; Docker, Redis, Node build tooling and permanently running workers must not be mandatory.
- A 2 GB upload limit is a product target, not a guarantee: actual limits depend on PHP `upload_max_filesize`, `post_max_size`, `max_execution_time`, web-server/proxy limits, disk quota and available temporary space.
- Prefer chunked uploads into a private temporary directory, integrity verification and staged extraction. If host constraints prevent 2 GB browser uploads, provide a documented cPanel File Manager / FTP upload path for the package.
- Keep production secrets, database credentials and real user data out of Git.
- Never describe the project as production-ready or claim a live cPanel deployment without an actual installation and security/restore test.

## Resume instruction

When work resumes, inspect the current `main` branch and CI state first. Resume at the next accounting integration phase, while implementing the cPanel installer and versioned updater as separately testable delivery phases. Update this checkpoint whenever a phase is completed and CI is verified.
