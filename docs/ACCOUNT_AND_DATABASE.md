# Account and Database Foundation

## Included

- Laravel migrations for users, roles, user-role assignments, vendor profiles, stores, audit logs, categories, products, prices, images, translations, and category-specific attribute definitions.
- A matching initial MySQL installer at database/sql/INSTALL_ALL.sql for phpMyAdmin.
- Initial roles: \`buyer\`, \`vendor\`, and \`super-admin\`.
- Session-based registration, login, logout, and current-user routes.
- Public registration assigns only the buyer role.
- Vendor applications start as pending; only an administrator can approve them and grant the vendor role.
- Administrative actions are written to the audit log.

## Routes

| Method | Path | Access |
|---|---|---|
| POST | \`/register\` | Guest |
| POST | \`/login\` | Guest, rate-limited |
| POST | \`/logout\` | Authenticated |
| GET | \`/me\` | Authenticated |
| POST | \`/vendor/apply\` | Authenticated |
| GET | \`/admin\` | Super admin |
| POST | \`/admin/vendors/{vendor}/approve\` | Super admin |
| POST | \`/admin/vendors/{vendor}/reject\` | Super admin |

Browser clients must retain the session cookie and send a valid CSRF token for state-changing requests.

## Create the first administrator

Run this command over SSH/terminal on the server:

\`\`\`bash
php artisan nexora:make-admin
\`\`\`

It prompts for name, email, and a strong password. Administrator creation is intentionally not exposed through a public web form. If the hosting plan has no CLI access, arrange temporary SSH/CLI access with the hosting provider or use a trusted deployment environment; do not install a public admin-creation script.

## Apply migrations

Back up the database first, configure \`.env\`, then run:

\`\`\`bash
php artisan migrate --force
\`\`\`

Do not import the earlier planning baseline database/schema/001_core_schema.sql. Never import INSTALL_ALL.sql and then try to run the same initial migrations against a separate migrations table; the complete installer already records them as applied.

## Remaining production work

Email verification, password reset, administrator MFA, detailed permission policies, vendor identity checks, account lifecycle, and security testing are still required before public launch.
