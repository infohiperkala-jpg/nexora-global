# Storefront browser smoke test

The `Storefront browser smoke test` workflow boots the Laravel app against a fresh SQLite database and opens the homepage in Chromium at desktop (1440px) and mobile (390px) widths.

It checks:
- successful homepage response;
- presence of the hero and featured-product layout;
- horizontal overflow at both viewport sizes;
- uncaught browser JavaScript errors.

The workflow uploads `storefront-desktop.png` and `storefront-mobile.png` as the `nexora-storefront-browser-preview` artifact. This is a structural smoke test, not a pixel-diff comparison against the supplied design references.
