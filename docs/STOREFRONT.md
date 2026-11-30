# Public storefront

The public homepage is served by `StorefrontController` at `/`. The searchable catalog remains available at `/products`.

## Dynamic content sources

- Header and footer navigation are read from active CMS menu items. Items may be global (no locale) or assigned to the current locale. Root items and one child level are displayed.
- The homepage hero reads active CMS banners from the `home.hero` placement and respects optional start/end timestamps. Banner copy uses the current locale and falls back to the configured application fallback locale.
- Homepage categories include active root categories and their active direct children.
- Recently published products use the same `Product::published()` scope as the catalog: active status, public visibility and a publication timestamp not later than the current time. Draft, pending and private products are not exposed.
- Only prices in currently active currencies are shown. Prices in different currencies are displayed with their currency codes and are not converted or compared.
- Published CMS pages marked `show_in_footer` are linked in the footer when a current-locale or fallback translation exists.
- Layout direction is selected from the active locale for RTL languages (fa, ar, he, ur) and LTR otherwise.

## Administration

Manage banners, menus and pages at `/admin/content-studio`; manage active locales and currencies at `/admin/locales-currencies`. Menu locations used by the default storefront are `header` and `footer`; the homepage hero placement is `home.hero`.

## Current boundaries

- This release renders one homepage hero placement and one nested menu level; it does not yet provide a drag-and-drop page builder or arbitrary widget zones.
- Banner images use an existing public image path. Uploading or selecting a banner directly from the central media library is a follow-up integration.
- Currency display is informational; no automatic FX conversion is performed.
- Text labels in the starter storefront are currently English-first, with a small RTL-aware navigation label. Full translation of interface strings should be moved into managed language resources as the localization phase expands.
- The storefront has not been validated against a live shared-hosting account or production database. Run the project checks and perform a deployment smoke test before public launch.
