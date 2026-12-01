# NEXORA GLOBAL — cPanel first-run installer

## Scope and status

The release includes a browser-based first-run installer at `public/install.php`. It targets PHP 8.4 and a brand-new, empty MySQL database. The application source and `vendor/` must remain outside the public web root.

This installer is a first-run bootstrap, not a general-purpose migration tool or the version updater.

## Required hosting layout

Preferred: set the domain document root to `/home/CPANEL_USER/nexora_app/public`. The `.env`, `vendor/`, SQL schema, application source and private storage then remain outside the public document root.

Open `https://YOUR-DOMAIN/install.php` only after SSL is enabled. Enter the MySQL host, database name, database user/password, site URL and the first Super Admin details. Use a newly-created empty database. The installer checks PHP 8.3+, required extensions and an empty schema, imports `database/sql/INSTALL_ALL.sql`, creates a random APP_KEY, writes `.env` in the private application root, creates the Super Admin and records `storage/app/nexora-installed.lock`.

After success, immediately delete `public/install.php` in cPanel File Manager. Keep the lock file. Never share the administrator password or database credentials.

## Important failure recovery

MySQL schema imports contain DDL and are not reliably transactional. If an import fails part-way, do not repeatedly submit the form against the partially-created database. Create a fresh empty database, remove the incomplete private `.env` only after confirming the failed installation is abandoned, and retry with the new database. Do not drop a database containing real data.

## Public-root restriction

This installer assumes the domain document root points to the application's `public` directory. Do not copy the whole application into `public_html`, and do not point the web root at the application root. If the provider will not allow a custom document root, a separately tested public bridge must be prepared for that exact cPanel/Apache configuration before go-live.

## Remaining production checks

- Confirm PHP 8.4 PDO MySQL and required extensions in cPanel.
- Test a clean install on the target MySQL version and Apache configuration.
- Verify file permissions, private document storage, HTTPS cookies, login/logout, backups and recovery.
- Remove `public/install.php` after setup.
- The Super Admin version updater and 2,000 MB chunked upload are separate features and are not included in this installer.
