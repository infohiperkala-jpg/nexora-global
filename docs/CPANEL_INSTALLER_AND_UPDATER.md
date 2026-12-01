# cPanel installer and version updater — implementation specification

## Current implementation status

### Implemented
- `public/install.php`: HTTPS-gated first-run wizard for a new empty MySQL database, required-extension/PHP checks, random APP_KEY, private `.env`, phpMyAdmin SQL import, first Super Admin creation and private installation lock.
- `deploy/cpanel/public_html/install.php`: public_html installer bridge to the sibling private `nexora_app` directory.
- `deploy/cpanel/public_html/index.php`: Laravel request bridge.
- `deploy/cpanel/public_html/.htaccess`: no-index, dotfile blocking and Laravel rewrite rules.
- `deploy/cpanel/README.md`: no-SSH cPanel copy/install instructions.
- The PHP 8.4 package workflow includes production Composer dependencies and the bridge templates.

### Implemented
- Super Admin version diagnostics and private release intake page at `/admin/version-updates`, showing the installed `VERSION`, PHP runtime/SAPI, PHP upload and POST limits, execution/memory limits, visible filesystem space, storage writability, extension presence and configured chunk/total ceilings.
- Diagnostics explicitly disclose that web-server/proxy request limits and cPanel account quota are not measurable from PHP, and do not claim 2,000 MB upload support.
- Resumable private chunk upload with 1 MiB default chunks, resume/status, idempotent retry, per-chunk and whole-archive SHA-256, signed manifest/ZIP inspection, session expiry and scheduled cleanup command.
- Phase 050: scheduled recovery of interrupted assembly sessions, protected by a per-upload lock and full SHA-256/signature revalidation.
- Phase 051: Super Admin extraction into an isolated private staging directory, with per-file size/hash verification and atomic staging-directory rename.

### Not implemented
- Release history UI and package apply workflow.
- Allowlisted copying from private staging into the live application, staged activation and rollback.
- Production restore, production database overwrite, migration execution, maintenance-mode orchestration and rollback.
- Fully automated static-asset synchronization to `public_html`; current guide requires copying public asset directories from the private app's `public/` directory.
- Installer currently imports `database/sql/INSTALL_ALL.sql`; it does not run Laravel migrations a second time.

## Product requirement

NEXORA GLOBAL must be distributable as a ZIP and installable on conventional cPanel shared hosting. The administrator area must contain a dedicated **به‌روزرسانی نسخه** page for uploading and applying later version ZIP packages. The requested maximum package size is 2,000 MB.

The first-run installer and public_html bridge are implemented. The signed manifest verifier and read-only ZIP inventory inspector are implemented. Phases 049–051 add resumable private chunk upload, interrupted-assembly recovery and isolated private extraction. Phases 052–054 add a read-only live-file preview and immutable, expiring preflight plans. Phases 055–056 add a verified private delta file backup, a MySQL 8 logical database snapshot linked to the same plan, CI restore rehearsal into a fresh empty database, and authenticated creator-scoped downloads. See `docs/BACKUP_RESTORE_RUNBOOK.md` for safe off-host verification and isolated restore rehearsal. Live file replacement, deletion, production restore, migration execution, activation and rollback remain unimplemented.

## Release format

Each release package must contain a signed or checksum-verifiable manifest with:
- semantic version (for example `1.2.0`);
- release identifier and date;
- minimum/maximum supported PHP and application compatibility;
- required extensions;
- ordered migration/release notes;
- file inventory with SHA-256 checksums;
- explicit protected paths and permitted update paths.

The package must reject unknown manifest versions, duplicate paths, absolute paths, parent traversal, symlinks and entries that target protected paths. Verify archive contents before extraction.

## First-time cPanel installation

A guided installer should:
1. Verify PHP version, required extensions, writable private runtime directories, disk space and HTTPS.
2. Collect database host/name/user/password and test connectivity without logging credentials.
3. Install schema using exactly one supported method (Laravel migrations or the generated phpMyAdmin SQL installer); do not import both.
4. Generate a cryptographically random APP_KEY and write environment configuration outside the public web root.
5. Create the first Super Admin with a securely hashed password.
6. Configure the public document root to the application's `public/` directory, or provide a safe cPanel-specific public-folder bridge with explicit path configuration.
7. Create an installation lock and disable/remove installer entry points after success.
8. Show a post-install checklist and require deletion of temporary archives.

No public unauthenticated route may remain capable of creating an administrator after installation.

## Administrator version updater

The updater must be restricted to Super Admin and provide:
- current installed version and release history;
- upload of a version ZIP, package verification and compatibility preview;
- staged extraction in private storage, never directly into the live application tree;
- backup preflight and database backup instructions/automation where host permissions allow;
- maintenance lock, exclusive update lock and an auditable update log;
- reviewed migration execution and post-update health checks;
- atomic or recoverable file activation where the filesystem permits;
- failure handling that leaves the previous code active where possible;
- explicit status when database rollback is not safe or automatic.

Never overwrite `.env`, `storage/app/private`, user uploads, private archive documents, host-specific configuration, or arbitrary runtime data. Uploaded packages are untrusted input. Never run arbitrary PHP scripts merely because they appear in a ZIP.

## 2,000 MB upload requirement

The interface may advertise a maximum of 2,000 MB only when it also reports effective server limits. PHP upload limits, POST body limits, reverse-proxy/web-server limits, execution time, temporary directory capacity, disk quota and memory constraints are controlled by the hosting provider and cannot be raised by application code alone.

Use resumable chunk uploads with per-chunk authentication, size bounds, sequence validation, final SHA-256 verification, expiration and cleanup. Store chunks outside public web paths. For hosts that cannot accept browser uploads at this size, document cPanel File Manager or FTP/SFTP upload to a private staging directory followed by an authenticated verification/apply action.

## Shared-hosting packaging

Provide a release ZIP with a clear directory layout and an installation guide for both:
- preferred private application directory plus public document root pointing to `public/`;
- cPanel `public_html` bridge where changing document root is unavailable.

Do not require Docker, Redis, Node.js, a daemon or a continuously running queue worker. Composer/SSH availability must be detected; if absent, distribute a prebuilt dependency directory compatible with the target PHP version and extensions.

## Acceptance tests

- installer blocks unsupported PHP/extensions and unsafe public paths;
- DB credentials are validated and never leaked;
- installer lock prevents a second install;
- only authorized Super Admin can upload/apply updates;
- package path traversal, symlink, ZIP bomb, checksum mismatch and incompatible-version packages are rejected;
- protected files and user data remain untouched;
- chunked uploads reject missing, duplicate, reordered or oversized chunks and verify final hash;
- concurrent updates are blocked;
- failed preflight leaves the live release unchanged;
- every attempted/successful update is recorded;
- effective PHP/web-server upload limits are displayed honestly.

## Signed release manifest — schema version 1

The verifier foundation is implemented in `App\\Services\\Releases\\ReleaseManifestVerifier`; its JSON Schema is `releases/manifest.schema.json`. A package manifest requires `schema_version`, `product`, `release_id`, semantic `version`, ISO-8601 `released_at`, `minimum_php` (optional `maximum_php`), `required_extensions`, a non-empty `files` inventory (`path`, lowercase SHA-256, byte `size`), and a detached `signature`.

The signature algorithm is RSA-SHA256 over canonical JSON of the complete manifest with the `signature` member removed. Canonicalization recursively sorts object keys, preserves list order, and encodes JSON without escaped slashes or Unicode. The trusted PEM public key is configured out-of-band as `NEXORA_RELEASE_PUBLIC_KEY`; a key inside the archive is never trusted. If no key is configured, verification fails closed. The verifier rejects incompatible PHP versions, missing extensions, duplicate paths, traversal, absolute paths, backslashes, and protected paths including `.env` variants, `storage/`, `public/uploads/`, `vendor/`, `config/`, `bootstrap/cache/`, host `.htaccess`/`.user.ini`, SQL installer output and cPanel deployment templates. The configured key is also required to be an RSA public key.

Phase 048 adds `App\\Services\\Releases\\ReleaseArchiveInspector`. It opens a private regular ZIP read-only, verifies the embedded signed root `manifest.json`, requires the archive file set to match the signed inventory, rejects extra/missing/case-colliding paths, traversal, symlinks/special files, encrypted or unsupported compression entries, excessive entry/expanded sizes and high compression ratios, and streams each file through SHA-256 without extracting it. `ext-zip` is required for this inspector and it fails closed if unavailable. Configurable conservative limits live under `release.archive`. It does not yet stage packages, extract files, or activate releases. The existing `releases/manifest.json` remains an unsigned development checkpoint and is intentionally not accepted by this verifier.


## Phase 049 — private resumable release uploads

The Super Admin version page now exposes a chunked ZIP upload flow. The browser sends multipart POST requests (rather than multipart PUT, which PHP may not parse as an uploaded file) using a configurable default chunk size of 1 MiB. The user supplies the expected SHA-256 digest of the complete ZIP from the trusted release artifact metadata; the browser calculates a separate SHA-256 for each chunk using Web Crypto and never reads the entire large file into memory.

The server creates a UUID upload session with an expiry, validates total size/chunk count/individual chunk length and digest, stores chunks on Laravel's private local disk at storage/app/private/release-staging, and makes identical chunk retries idempotent while rejecting conflicting retries. The status endpoint returns received chunk indexes so the browser can resume after refresh or disconnection when the same file and whole-file digest are selected again. Session actions are restricted to the Super Admin who created the session. On completion, the server concatenates chunks in index order, verifies the declared total size and whole-file SHA-256, then calls the signed archive inspector. Successful verification stores the assembled ZIP privately and removes individual chunk files. Failed verification marks the session rejected and removes the assembled file; unfinished chunks remain until the session is aborted or cleaned.

Configuration is under release.upload: maximum total bytes (default 2 GiB), maximum chunk bytes (default 1 MiB), maximum chunk count (default 2,048), and session TTL (default 24 hours). These are application policy limits only. They do not prove that the PHP upload limit, POST limit, web server/proxy, temporary directory or cPanel quota permits a 2 GiB transfer. The browser flow requires HTTPS/Web Crypto, PHP ext-zip, and a configured out-of-band NEXORA_RELEASE_PUBLIC_KEY before it is enabled in the page. A verified upload is a private staged archive. Phase 051 adds optional extraction into a separate private staging directory only; it does not copy files into the live application, run migrations, back up the database, or activate a release.

The phpMyAdmin SQL installer and Laravel migration both create release_uploads and release_upload_chunks. The release ZIP remains private and is not web-served. Expired uploading sessions are marked expired and their private staging directories/chunk rows are deleted by the bounded releases:prune-uploads Artisan command, scheduled hourly without overlap. cPanel must run Laravel's scheduler each minute through a cron entry; the host-specific PHP CLI path should be confirmed in cPanel. Example command: php /home/CPANEL_USER/nexora_app/artisan schedule:run. The cleanup command only expires sessions still in uploading state. Phase 050 adds the bounded `releases:recover-assemblies` command every ten minutes with a 15-minute inactivity threshold. Live assembly and recovery share a per-upload file lock, so active long-running assemblies are skipped. A stale complete archive is rechecked against its whole-file SHA-256 and signed ZIP inventory before it is marked verified; missing, truncated or invalid archives are rejected and their private temporary files are removed.


## Phase 051 — isolated private extraction

A Super Admin may now extract a previously verified release using the version-updates page. The extractor rechecks the whole archive SHA-256, re-runs the signed ZIP inspector, and requires the embedded manifest to match the previously verified manifest. It streams each inventory file into a fresh private temporary tree under `storage/app/private/release-staging/{upload_uuid}/extracting`, rechecks exact byte size and SHA-256 while writing, rejects symlinked paths, and uses private file/directory permissions. Once all files pass, the temporary directory is atomically renamed to `extracted`; extraction metadata is stored in `release_uploads` and mirrored by migration 050 and the phpMyAdmin SQL installer.

Repeated extraction verifies the existing staged tree against the signed inventory, including file hashes and unexpected files/directories. If the private tree has been modified, the service fails closed rather than treating it as valid. An interrupted temporary tree is removed on retry.

This is not a live updater. The extracted tree remains outside the application and public document root. No uploaded code is executed; no live files are overwritten; no maintenance mode, database backup, migrations, release activation, release history or rollback is provided. Web-request execution-time and hosting disk-quota limits still apply.


## Phase 052 — read-only live-file change preview

After a verified package has been extracted into private staging, a Super Admin can request a paginated, read-only comparison with the current Laravel application tree. The preview rechecks the original archive SHA-256 and signed ZIP manifest, verifies the staged inventory and every staged file's size/hash, and rejects unexpected staged files, symlinks, special entries, unsafe target parents or targets outside the resolved application root.

Each manifest file is classified as **add**, **replace** or **unchanged** by comparing the live target's existence, byte size and SHA-256. The preview includes current and release hashes, summary counts, a timestamp and pagination. An optional `deletions` array in the same signed manifest may explicitly list relative file paths to remove in a future activation. Every deletion path is checked for traversal, protected locations, duplicates, case collisions and file/directory conflicts. Only those explicitly signed paths appear as `delete` or `delete_missing`; no deletion is performed. If the field is absent, the release requests no deletions.

The preview is deliberately not a deployment plan that can be applied later: it is a point-in-time comparison and does not lock or reserve live files. It writes no files and changes no database rows. It does not create backups, replace files, run migrations, enter maintenance mode, activate a release or provide rollback. Any future live updater must revalidate all targets immediately before mutation and implement backup/restore and staged activation as separate reviewed capabilities.


## Phase 053 — explicit signed deletions (CI verified)

Release manifest schema version 1 now supports an optional `deletions` array of relative file paths. It is included in the RSA-SHA256 signed canonical manifest, so changing a deletion list invalidates the signature. An absent field means an empty deletion list. The verifier rejects traversal, protected locations, duplicate and case-colliding paths, `manifest.json`, nested file/deletion conflicts, overlong paths and inventories exceeding configured archive-entry limits.

The read-only preview reports existing deletion targets as `delete` and already-absent targets as `delete_missing`. These are informational operations only: the preview never removes files, and omitted release files never imply deletion. PHP 8.3/MySQL 8/phpMyAdmin CI passed (142 tests / 719 assertions, run `46717428258`). The PHP 8.4 cPanel package passed the same test suite (run `46717428603`, artifact `15525891007`, 7,528,053 bytes, artifact SHA-256 `1f3928a7349abf9f15d4fbe9f410c0d7f01e875b19`, expires 2026-12-15).

Live deletion, file replacement, database backup, migration execution, activation and rollback remain disabled.


## Phase 054 — immutable release preflight plans (CI pending)

After a verified package has been privately extracted and previewed, a Super Admin can create a persisted preflight plan. It stores the creator, release ID/version, canonical manifest SHA-256, complete operation-preview SHA-256, summary, full JSON operation snapshot and a configurable expiry (`NEXORA_RELEASE_PLAN_TTL_MINUTES`, default 30 minutes). The updater interface creates the plan and immediately requests revalidation.

Revalidation re-inspects the original private signed archive, rebuilds the preview against current live files, and compares both manifest and preview hashes. The plan transitions from `prepared` to `ready` only if both still match; otherwise it becomes `stale`. Expired plans become `expired`. Revalidation is serialized with a database row lock and is limited to the plan creator. The plan snapshot is informational and is not modified during revalidation.

A `ready` plan is not authorization to apply a release. It does not back up or change any live file, run database migrations, enable maintenance mode, activate a version or provide rollback. No live updater has been deployed or enabled.

## Phase 055 — verified private file backup (CI verified)

A freshly revalidated plan can now create a private ZIP backup under the local private storage disk (storage/app/private/release-backups). The archive contains only current files classified as replace or explicitly signed delete; files marked add, unchanged or delete_missing are not copied. A backup manifest records each path, action, size, SHA-256, mode and modification time. The service rechecks every planned operation before and after creating the archive, reopens the ZIP, verifies its exact entry count, each file hash/size, the manifest and the complete archive SHA-256. A successful backup is stored in the database and moves its plan to backed_up; retries return the same verified backup if its stored checksum still matches.

The configured backup ceilings are NEXORA_RELEASE_BACKUP_MAX_TOTAL_BYTES (default 2 GiB) and NEXORA_RELEASE_BACKUP_MAX_FILES (default 10,000). A conservative free-space check is also performed, but cPanel disk quotas may be lower than the host's reported free space. This backup is file-only: it does not include MySQL, user uploads, secrets outside the signed file inventory or external provider state. It is not a complete rollback point. No live file is modified, and restore/activation/migration/rollback remain disabled.

Verification: PHP 8.3 CI, SQLite migration/test suite (149 tests / 757 assertions), MySQL 8 migrations and phpMyAdmin SQL import passed in run `46720653210`. PHP 8.4 cPanel package build and test suite passed in run `46720653546`; artifact `15526318125`, 7,538,821 bytes, SHA-256 `438b22760f100bbd6fc8e3f235020b338a882b4402021df8d927902a544748f4`, expires 2026-12-15.


## Phase 056 — consistent private MySQL database snapshot (CI verified)

After the private file backup is verified, a Super Admin can create a logical MySQL database snapshot. It streams table definitions and rows to a gzip SQL dump in the private storage disk (storage/app/private/release-database-backups). The export requires a MySQL connection, PDO MySQL, REPEATABLE READ isolation and InnoDB tables. It fails closed if views, triggers, stored routines or events exist. Binary/blob/bit values are emitted as hexadecimal literals; other values are quoted through PDO. Configured table, row and source-byte limits apply.

The gzip file is reopened and fully decompressed to verify its content SHA-256 and byte count; the compressed file receives a separate SHA-256. A successful database snapshot transitions the plan from backed_up to fully_backed_up. Retries return the same backup when its stored archive hash still matches.

This is a logical database dump, not a physical backup or a restore test. It excludes user-uploaded files, private media storage, hosting configuration and external provider state. Automatic restore, restore rehearsal, activation, migrations and rollback are not available.

Verification: PHP 8.3 CI and MySQL 8 migrations/phpMyAdmin SQL import passed; the dedicated MySQL backup integration test passed (1 test / 14 assertions) in run 46722417817. The PHP 8.4 cPanel package suite passed (150 tests / 757 assertions, one MySQL-only skip) in run 46722327259; artifact 15526899786, 7,547,056 bytes, SHA-256 abca6ac91deb438080a5398f7da41bc6dc9d676b0f5c6961685678a39d800f02, expires 2026-12-15.


## Phase 056 — MySQL snapshot and off-host download (CI verified)

After a verified private file backup, a Super Admin can create a private MySQL 8 logical snapshot. The exporter requires InnoDB tables and REPEATABLE READ, streams table rows through PDO into gzip, records the table/row inventory, and verifies both the compressed archive SHA-256 and decompressed SQL content SHA-256. It fails closed if views, triggers, routines, events, unsupported storage engines, generated/invisible columns or configured limits are encountered. The generated SQL is intended to be restored into a new, empty database after review; it is not an automatic production restore.

The version-updater page provides authenticated downloads for both the file archive and database snapshot. Each download is limited to the creator of the associated preflight plan, rate-limited, and rechecks the private path, exact byte count and SHA-256 before streaming. Download both files to a separate trusted location before considering the backup off-host. Backups retained only on the same cPanel account do not protect against account or hosting-storage loss.

The database archive includes application database base tables only. It excludes user-uploaded/private media files, hosting configuration, secrets outside the database and external provider state. CI performs a restore rehearsal against a fresh temporary MySQL database; operators must still rehearse restoration in their own hosting environment. No live file replacement, production migration, activation or rollback is performed by this phase.

Verification: PHP 8.3 CI completed with 154 tests / 770 assertions (1 skipped), MySQL 8 migrations, phpMyAdmin SQL import and a MySQL restore rehearsal (1 test / 16 assertions), run `46724914624`. The PHP 8.4 cPanel package build passed in run `46724914681`; artifact `15527349379`, 7,552,077 bytes, SHA-256 `eb8a9569f2f6cf32e4c2de9e542e3bd38abf9150933c27a1979e968f46f95fe6`, expires 2026-12-15.


## Phase 056 — verified backup pair and off-host handling

A fully backed-up preflight plan has both a verified private delta file backup and a verified MySQL 8 logical snapshot. The database export requires REPEATABLE READ and InnoDB base tables, rejects unsupported schema objects/columns and configured limit violations, and records compressed and decompressed SHA-256 values. The download endpoints are creator-scoped, rate-limited and revalidate the private file path, byte count and archive hash before streaming. CI restores the SQL snapshot into a new empty MySQL database; this is a CI rehearsal, not proof of restore capability on a particular cPanel host.

The two archives must be downloaded off-host and independently checksum-verified. They do not form a complete hosting-account backup: user uploads/private media, hosting configuration, secrets outside the database and external provider state are excluded. The file ZIP is a delta containing only existing files marked replace or explicitly signed delete. Follow `docs/BACKUP_RESTORE_RUNBOOK.md` for the isolated rehearsal procedure. A `fully_backed_up` plan is not authorization to apply a release.
