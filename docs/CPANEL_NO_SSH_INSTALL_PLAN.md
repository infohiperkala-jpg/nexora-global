# NEXORA GLOBAL — cPanel without SSH installation plan

## Confirmed target profile

- Hosting: cPanel shared hosting, **no SSH access**.
- PHP selected by the user: **8.4**.
- Production domain selected by the user: `nokiya.ir`.
- Installation must be browser/File Manager/phpMyAdmin driven; no shell command may be mandatory.
- The release ZIP must include production Composer dependencies built before distribution. cPanel's Composer workflow normally requires SSH, so the installer must not assume Composer can run on the target account.
- PHP 8.4 is within the project's declared `php: ^8.3` range and Laravel 13's documented PHP >= 8.3 baseline. Actual compatibility still depends on required PHP extensions and the exact locked dependency set.

## Recommended deployment layout

Preferred layout, when the hosting provider allows a custom document root:

```text
/home/CPANEL_USER/
  nexora_app/                 # application source + vendor + private .env/storage; NOT web-accessible
  public_html/                # bridge files + copied public assets only
```

For the user's current layout, keep the full project in `/home/nokiya/nexora_app` and use `/home/nokiya/public_html` only for the bridge and static public assets. The repository now includes bridge templates in `deploy/cpanel/public_html/`. The bridge expects `nexora_app` as a sibling of `public_html`.

## No-SSH installation sequence

1. In cPanel, select PHP 8.4 for `nokiya.ir` and enable the required Laravel extensions, especially PDO MySQL.
2. Create a brand-new MySQL database and dedicated database user; grant privileges only to that database.
3. Upload the PHP 8.4 cPanel ZIP and extract its contents into `/home/nokiya/nexora_app`. The ZIP includes production Composer dependencies; no SSH or Composer command is required on the host.
4. In `nexora_app/deploy/cpanel/public_html/`, copy `index.php`, `install.php` and `.htaccess` into `/home/nokiya/public_html/`.
5. Copy the static public assets/directories from `nexora_app/public/` into `public_html/`, without overwriting the three bridge files. Keep `.env`, `vendor/`, Laravel source, SQL files and private storage outside `public_html`.
6. Enable SSL for `nokiya.ir` and open `https://nokiya.ir/install.php`.
7. Enter the cPanel MySQL host, database name, database user/password, site URL and first Super Admin details. The installer refuses a non-empty database, writes a private `.env`, generates a random APP_KEY, imports `database/sql/INSTALL_ALL.sql` once and creates the Super Admin.
8. Do **not** import the SQL installer manually through phpMyAdmin before running the wizard; the wizard imports it itself. Never run Laravel migrations a second time on the same freshly imported schema.
9. After the success screen, delete both `/home/nokiya/public_html/install.php` and `/home/nokiya/nexora_app/public/install.php`. Keep the private installation lock file.
10. Open `https://nokiya.ir`, sign in, and verify login, logout, HTTPS, static assets and private document access before entering real data.

If the installer reports an error after SQL import starts, do not retry against the partially populated database. Create a new empty database, investigate the reported issue and run the wizard only against the new database.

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
