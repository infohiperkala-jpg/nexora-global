# NEXORA GLOBAL — Backup verification and restore rehearsal runbook

Status: operational guidance for the Phase 058 verified backup-pair workflow and private backup artifacts. This document does not enable a production restore or live release activation.

## 1. Scope and safety boundary

A release preflight plan can have two separate verified archives:

1. **File backup** — a private ZIP containing only existing live files classified by that plan as `replace` or explicitly signed `delete`. It is not a full copy of the application.
2. **Database backup** — a private gzip-compressed MySQL logical SQL dump containing application database base tables, linked to the same plan.

Both records must belong to the same plan and creator. A successful CI restore rehearsal is not evidence that a particular cPanel account can restore the data within its own time, disk, PHP, MySQL or phpMyAdmin limits.

Neither archive includes all of the following: user-uploaded/private media files, the hosting account configuration, secrets outside the database, external payment/provider state, DNS, mailboxes or third-party service data. Keep separate backups for those items.

**Never test a restore against the active production database or active application directory.** The procedures below use a disposable copy/target only. Do not run destructive SQL, drop/overwrite production tables, or extract an archive over the live site.

## 2. Capture the backup pair

From the Super Admin version-updater page:

1. Open the same release preflight plan that was revalidated immediately before backup.
2. Confirm its status is `fully_backed_up`.
3. Use **Verify backup pair** and wait for the immutable verification record to be created successfully. This confirms integrity and linkage of the two on-host archives; it does not restore either archive.
4. Download the file backup and database backup using their respective download controls.
5. Save both files outside the cPanel account, in a trusted location with restricted access.
6. Record the plan ID, release ID/version, verification ID, download date, file-backup SHA-256, database archive SHA-256 and database content SHA-256. Keep this record separate from the hosting account.

The application checks the private storage path, expected byte count and archive SHA-256 before streaming each download. That protects the download from a changed/missing on-host file; it does not replace independent verification after transfer.

Do not share these archives publicly. The database snapshot can contain customer, order, account and other confidential business data.

## 3. Verify the on-host backup pair

After both the file and database backups have been created for the same preflight plan, use the Super Admin **Verify backup pair** control before downloading them. The verifier checks that both records belong to the same plan and administrator, validates the private ZIP inventory and every archived file digest under the configured expanded file-count/byte ceilings, streams the embedded ZIP manifest under a configurable 16 MiB default limit, rejects nested `.htaccess` and `.user.ini` entries, validates the complete GZIP stream and decompressed SQL digest under its configured expanded-byte ceiling, and cross-checks the database manifest against the exact file-backup archive hash and recorded table/row inventory.

A successful pair verification creates one immutable record for that plan. It is an integrity attestation only: it does not decompress into a restore target, execute SQL, import a database, replace application files, or prove that the hosting provider can complete a restore within its limits. Download both archives and independently repeat the checks in the next section before a restore rehearsal.

If verification fails, stop and retain the error details. Do not edit either archive or its manifest to make the check pass; create a fresh preflight and backup pair after investigating the cause.

## 4. Verify downloaded archives before any restore

On a trusted workstation with standard ZIP, gzip and SHA-256 utilities:

- Calculate SHA-256 for each downloaded file and compare it with the values recorded by the updater.
- Run a ZIP integrity test on the file backup (for example, `unzip -t <file-backup>.zip`).
- Run a gzip integrity test on the database snapshot (for example, `gzip -t <database-backup>.sql.gz`).
- Decompress the SQL snapshot to a new local file only after the compressed archive passes its check. Keep the original gzip unchanged.
- Inspect the backup manifest inside the ZIP and confirm its plan/release identifiers and inventory. Do not execute files from either archive.

If any checksum or archive test fails, stop. Do not attempt a partial restore. Re-download from the authenticated updater or create a fresh backup pair.

## 5. Database restore rehearsal — disposable database only

The dump is intended for a **new, empty MySQL 8 database**. Create a disposable database and a dedicated temporary database user with only the permissions needed for the rehearsal. Confirm the database name carefully before import.

Preferred method when an authorized MySQL client is available:

1. Confirm the target database is new and empty.
2. Import the decompressed SQL file into that disposable database using the hosting provider's approved MySQL client procedure.
3. Check that the restored base-table count matches the backup manifest.
4. Check a small set of known, non-sensitive records/counts against the source snapshot metadata.
5. Run the application's read-only health checks against a separate cloned application configuration pointed only at the disposable database.
6. Record the result, elapsed time, MySQL version and any hosting limits encountered.
7. Remove the disposable database and temporary credentials only after retaining the rehearsal record.

If using phpMyAdmin, first confirm the provider's maximum upload/import size and execution limits. A large SQL file may exceed them; do not split or edit the dump ad hoc because statement boundaries, character encoding or binary values can be damaged. Use a provider-approved import method or ask the host for a supported large-database restore procedure.

The dump contains SQL schema and row data for supported InnoDB base tables. The backup service deliberately fails closed when it detects views, triggers, routines, events, generated/invisible columns, unsupported engines or configured size/table/row limits. Do not assume these objects were captured.

## 6. File restore rehearsal — isolated copy only

The file backup is a **delta backup**, not a full application archive. It contains only the original bytes for paths that the associated signed plan intended to replace or delete.

1. Prepare a disposable copy of the same application version and directory layout that existed when the backup was created. Do not use the active production directory as the rehearsal target.
2. Extract the ZIP into a new empty inspection directory, not into the application root.
3. Inspect the embedded manifest. Confirm every listed path is relative, stays within the disposable tree, and matches the expected action, byte size and SHA-256.
4. In a separate disposable application copy, restore each archived original file to its corresponding relative path. For a path marked as a deletion in the release plan, the archived file represents the pre-update file and can be copied back into the rehearsal copy.
5. Compare the restored files against the manifest and record the result.

Do not restore the ZIP directly over the live site. The backup contains no original copy for newly added paths, unchanged paths, already-absent deletion paths, user uploads or private media. Reconstructing a complete previous site also requires the matching application package, all relevant runtime data and hosting-specific configuration.

## 7. What constitutes a successful rehearsal

Record a rehearsal as successful only when all of the following are true:

- Both archive checksums match the independently recorded values.
- ZIP and gzip integrity checks pass.
- The database imports into a new empty disposable MySQL 8 database.
- The restored table inventory and selected known records match the snapshot manifest/source checks.
- The file archive manifest is readable and every archived file matches its recorded size and SHA-256.
- Restored files are tested only in an isolated application copy.
- The application can complete the agreed read-only health checks using the disposable database and isolated files.

A CI test that restores a test snapshot into a fresh MySQL database is valuable regression evidence, but it does not replace this host-specific rehearsal.

## 8. Current implementation boundary

The updater currently supports signed package verification, private upload, private extraction, read-only change preview, immutable preflight plans, private file backup, private MySQL snapshot and authenticated downloads.

It does **not** provide a production restore button, production database overwrite, live file replacement/deletion, migration execution, maintenance-mode orchestration, release activation or rollback. Do not infer that a plan in `fully_backed_up` status is permission to deploy.

Before any future live activation capability is considered, it needs a separately reviewed design for exclusive locking, maintenance mode, immediate pre-mutation revalidation, atomic/recoverable file activation, migration compatibility, database restore safety, rollback boundaries, audit records and recovery from process termination. Production restore must remain a separately authorized operation with explicit confirmation and a verified off-host backup.

## 9. Hosting and retention considerations

- PHP/web request timeouts, MySQL limits, phpMyAdmin import limits, temporary storage and cPanel quota vary by host.
- A reported free-space value is not a guarantee of account quota.
- Database snapshots are synchronous and bounded by configured table, row and source-byte ceilings.
- Keep off-host copies encrypted at rest and restrict access; apply a retention policy appropriate for personal and financial data.
- Do not store backup archives under `public_html` or any publicly served directory.
- The application backup downloads use private/no-store response headers, but the operator remains responsible for securing downloaded copies.
