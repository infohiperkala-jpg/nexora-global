# Dynamic CMS

The Super Admin content studio manages database-backed pages, translations, banners and navigation items. Pages use an allowlisted JSON block schema (heading, paragraph, image, button); stored content is escaped by Blade and is never executed as HTML, PHP, JavaScript or SQL.

## Page publishing

Pages have draft, published and archived states. A public page is available at `/pages/{slug}` only when published. Translation records are keyed by locale. The public renderer tries the active application locale and then the configured fallback locale.

## Banners and navigation

Banners are grouped by a placement key such as `home.hero`, have locale-specific text, and support draft/active/inactive states. The active `home.hero` banner is rendered on the public catalog home page. Header and footer menu links are grouped by location and can be locale-specific; published footer pages are also listed in the footer. Only trusted administrators may manage these records.

## Safe content rules

- Never render user-managed HTML with `{!! !!}`.
- URLs are restricted to local paths or HTTPS for page blocks; menu, banner image and target URLs are restricted to local paths or HTTPS.
- Banner image paths should refer to media uploaded through the protected media library or trusted HTTPS assets.
- Do not store scripts, inline event handlers, credentials or executable templates in CMS fields.
- The media library currently accepts validated raster images only; image transformations and CDN delivery remain future work.

## Shared hosting

The CMS uses ordinary Laravel requests and MySQL. It does not require Redis, Node.js or a queue worker. Take a database backup before applying migration 013.
