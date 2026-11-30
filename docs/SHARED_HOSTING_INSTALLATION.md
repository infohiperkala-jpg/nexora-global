# Shared Hosting Installation Guide

NEXORA GLOBAL is being kept compatible with conventional PHP/MySQL shared hosting. No Docker, Redis, Node.js build step, or continuously running worker is required for the initial application.

## Hosting checklist

Confirm with the hosting provider before purchase:
- PHP 8.3+ supported by the selected Laravel 13 dependency baseline.
- Required PHP extensions enabled: Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer, XML.
- MySQL 8.x (InnoDB, utf8mb4).
- HTTPS/SSL, writable storage and bootstrap/cache directories.
- Composer 2 or SSH access is strongly preferred.
- Ability to set the website document root to the project's \`public\` directory is preferred.

## Recommended directory layout

Keep application source code outside the public web directory whenever the hosting plan allows it:

\`\`\`text
/home/ACCOUNT/
  nexora_app/       # repository contents, .env, vendor, app, bootstrap...
  public_html/      # only the contents of nexora_app/public
\`\`\`

If the control panel supports changing the domain document root, point it directly to \`/home/ACCOUNT/nexora_app/public\`. This is the cleanest option.

If the host requires \`public_html\`, upload the contents of the Laravel \`public/\` directory there. Update the two bootstrap paths in \`public_html/index.php\` to point to the private application directory, for example:

\`\`\`php
if (file_exists($maintenance = __DIR__.'/../nexora_app/storage/framework/maintenance.php')) {
    require $maintenance;
}
require __DIR__.'/../nexora_app/vendor/autoload.php';
$app = require_once __DIR__.'/../nexora_app/bootstrap/app.php';
\`\`\`

Use the actual account path shown by the host. Never put \`.env\`, \`vendor/\`, \`app/\`, or the full repository inside a publicly accessible directory.

## Installation steps

1. Create a MySQL database and a dedicated database user in cPanel/DirectAdmin.
2. Upload the application source into a private directory.
3. Install dependencies using \`composer install --no-dev --optimize-autoloader\` with the host's supported PHP CLI. If SSH/Composer is unavailable, build the vendor directory on a compatible build machine and upload it; match the host PHP version and required extensions.
4. Copy \`.env.example\` to \`.env\` and fill in the database credentials, production URL, and mail settings.
5. Set \`APP_ENV=production\`, \`APP_DEBUG=false\`, and a strong unique \`APP_KEY\`. Generate the key with \`php artisan key:generate\` if CLI is available.
6. Ensure \`storage/\` and \`bootstrap/cache/\` are writable by the PHP process. Do not make the entire project world-writable.
7. Run \`php artisan migrate --force\` after taking a database backup.
8. Create the first administrator using the CLI command documented in the account setup guide. Do not make a public web-based admin installer.
9. Visit the site's HTTPS URL and verify the health route, login, and admin access.
10. Remove temporary archives and deployment files from public directories.

## Shared-hosting defaults

- File-based sessions and cache are the defaults; Redis and database-backed session tables are not required.
- The initial product does not depend on queue workers or scheduled daemons.
- For scheduled tasks, use the hosting control panel's cron feature only when a later feature requires it.
- Email should use the host's authenticated SMTP settings.
- Product images are validated and stored in `public/uploads/products`; a storage symlink is not required. Keep this folder writable by PHP and retain its `.htaccess` protection.
- Product image upload limits are 4 MB per file and up to eight images per product; confirm the host's `upload_max_filesize` and `post_max_size` settings.

## Important limitations

Some low-cost hosts disable required PHP extensions, CLI access, Composer, cron, or custom document roots. Such a host may not be suitable even if it advertises PHP support. Do not weaken security to work around these restrictions.

This guide documents the intended deployment approach; no live hosting account has been configured or tested yet.
