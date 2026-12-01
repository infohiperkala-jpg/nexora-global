# cPanel installer and version updater — implementation specification

## Product requirement

NEXORA GLOBAL must be distributable as a ZIP and installable on conventional cPanel shared hosting. The administrator area must contain a dedicated **به‌روزرسانی نسخه** page for uploading and applying later version ZIP packages. The requested maximum package size is 2,000 MB.

This document is a security and implementation contract, not a claim that the installer/updater is already implemented.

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
