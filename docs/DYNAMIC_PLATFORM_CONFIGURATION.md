# Dynamic platform configuration

## Goal

Business-facing configuration belongs in MySQL rather than hard-coded PHP constants. The first implementation adds an authenticated Super Admin screen at `/admin/settings` and the `platform_settings` table.

## Supported values

- `string`: plain text
- `integer`: validated integer
- `boolean`: true/false
- `json`: valid JSON decoded to native PHP values

Every setting has a stable key and a group. New settings are private by default. Updates and creation are written to the administrative audit log.

## Security boundary

This table is for non-secret operational/business configuration only. Do not store passwords, API tokens, payment credentials, private keys, SMTP passwords or webhook signing secrets in it. Those remain in environment variables or a dedicated secret manager supplied by the host/provider. Do not make settings public unless a future explicit public-settings allowlist is implemented.

Never interpret setting values as PHP, Blade, SQL, shell commands or arbitrary class names. A dynamic setting is data, not executable code.

## Shared-hosting operation

No worker, Redis, Node.js or external configuration service is required. The feature uses ordinary Laravel requests and MySQL. Take a database backup before migrations and updates.

## Next dynamic modules

1. Locale and currency configuration with translation records.
2. Storefront pages, navigation and banners managed from the admin panel.
3. Configurable shipping/payment methods backed by explicit provider adapters and truthful connection states.
4. Workflow/status definitions with guarded transitions, not arbitrary status strings.
5. Feature flags with server-side authorization and safe defaults.
