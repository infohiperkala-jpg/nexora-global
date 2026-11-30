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
6. Run `php artisan about` and `php artisan test`.
7. Apply migrations only after reviewing them and taking a database backup.

## Production safety

- Set `APP_ENV=production` and `APP_DEBUG=false`.
- Keep `.env`, credentials, private keys, and payment secrets out of Git.
- Point the web server document root to `public/`; never expose the repository root.
- Enable HTTPS, least-privilege database credentials, backups, monitoring, and rate limiting.
- Do not enable a payment, SMS, exchange-rate, or shipping integration until its provider, credentials, contract, and sandbox tests are verified.
- PHP upgrades require a backup, dependency compatibility checks, automated tests, and an explicit deployment approval.

This repository stage is a source-code scaffold. It has not yet been installed with Composer, run against MySQL, or deployed to a host.
