# NEXORA GLOBAL — Project checkpoint

Current development checkpoint: **Phase 058 — immutable backup-pair verification** (matched-pair restore rehearsal CI-verified; further adversarial review remains in progress).

Repository: https://github.com/infohiperkala-jpg/nexora-global  
Branch: `main`  
Last completed full application CI run: `46734514219` — success (PHP lint, SQLite migrations, route registration, Blade compilation, PHPUnit, MySQL 8 migrations and phpMyAdmin SQL import); 158 tests / 806 assertions, one skipped. MySQL 8 matched backup-pair restore rehearsal: 1 test / 31 assertions (ZIP pair verification, isolated file extraction and disposable MySQL database restore). Latest PHP 8.4 cPanel package run: `46734514243` — success; artifact `15534324587`, 7,567,968 bytes, SHA-256 `75e899a54066991bd8d43a96e5c80a9d0182eabc63c103d7e72558652831c0f1`, expires 2026-12-15.nt, SQLite migrations, route registration, Blade compilation, PHPUnit, MySQL 8 migrations and phpMyAdmin SQL import); 158 tests / 796 assertions, one skipped. MySQL 8 logical restore rehearsal: 1 test / 16 assertions. Latest PHP 8.4 cPanel package run: `46733293403` — success; artifact `15533842351`, 7,567,294 bytes, SHA-256 `21d30ef0359bef230658cca76d6e3a2790acd1f46786ef5ddb464e3c702c621f`, expires 2026-12-15.

## Implemented through this checkpoint

- Laravel 13 / PHP 8.3+ modular monolith, MySQL 8 and phpMyAdmin schema installer.
- International multi-vendor marketplace foundation, dynamic catalog, storefront, carts, orders, vendor fulfillment, returns, payments/ledger foundations.
- Customer 360, private digital archive, support tickets and evidence attachments.
- Native double-entry accounting foundations: chart of accounts, fiscal years/monthly periods, immutable posted journals, reporting and guarded period/year closing.
- Bank reconciliation and inventory/procurement foundations.
- Product variants, multi-warehouse inventory, warehouse transfers, order reservations/consumption, cycle counts, purchase orders and partial goods receipts.
- Phase 038 adds foreign-currency purchase-cost snapshots, warehouse weighted-average valuation and immutable inventory valuation layers.
- Phase 039 posts goods receipts into native accounting using per-store inventory/GRNI account mappings and idempotent journal source references.
- Phase 040 adds per-store proforma, official and informal sales invoices, order-line snapshots, sequential numbering, official-issuance readiness checks, immutable issued documents and reasoned/audited voids. The phpMyAdmin installer includes the new tables.
- Phase 041 adds supplier invoice drafts, admin matching against posted and not-yet-invoiced receipt quantities, exact GRNI value allocations, dedicated AP and purchase-price/FX variance account mappings, and idempotent native AP journal posting. The phpMyAdmin installer includes the matching tables.
- Phase 042 adds manual supplier invoice payments, partial/final settlement, reference-based idempotency, overpayment prevention, immutable posted payment records, native AP/bank journals, and basic due/overdue/settled views. The phpMyAdmin installer includes the payment table.
- Phase 043 adds private PDF/image remittance evidence for posted supplier payments, SHA-256 metadata, digital archive linkage and admin-only upload/download controls. No payment or journal values are changed.
- Phase 044 adds manual supplier statements, exact invoice/payment line matching, duplicate-match prevention, opening-to-closing balance proof and immutable completed statements. The phpMyAdmin installer includes both statement tables.
- Phase 045 adds strict CSV import (10 MiB / 10,000 rows), SHA-256 duplicate-file detection per supplier, private source storage and authenticated source download. The phpMyAdmin installer includes the import audit table.\n- cPanel first-run installation is implemented in `public/install.php`: HTTPS gate, PHP/extension checks, empty-MySQL validation, private `.env`, random APP_KEY, one-time `INSTALL_ALL.sql` import, first Super Admin and private installation lock. Public bridge templates are in `deploy/cpanel/public_html/`.

## Phase 046 — version updater diagnostics

- [x] Add Super Admin-only read-only diagnostics at `/admin/version-updates`.
- [x] Report installed version, PHP version/SAPI, upload and POST limits, execution/memory limits, visible filesystem free/total space, storage writability and required extension presence.
- [x] Explicitly disclose unobservable web-server/proxy limits and cPanel quota; do not imply that 2,000 MB browser uploads are supported.
- [x] Keep diagnostics CSS isolated in `public/css/admin/version-updates.css`.
- [x] Verify PHP lint, route registration, Blade compilation, migrations, PHPUnit, MySQL/phpMyAdmin import and PHP 8.4 cPanel package assembly in CI. Dedicated authorization/diagnostic feature tests remain outstanding.

## Phase 047 — signed release manifest foundation

- [x] Define schema-version-1 release manifest JSON Schema.
- [x] Implement canonical JSON signing contract using detached RSA-SHA256.
- [x] Require an out-of-band trusted RSA public key; fail closed when absent or invalid.
- [x] Validate semantic version, release ID, PHP compatibility, required extensions, file inventory, SHA-256 format and duplicate paths.
- [x] Reject absolute paths, traversal, backslashes, protected data/config/runtime paths and unknown manifest fields.
- [x] Add unit coverage for valid signatures, modified payloads, missing trust key, duplicate paths and protected paths.
- [x] Verify CI on PHP 8.3 with 116 tests / 525 assertions and MySQL 8/phpMyAdmin SQL import.
- [x] Build a PHP 8.4 cPanel package containing the verifier foundation (artifact details below).
- [x] Add a read-only ZIP inspector that verifies the embedded signed manifest and exact file inventory.
- [x] Reject malformed/traversal paths, extra/missing/case-colliding entries, symlinks/special files, encrypted/unsupported entries and excessive size/compression ratios.
- [x] Stream archive contents through SHA-256 without extracting files; fail closed if PHP `ext-zip` is unavailable.
- [x] Add archive tests for valid packages, tampering, unexpected/missing entries, traversal and compression-ratio limits.
- [x] Verify PHP 8.3 application CI, including MySQL 8 migrations and phpMyAdmin SQL import: run `46697202328`, 124 tests / 585 assertions.
- [x] Build and test the PHP 8.4 cPanel package: run `46697202302`, 124 tests / 585 assertions; artifact `15514782218`, 7,494,197 bytes, SHA-256 `f0b1e87bad0df4ab4bc1c4082e71f530b13cf62460c2f49764bd1107503b1fb2`, expires 2026-12-15.
- [x] Extraction and activation remain disabled.

## Next development item

Next: add scheduled cleanup for expired upload sessions, then design safe extraction and staged activation as separate reviewed phases. Extraction and activation remain disabled. Extraction and activation remain disabled. secure package verification, private staged uploads, backup/rollback and effective host-limit reporting; then OFX/MT940/CAMT.053 intake, automated matching suggestions, jurisdiction-specific tax calculation and sales receivables. Phase 044 was verified in CI run `46682778832` with 104 tests and 461 assertions. Phase 045 passed CI run `46684553376` with 106 tests and 470 assertions. Supplier invoice tax is currently blocked when non-zero; no tax treatment or country compliance is assumed. Phase 042 passed CI run `46678374590` with 101 tests and 448 assertions. Phase 043 passed CI run `46680926574` with 102 tests and 454 assertions. A PHP 8.4 cPanel production-dependency ZIP was also built successfully in run `46678689215` (artifact `15504606527`, 7,459,587 bytes, SHA-256 `ad9473e86f5c5d2c7295a7dceec80dcf91f2cfef74700380b1a11250c39efab2`, expires 2026-12-15). This is a source package with `vendor`, not the guided installer or updater; those remain pending.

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


Latest cPanel package artifact: run `46684553259`, artifact `NEXORA-GLOBAL-cPanel-PHP84`, SHA-256 `212f8056d6885baf428b3610eef9e779bfb3be4efbab86960335b1edb99781df`, expires 2026-12-15. It is a dependency-bundled application ZIP, not yet a guided web installer or updater.
\n\nLatest verified cPanel build: workflow run `46685286012` succeeded on PHP 8.4, including PHP lint for the bridge, SQLite migrations, all 106 tests / 470 assertions, production Composer dependencies and ZIP assembly. Artifact `NEXORA-GLOBAL-cPanel-PHP84` (ID `15505837651`, SHA-256 `ea74aa91e9782f3b8f688ce9668b1cbc76566028ead2079d12862a80e2d84faa`, expires 2026-12-15). The package is not yet a version updater and has not been installed on the user's live cPanel account.\n

Phase 046 CI: application run `46694163751` succeeded. PHP 8.4 cPanel package run `46694156713` succeeded; artifact `NEXORA-GLOBAL-cPanel-PHP84` ID `15513131437`, size 7,485,852 bytes, SHA-256 `cf75ca45911de4bda2e56411190602a148cf400f0f9ecdf26845208b976ea55e`, expires 2026-12-15. The package is built but has not been installed on the live cPanel account.


Phase 047 verification: application workflow run `46695699784` succeeded with 116 tests and 525 assertions. cPanel PHP 8.4 package workflow run `46694949129` succeeded and includes the signed-manifest verifier/config/schema. Artifact `NEXORA-GLOBAL-cPanel-PHP84` ID `15513326878`, size 7,489,291 bytes, SHA-256 `f54686bf8b7f2668ec4da6c8dd71e748d01188ea41023d8e459dfa775c7f7892`, expires 2026-12-15. The cPanel package build preceded test-only and documentation/checkpoint commits; no application runtime code changed after that package build. It has not been installed on the live cPanel account.
\n\nPhase 048 implementation adds `ReleaseArchiveInspector` and bounded `release.archive` settings. It validates `manifest.json` with the out-of-band RSA trust key, checks all archive entries against the signed inventory, hashes files by streaming, and performs no extraction. CI status is pending at this checkpoint update.\n\n\nPhase 048 CI verification: PHP 8.3 application run `46697202328` succeeded with 124 tests / 585 assertions, including MySQL 8 migrations and phpMyAdmin SQL import. PHP 8.4 cPanel package run `46697202302` succeeded with 124 tests / 585 assertions. Artifact `NEXORA-GLOBAL-cPanel-PHP84` ID `15514782218`, 7,494,197 bytes, SHA-256 `f0b1e87bad0df4ab4bc1c4082e71f530b13cf62460c2f49764bd1107503b1fb2`, expires 2026-12-15. It is not installed on the live cPanel account.\n

## Phase 049 — private resumable release upload foundation

- [x] Add release upload and chunk tables to Laravel migrations and INSTALL_ALL.sql.
- [x] Add Super Admin endpoints for session creation, status, chunk transfer, completion and abort.
- [x] Store chunks and verified ZIP archives on the private local disk, outside public web paths.
- [x] Validate chunk bounds, exact positional size, per-chunk SHA-256, total archive size and whole-file SHA-256; make identical retries idempotent and reject conflicting retries.
- [x] Allow browser resume using server-reported received chunk indexes and local session metadata.
- [x] Verify completed archives with the Phase 048 signed manifest and ZIP inspector; no extraction or activation.
- [x] Add a browser upload interface with a 1 MiB default chunk size and configurable application limits.
- [x] Add an hourly bounded Artisan command to expire stale upload sessions and delete their private chunks; cPanel scheduler cron still must be configured.
- [x] Add operational recovery for interrupted assembly sessions.
- [x] Verify PHP 8.3 application CI, including MySQL 8 migrations and phpMyAdmin SQL import: run `46705631216`, 132 tests / 612 assertions.
- [x] Build and test the PHP 8.4 cPanel package: run `46705631444`, 132 tests / 612 assertions; artifact `15518132929`, 7,513,040 bytes, SHA-256 `28d1a9e850f5eee1126f2b359cb5673c96f2683e54dd3479f48bc6f32115fea6`, expires 2026-12-15.

The 2 GiB configured total size is an application ceiling only. It is not a guarantee of effective PHP, POST, proxy, web-server, temporary-space or cPanel quota limits. The release page displays the configured chunk/total ceilings and existing PHP diagnostics. A configured out-of-band RSA public key and PHP ext-zip are required before the browser upload control is enabled. Verified archives remain private and are not installed.


Phase 049 verification: application workflow run `46705631216` succeeded with 132 tests / 612 assertions, including MySQL 8 migrations and phpMyAdmin SQL import. PHP 8.4 cPanel package workflow run `46705631444` succeeded with 132 tests / 612 assertions. Artifact `NEXORA-GLOBAL-cPanel-PHP84` ID `15518132929`, size 7,513,040 bytes, SHA-256 `28d1a9e850f5eee1126f2b359cb5673c96f2683e54dd3479f48bc6f32115fea6`, expires 2026-12-15. It is not installed on the live cPanel account. cPanel scheduler cron must be configured by the account owner for hourly expiry cleanup.\n

## Phase 050 — interrupted release assembly recovery (CI verified)

- [x] Serialize live archive assembly and recovery with a private per-upload filesystem lock; a live assembly cannot be reclassified as stale even if it runs longer than the recovery age threshold.
- [x] Add bounded recovery for stale `assembling` sessions: verify exact archive size, whole-file SHA-256, trusted signed manifest and ZIP inventory before marking verified.
- [x] Reject and clean up missing, truncated, hash-mismatched or invalid staged archives; preserve verified archives and their audit metadata.
- [x] Skip active locks and state changes; schedule recovery every ten minutes with a 15-minute inactivity threshold.
- [x] Add tests for successful recovery of a signed archive, rejection of a truncated archive and skipping an active assembly lock.
- [x] Verify PHP 8.3 CI, SQLite migrations, route registration, Blade compilation, PHPUnit (135 tests / 629 assertions), MySQL 8 migrations and phpMyAdmin SQL import: run `46710134191`.
- [x] Build and test the PHP 8.4 cPanel package (135 tests / 629 assertions): run `46710134265`; artifact `15523165516`, 7,514,629 bytes, SHA-256 `1cd06673f1352864ff8e3f1f6d66ca4c75519f27a0f9f397086dbedcdd873d8c`, expires 2026-12-15.

No extraction, installation, activation, backup or rollback is implemented. The cPanel scheduler cron must be configured by the account owner for both scheduled commands.


## Phase 051 — isolated private release extraction (CI verified)

- [x] Add extraction metadata columns through Laravel migration 050 and mirror them in the phpMyAdmin `INSTALL_ALL.sql` schema.
- [x] Add a Super Admin extraction endpoint and page control for already verified release uploads.
- [x] Recheck the archive SHA-256, signed manifest and full ZIP inventory before extraction; require the manifest to match the previously verified record.
- [x] Stream inventory files one at a time into a separate private temporary tree; verify exact size and SHA-256 during extraction.
- [x] Reject symbolic links, unexpected paths/files and unsafe extraction targets; use private file/directory permissions and atomically rename the completed tree.
- [x] Make extraction idempotent and revalidate the existing staged tree against the signed inventory before reporting it as valid.
- [x] Test successful private extraction, existing-tree tampering, changed archive rejection, unverified upload rejection and rendered Super Admin controls.
- [x] Verify PHP 8.3 CI, SQLite migrations, route registration, Blade compilation, PHPUnit (138 tests / 652 assertions), MySQL 8 migrations and phpMyAdmin SQL import: run `46712040187`.
- [x] Build and test the PHP 8.4 cPanel package (138 tests / 652 assertions): run `46712040055`; artifact `15522382324`, 7,519,043 bytes, SHA-256 `760d4b6cf62dd3ef72f13232a27d5d8719a1c8e836cd8943de4021045fcc7b19`, expires 2026-12-15.

The extracted release remains under `storage/app/private/release-staging/{upload_uuid}/extracted`. It is not copied into the live application or `public_html`; no uploaded code is executed. Live file replacement, backups, maintenance mode, migration execution, release activation, release history and rollback remain disabled. The extraction web request remains subject to host execution-time and disk-quota limits.


## Phase 052 — read-only live-file change preview (CI verified)

- [x] Add a read-only comparison of signed manifest files against the current application root.
- [x] Recheck original archive SHA-256, trusted signed manifest, staged tree inventory and each staged file hash/size.
- [x] Reject unexpected staged files, symlinks, special filesystem entries, unsafe target parents and paths outside the resolved application root.
- [x] Classify each manifest entry as add, replace or unchanged; include current/release SHA-256 values and summary counts.
- [x] Add paginated, owner-checked, throttled Super Admin endpoint and text-only browser rendering.
- [x] Verify no live file is changed by preview; test replace classification and unexpected staged-file rejection.
- [x] PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46715311530`, 139 tests / 667 assertions.
- [x] PHP 8.4 cPanel package: run `46715648238`, artifact `15522674362`, 7,525,002 bytes, SHA-256 `37f2e32bb2ddfa79da58148d09ec272b4ea39ede8f65a7970a272de1b7385e01`, expires 2026-12-15.

The preview is a point-in-time read-only comparison only. An optional `deletions` array in the signed manifest explicitly identifies paths intended for future removal; omitted paths are never interpreted as deletions. The preview classifies those signed paths as `delete` or `delete_missing` and performs no deletion. It does not lock or reserve live files, create backups, replace files, run migrations, activate releases or provide rollback. No live updater has been deployed or enabled.


## Phase 053 — explicit signed deletion inventory (CI verified)

- [x] Extend the strict release manifest with optional `deletions`; omission means no deletion operations.
- [x] Validate relative paths, protected locations, duplicates, case collisions, `manifest.json`, nested file/deletion conflicts and configured inventory limits.
- [x] Show explicit signed deletion and already-absent deletion entries in the paginated read-only preview.
- [x] Keep all deletion behavior read-only; no live file is removed.
- [x] Update JSON Schema, browser summary and cPanel updater documentation.
- [x] Add verifier and feature tests for signed deletions and non-mutation of live files.
- [x] Verify PHP 8.3 CI, SQLite migrations, route registration, Blade compilation, PHPUnit (142 tests / 719 assertions), MySQL 8 migrations and phpMyAdmin SQL import: run `46717428258`.
- [x] Build and test PHP 8.4 cPanel package (142 tests / 719 assertions): run `46717428603`; artifact `15525891007`, 7,528,053 bytes, artifact SHA-256 `1f3928a7349abf9f15d4fbe9f410c0d7f01e875b19d721751891ff76056fec46`, expires 2026-12-15.

Live deletion execution remains disabled until a separately reviewed backup, rollback and atomic activation process exists.


## Phase 054 — immutable release preflight plans (CI pending)

- [x] Persist a release plan linked to its verified upload and creator, with release ID/version, canonical signed-manifest SHA-256, full preview SHA-256, summary and a JSON snapshot of every planned file operation.
- [x] Add a short configurable plan lifetime (`NEXORA_RELEASE_PLAN_TTL_MINUTES`, default 30 minutes).
- [x] Revalidate against the original privately staged signed archive and current live file state; mark plans `ready`, `stale` or `expired` without changing live files.
- [x] Serialize revalidation with a database row lock; only the plan creator can revalidate it.
- [x] Expose Super Admin create/revalidate endpoints and the updater preflight button.
- [x] Mirror the plan table in the phpMyAdmin SQL installer.
- [x] Add tests for persisted snapshots, successful revalidation, changed live preview and expiry.
- [x] Verify PHP 8.3 CI, SQLite migrations, route registration, Blade compilation, PHPUnit (149 tests / 757 assertions), MySQL 8 migrations and phpMyAdmin SQL import: run `46720653210`.
- [x] Build and test PHP 8.4 cPanel package (149 tests / 757 assertions): run `46720653546`; artifact `15526318125`, 7,538,821 bytes, SHA-256 `438b22760f100bbd6fc8e3f235020b338a882b4402021df8d927902a544748f4`, expires 2026-12-15.

A `ready` plan is only a fresh preflight snapshot, not an approval to execute. There is still no live file copy, replacement, deletion, database backup, migration execution, maintenance mode, activation or rollback. The plan must be revalidated again immediately before any future activation workflow.

## Phase 055 — verified private file backup (CI verified)

- [x] Add a creator-owned backup record linked one-to-one to a ready release plan.
- [x] Snapshot only existing files marked replace or explicit delete; new, unchanged and already-absent paths are not copied.
- [x] Revalidate every operation against current live state before and after archive creation; reject stale add/replace/delete/unchanged/deletion targets.
- [x] Build a private ZIP containing original file bytes plus a manifest with path, size, SHA-256, mode, modification time and planned action.
- [x] Reopen the ZIP and verify its exact entry inventory, every entry size/hash, the backup manifest and complete archive SHA-256.
- [x] Apply private file-count/size limits, a conservative free-space check and idempotent retry behavior.
- [x] Move the plan to backed_up only after the private archive has passed verification.
- [x] Add Super Admin backup endpoint and updater control; return database_included=false and live_files_changed=false.
- [x] Mirror the backup table in the phpMyAdmin SQL installer and add tests for verified archives, stale targets, ownership and idempotency.
- [ ] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI and PHP 8.4 cPanel package.

This is a file-only recovery snapshot, not a complete system backup. It does not include MySQL data, user uploads or external provider state. No live file is changed; extraction, restoration, activation, database migration execution and rollback remain disabled. Host disk quotas can be lower than reported free space, so configured byte limits and free-space checks are not a guarantee of available hosting capacity.


## Phase 056 — consistent private MySQL database snapshot (CI verified)

- [x] Add a creator-owned database backup record linked one-to-one to the preflight plan.
- [x] Require MySQL/PDO MySQL, REPEATABLE READ, InnoDB-only tables and gzip support.
- [x] Fail closed when views, triggers, stored routines or scheduled events are present rather than silently omitting them.
- [x] Stream table definitions and rows into a private gzip SQL dump without loading entire tables into memory.
- [x] Preserve binary/blob/bit values as hex literals; quote other values through PDO.
- [x] Enforce table, row and source-byte ceilings; verify gzip decompression, uncompressed SHA-256 and compressed archive SHA-256.
- [x] Require the previously verified file backup and transition the plan to fully_backed_up only after database snapshot verification.
- [x] Add idempotent retry, Super Admin endpoint and updater control.
- [x] Mirror the database backup table in the phpMyAdmin SQL installer.
- [x] Add a MySQL-only integration test and run it in CI.
- [x] Verify PHP 8.3 CI, SQLite suite (150 tests / 757 assertions; one MySQL-only skip), MySQL 8 migrations, phpMyAdmin SQL import and the dedicated MySQL snapshot test (1 test / 14 assertions): run 46722417817.
- [x] Verify PHP 8.4 cPanel package and test suite (150 tests / 757 assertions; one MySQL-only skip): run 46722327259; artifact 15526899786, 7,547,056 bytes, SHA-256 abca6ac91deb438080a5398f7da41bc6dc9d676b0f5c6961685678a39d800f02, expires 2026-12-15.

This is a logical MySQL dump, not a physical database image. It supports only InnoDB base tables and stops if views, triggers, routines or events exist. It does not include user-uploaded files, private media storage, secrets outside the database, hosting account configuration or external provider state. Restore rehearsal and automatic restoration are not implemented. No live file, database row or release is modified by this backup workflow.


## Phase 056 — MySQL snapshot, restore rehearsal and off-host download (CI verified)

- [x] Add a private MySQL 8 logical snapshot using PDO streaming and gzip; require InnoDB and REPEATABLE READ, and fail closed for views, triggers, routines, events, generated/invisible columns, unsupported engines, and configured size/table/row limits.
- [x] Verify compressed archive SHA-256 and decompressed SQL content SHA-256; persist table/row counts and a snapshot manifest.
- [x] Require a verified file backup first; link the database snapshot to the same preflight plan and make retries idempotent.
- [x] Add a MySQL integration test that restores the logical dump into a newly created empty database and checks restored table count and a known user row.
- [x] Add authenticated, creator-owned, rate-limited file/database backup download routes. Recheck private path, byte count and archive SHA-256 before download.
- [x] Add browser download controls so the operator can copy verified archives off-host.
- [x] PHP 8.3 CI: 154 tests / 770 assertions (1 skipped), MySQL 8 migrations and phpMyAdmin SQL import; MySQL logical restore rehearsal: 1 test / 16 assertions. Run `46724914624`.
- [x] PHP 8.4 cPanel package: run `46724914681`, artifact `15527349379`, 7,552,077 bytes, SHA-256 `eb8a9569f2f6cf32e4c2de9e542e3bd38abf9150933c27a1979e968f46f95fe6`, expires 2026-12-15.

The logical snapshot includes application database base tables only. It rejects unsupported database objects instead of silently omitting them. It does not include user-uploaded/private media files, hosting account configuration, secrets outside the app database, or external provider state. A successful CI restore rehearsal is not a production restore rehearsal. The operator must download the archives to a separate trusted location; same-host private storage alone is not disaster recovery. No live application files are replaced, no migrations are executed, and activation/rollback remain disabled.


## Phase 057 — backup-pair verification and isolated restore rehearsal runbook

- [x] Add `docs/BACKUP_RESTORE_RUNBOOK.md` covering off-host download, independent SHA-256 checks, ZIP/gzip integrity tests, disposable MySQL 8 restore rehearsal, isolated file restore rehearsal, success criteria and hosting limitations.
- [x] Clarify that the file backup is a delta archive, not a complete application copy, and that both archives exclude user uploads/private media, hosting configuration, external provider state and secrets outside the database.
- [x] Explicitly prohibit rehearsal against the active production database or application directory.
- [x] Align `docs/CPANEL_INSTALLER_AND_UPDATER.md` with Phase 056 implementation and current production-restore/activation limitations.
- [ ] Verify documentation commits through the repository's PHP 8.3 validation and PHP 8.4 cPanel package workflows.

This phase adds operational guidance only. It does not add a production restore button, production database overwrite, live file replacement/deletion, migration execution, activation or rollback.

## Phase 058 — immutable backup-pair verification (CI verified; additional review ongoing)

- Added `release_backup_pair_verifications` migration and Eloquent model, plus a Super Admin-only throttled endpoint and admin-page control.
- Verification binds one plan, one file backup and one MySQL backup to the actor, timestamp, release identity, archive/content digests and canonical verification-payload SHA-256. A unique plan constraint prevents multiple success records for one plan.
- Rechecks private paths, regular-file status, exact archive byte lengths and SHA-256 values; validates the embedded ZIP manifest, exact archive inventory, every file-entry size/hash, safe paths and ZIP special entries.
- Cross-checks database manifest identity, archive/content digests, byte counts, file-backup digest and InnoDB table/row inventory totals.
- Replaced `gzread()` verification with bounded streaming `inflate_add()` using `ZLIB_ENCODING_GZIP`. Acceptance requires `ZLIB_STREAM_END` and exact consumption of every compressed byte, rejecting truncated trailers and trailing data that `gzread()` may silently accept.
- Strengthened final locked checks for plan identity, backup IDs/paths/statuses, byte counts, file/table/row counts, digests and manifests. Existing verification records are checked against the canonical snapshot hash before idempotent reuse.
- Added feature tests for successful/idempotent verification, missing backup, truncated and trailing-byte GZIP, unexpected ZIP entry, ZIP symlink, inconsistent table inventory, wrong backup cross-reference, immutable-record tampering, owner isolation, and expired/stale plans.
- Added a MySQL 8 matched-pair restore rehearsal: create a manifest-bound ZIP fixture and a real MySQL snapshot, verify the pair, extract the ZIP only into a unique temporary directory and verify file SHA-256, then restore SQL into a newly created disposable database and verify table count plus a known user row.
- [x] PHP 8.3 CI: 158 tests / 806 assertions (1 skipped), MySQL 8 migrations and phpMyAdmin SQL import; matched-pair restore rehearsal 1 test / 31 assertions: run `46734514219`.
- [x] PHP 8.4 cPanel package and test suite: run `46734514243`; artifact `15534324587`, 7,567,968 bytes, SHA-256 `75e899a54066991bd8d43a96e5c80a9d0182eabc63c103d7e72558652831c0f1`, expires 2026-12-15.
- [~] CI covers commit `01d54dcd`; ZIP path-variant and concurrency fault-injection tests, plus a host-specific restore rehearsal, remain desirable.
- The verification endpoint itself performs no extraction, SQL import, restore, activation, file replacement or live database mutation. The restore operations above occur only inside the disposable CI test environment.
