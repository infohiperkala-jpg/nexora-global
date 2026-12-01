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

### Not implemented
- Release history UI and package apply workflow.
- Safe ZIP extraction, protected-file replacement, staged activation and rollback.
- Automated database backup, staged activation, rollback and update audit.
- Fully automated static-asset synchronization to `public_html`; current guide requires copying public asset directories from the private app's `public/` directory.
- Installer currently imports `database/sql/INSTALL_ALL.sql`; it does not run Laravel migrations a second time.

## Product requirement

NEXORA GLOBAL must be distributable as a ZIP and installable on conventional cPanel shared hosting. The administrator area must contain a dedicated **به‌روزرسانی نسخه** page for uploading and applying later version ZIP packages. The requested maximum package size is 2,000 MB.

The first-run installer and public_html bridge are implemented. The signed manifest verifier and read-only ZIP inventory inspector are implemented. Phase 049 adds a Super Admin resumable chunk-upload API and browser interface, private chunk storage, per-chunk and whole-archive SHA-256 checks, resume status, expiry metadata and final signed-archive inspection. Package extraction, backup, activation and rollback remain unimplemented.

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

Configuration is under release.upload: maximum total bytes (default 2 GiB), maximum chunk bytes (default 1 MiB), maximum chunk count (default 2,048), and session TTL (default 24 hours). These are application policy limits only. They do not prove that the PHP upload limit, POST limit, web server/proxy, temporary directory or cPanel quota permits a 2 GiB transfer. The browser flow requires HTTPS/Web Crypto, PHP ext-zip, and a configured out-of-band NEXORA_RELEASE_PUBLIC_KEY before it is enabled in the page. A verified upload is only a private staged archive: no extraction, file replacement, migrations, backup or activation is performed.

The phpMyAdmin SQL installer and Laravel migration both create release_uploads and release_upload_chunks. The release ZIP remains private and is not web-served. Expired uploading sessions are marked expired and their private staging directories/chunk rows are deleted by the bounded releases:prune-uploads Artisan command, scheduled hourly without overlap. cPanel must run Laravel's scheduler each minute through a cron entry; the host-specific PHP CLI path should be confirmed in cPanel. Example command: php /home/CPANEL_USER/nexora_app/artisan schedule:run. The cleanup command only expires sessions still in uploading state; interrupted assembling sessions require operator review.
