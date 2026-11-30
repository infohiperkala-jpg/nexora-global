# Dynamic CMS

The Super Admin content studio manages database-backed pages, translations, banners and navigation items. Pages use an allowlisted JSON block schema (heading, paragraph, image, button); stored content is escaped by Blade and is never executed as HTML, PHP, JavaScript or SQL.

## Page publishing

Pages have draft, published and archived states. A public page is available at `/pages/{slug}` only when published. Translation records are keyed by locale. The public renderer tries the active application locale and then the configured fallback locale.

## Banners and navigation

Banners are grouped by a placement key such as `home.hero`, have locale-specific text, and support draft/active/inactive states. Menu links are grouped by location (header/footer) and can be locale-specific. Only trusted administrators may manage these records.

## Safe content rules

- Never render user-managed HTML with `{!! !!}`.
- URLs are restricted to local paths or HTTPS for page blocks; menu URLs are validated as local/http/https.
- Banner image paths should refer to approved uploaded media or trusted HTTPS assets.
- Do not store scripts, inline event handlers, credentials or executable templates in CMS fields.
- Add an explicit upload validation and image-processing policy before enabling arbitrary file uploads.

## Shared hosting

The CMS uses ordinary Laravel requests and MySQL. It does not require Redis, Node.js or a queue worker. Take a database backup before applying migration 013.
