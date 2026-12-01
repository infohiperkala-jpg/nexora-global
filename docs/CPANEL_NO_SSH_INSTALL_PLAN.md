# NEXORA GLOBAL — cPanel without SSH installation plan

## Confirmed target profile

- Hosting: cPanel shared hosting, **no SSH access**.
- PHP selected by the user: **8.4**.
- Production domain: not selected yet.
- Installation must be browser/File Manager/phpMyAdmin driven; no shell command may be mandatory.
- The release ZIP must include production Composer dependencies built before distribution. cPanel's Composer workflow normally requires SSH, so the installer must not assume Composer can run on the target account.
- PHP 8.4 is within the project's declared `php: ^8.3` range and Laravel 13's documented PHP >= 8.3 baseline. Actual compatibility still depends on required PHP extensions and the exact locked dependency set.

## Recommended deployment layout

Preferred layout, when the hosting provider allows a custom document root:

```text
/home/CPANEL_USER/
  nexora_app/                 # application source + vendor; NOT web-accessible
  nexora_private/             # .env, private files, backups, update staging
  public_html/                # only public web entry point/assets, or empty
```

Set the chosen domain's document root to `nexora_app/public` if cPanel permits it. Keep `.env`, `vendor/`, application source, backups, private archive documents and update ZIPs outside the public document root.

Fallback when cPanel cannot change the document root: use a deliberately minimal public bridge in the domain's document root that forwards requests to the private application's `public/index.php`, with explicit path configuration and deny rules for dotfiles, archives, source files and storage. This fallback must be security-tested for the target Apache/cPanel configuration before release; do not simply upload the whole Laravel project into `public_html`.

## No-SSH installation sequence

1. Confirm the domain or create a temporary subdomain in cPanel. Do not bind the production installation to an unknown document root.
2. In MultiPHP Manager, select PHP 8.4 for that domain. Verify the required Laravel extensions are enabled: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer and XML. Verify the PDO MySQL driver is available.
3. In cPanel, create a new MySQL database and a dedicated database user; grant only the required privileges on that database. Keep credentials private.
4. Upload the official release ZIP using File Manager and extract it into the private application directory. The package must contain `vendor/`, optimized autoload files and a release manifest. No Composer command is run on the hosting account.
5. Import `database/sql/INSTALL_ALL.sql` into the new, empty database using phpMyAdmin **once only**. Never import both the complete SQL installer and the Laravel migrations into the same database. The release installer must verify the schema/migration registry before continuing.
6. Open the protected first-run setup page over HTTPS. It verifies PHP version/extensions, database connectivity, schema version, private writable paths, disk space and public/private path separation.
7. The setup wizard writes the production environment file outside the public document root, generates a cryptographically random application key, validates the configured URL, and creates the first Super Admin with a securely hashed password. Credentials must never be logged or echoed.
8. The wizard writes a one-time installation lock, disables all setup routes, and displays a post-install security checklist. Delete the uploaded release archive and any temporary setup material.
9. Verify HTTPS, login, logout, session cookies, storage permissions, private document access controls, mail configuration and database backup/restore before inviting real users.

## Release packaging requirements

- Build the ZIP in CI/release automation on a controlled build runner; include production-only Composer dependencies from the lock file and exclude tests, development dependencies, Git metadata, CI files, local environment files and secrets.
- Run PHP 8.4 lint/tests and the existing MySQL migration + phpMyAdmin SQL import checks before creating a release artifact.
- Include a manifest with semantic version, build ID, supported PHP range, required extensions, schema/migration version, file list and SHA-256 checksums. Sign releases when a signing-key workflow is available.
- Publish a separate checksum file and installation guide. Never use a moving `main.zip` source archive as a production release.
- The package must be reproducible and tested by installing it into a fresh empty MySQL database using the no-SSH path.

## Version updater requirements for this host

- Super Admin only; require recent password confirmation for applying an update.
- Use small authenticated upload chunks (for example 8–16 MiB, configurable after measuring host limits), stored outside the public web root. Chunking makes each HTTP request fit under PHP/web-server request limits; it does not override account disk quotas or server-side limits.
- Validate total package size, chunk order, duplicate chunks, expiry, archive paths, symlinks, file count, expanded size, compression ratio, manifest version and every checksum before extraction.
- Stage and inspect the release privately; never extract directly over the live application.
- Never overwrite `.env`, private storage, user uploads, private archive documents, host configuration or unknown runtime files.
- Take/verify a backup before applying. Use a single update lock, maintenance mode, an append-only audit log and a health check. If safe atomic activation is not possible on the host, require a maintenance window and retain the prior code release for recovery.
- Run only reviewed, version-controlled migration steps. Do not execute arbitrary PHP or shell scripts found inside an uploaded ZIP.
- Advertise **2,000 MB maximum only if** the UI verifies available disk space and reports host limits. The application cannot increase `upload_max_filesize`, `post_max_size`, proxy limits, execution time or disk quota. If the host's limits prevent browser chunking, provide File Manager/FTP-to-private-staging followed by authenticated package verification.

## Go-live blockers

The project is **not yet ready for production installation on this host**. The following deliverables must be implemented and verified before supplying an install-ready ZIP:

- [ ] PHP 8.4 release build with production `vendor/` dependencies.
- [ ] First-run installer and secure one-time lock.
- [ ] No-SSH phpMyAdmin schema bootstrap and schema-version verification.
- [ ] Secure public document-root bridge fallback, if required by the provider.
- [ ] First Super Admin creation and setup-route lockout.
- [ ] Super Admin version updater with staged, verified package handling.
- [ ] Chunked upload and host-limit diagnostics; 2,000 MB effective ceiling must not be promised without host support.
- [ ] Fresh-account cPanel-style installation test and backup/restore drill.

## Information still needed from the hosting provider

Before choosing the final public layout, obtain:
- Whether cPanel allows changing the domain document root to a folder other than `public_html`.
- Whether PHP 8.4 has the required extensions and PDO MySQL enabled.
- PHP `upload_max_filesize`, `post_max_size`, `max_execution_time`, `memory_limit`, and the account's available disk quota.
- MySQL server version and whether phpMyAdmin import is enabled for the account.
