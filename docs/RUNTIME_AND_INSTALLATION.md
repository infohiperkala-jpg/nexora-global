# Runtime and Installation

## Framework baseline

The application baseline targets Laravel 13 and PHP 8.3 or newer within the supported range declared by Laravel. The Composer manifest intentionally declares `php: ^8.3` and `laravel/framework: ^13.0`; it does not permit unsupported runtimes to install silently.

Before selecting production hosting, verify the host supports:
- A currently security-supported PHP 8.x release accepted by Laravel 13.
- Required PHP extensions: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer, and XML.
- MySQL 8.x with InnoDB and utf8mb4.
- Composer 2 and HTTPS.

If the eventual host only supports PHP 8.2, do not force-install this baseline. Reassess the framework/runtime combination before changing the Composer constraints.

## Local setup

1. Install a supported PHP runtime, required extensions, Composer 2, and MySQL.
2. Clone the repository and run `composer install`.
3. Copy `.env.example` to `.env`.
4. Create an empty database and set its connection values in `.env`.
5. Run `php artisan key:generate`.
6. Run `php artisan about` and `composer test`.
7. After reviewing the schema and taking a backup, choose one initial database setup method: import `database/sql/INSTALL_ALL.sql` through phpMyAdmin, or run `php artisan migrate --force` through CLI. Do not do both on the same empty database.

## Production safety

- Set `APP_ENV=production` and `APP_DEBUG=false`.
- Keep `.env`, credentials, private keys, and payment secrets out of Git.
- Point the web server document root to `public/`; never expose the repository root.
- Enable HTTPS, least-privilege database credentials, backups, monitoring, and rate limiting.
- Do not enable a payment, SMS, exchange-rate, or shipping integration until its provider, credentials, contract, and sandbox tests are verified.
- PHP upgrades require a backup, dependency compatibility checks, automated tests, and an explicit deployment approval.

GitHub Actions currently validates Composer installation, PHP syntax, SQLite and MySQL 8 migrations, the phpMyAdmin SQL installer, route registration, Blade compilation, and PHPUnit feature tests. These automated checks pass on the validated commit; they do not mean the application has been installed on a real shared-hosting account or approved for production. A real host deployment and security review are still outstanding.
