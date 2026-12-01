# NEXORA GLOBAL — Phase 058 backup-pair verification specification

Status: design specification. No production restore, file activation or database mutation is authorized by this phase.

## 1. Objective

Add an explicit, immutable verification record proving that the file backup and database backup for one release preflight plan were independently re-read and verified together. A plan being marked `fully_backed_up` is not, by itself, proof that the two archives remain intact at a later time.

## 2. Required invariants

- Both backup records must reference the exact same `release_update_plan_id`.
- Both records must belong to the same creator as the plan.
- Both backup records must be in `verified` state and use their exact expected private storage paths.
- Files must be regular files, not symlinks; canonical resolved paths must remain beneath the configured private local storage root.
- Recompute archive SHA-256 and exact byte length from disk for both archives. Compare using constant-time hash comparison.
- For the file ZIP, rerun ZIP integrity checks and verify the embedded backup manifest against the database record: backup UUID, plan UUID, release ID/version, entry inventory, entry count, sizes and per-file hashes. Reject duplicate/case-colliding paths, traversal, symlinks and special entries.
- For the database GZIP, stream-decompress to EOF, recompute the uncompressed SQL SHA-256 and byte count, and compare them with the stored record and manifest. Reject malformed/truncated streams.
- Verify manifest identity fields, table count/row count, archive/content hashes and cross-reference the file backup archive hash recorded in the database manifest.
- Re-read and hash both archives immediately before persisting the result; if either changed during verification, fail closed.
- Do not copy, extract, execute, import, restore, replace, delete or otherwise mutate live application files or database contents.
- Never include `.env`, credentials, private keys or hosting secrets in a combined export.

## 3. Immutable verification record

Create a dedicated table/model for backup-pair verification records. Store:

- random UUID;
- plan ID and creator ID;
- file backup ID and database backup ID;
- plan UUID, release ID and release version snapshots;
- file archive SHA-256 and byte length;
- database archive SHA-256 and byte length;
- database content SHA-256 and byte length;
- canonical verification-payload SHA-256;
- verifier version;
- status (`verified` only on full success; failed attempts should be logged separately without creating a verified record);
- verified actor and timestamp.

Use unique constraints to prevent multiple successful verification records for the same plan and to prevent a record from pairing backup rows from different plans. The verification payload must use deterministic canonical JSON (recursively sorted object keys, list order preserved, UTF-8, unescaped slashes/unicode) before hashing.

A verified record is immutable. If either source backup is replaced, marked invalid, or no longer matches its recorded digest, the verification must no longer be considered current. Prefer a fresh plan and fresh backups over editing an old verification record.

## 4. Authorization and endpoint

- Super Admin only, within the existing updater route group.
- Creator ownership must be checked for the plan and both backup rows.
- Apply a strict per-user throttle.
- Use a database transaction and row locks for plan/backup metadata; do not hold a long database transaction open while hashing large archives. Capture immutable IDs and expected metadata, hash files, then re-lock and confirm metadata has not changed before inserting the verification record.
- Return only identifiers, status, timestamps, digest summaries and explicit `live_files_changed: false` / `database_restored: false`.
- Do not expose absolute filesystem paths or raw SQL contents.

## 5. UI behavior

Show a “Verify backup pair” control only when both backups exist. Show a verified state only after the server confirms the persisted verification record. Display both archive digests and the verification timestamp. A browser/localStorage flag is never proof of verification.

The download buttons remain independent. Verification must not trigger download, extraction, restore or activation.

## 6. Failure behavior

Fail closed and return a conflict response if any of these are true:

- plan expired, stale, not fully backed up, or ownership mismatch;
- either backup row is absent, belongs to another plan/creator, or is not verified;
- missing, symlinked, non-regular, out-of-private-root or changed archive;
- byte length or SHA-256 mismatch;
- ZIP/GZIP integrity failure;
- embedded manifest identity/inventory mismatch;
- unsupported ZIP entry type, duplicate/case-colliding path or traversal;
- database manifest does not reference the exact file-backup digest;
- backup metadata changes between the initial read and final locked recheck.

Do not silently repair, regenerate or overwrite either backup.

## 7. Test acceptance criteria

- valid same-plan file/database pair creates exactly one immutable verification record;
- repeated verification is idempotent and returns the existing current record after rechecking both files;
- cross-plan and cross-creator pairing is rejected;
- missing file, symlink, path escape, wrong byte count and altered archive hash are rejected;
- malformed/truncated ZIP and GZIP are rejected;
- changed ZIP entry, extra/missing entry, traversal, symlink/special entry and manifest mismatch are rejected;
- database content hash/size mismatch and wrong file-backup digest cross-reference are rejected;
- metadata race between initial read and final lock is rejected;
- failed verification creates no successful record;
- authorization, throttling, UI state and phpMyAdmin SQL installer parity are tested;
- test asserts active application files and database rows are unchanged.

Run PHP 8.3 application CI, MySQL 8 migration/import checks, the MySQL backup integration suite, and PHP 8.4 cPanel package CI before calling this phase verified.

## 8. Explicit non-goals

This phase does not implement a combined downloadable archive, remote object storage, production database restore, live file replacement/deletion, migration execution, maintenance mode, activation or rollback. Off-host encrypted retention remains an operator responsibility.
