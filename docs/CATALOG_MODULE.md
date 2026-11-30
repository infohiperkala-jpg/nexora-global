# Dynamic Product Catalog Module

## Current scope

The catalog is database-driven and includes:

- Nested, administrator-managed categories with activation state and sort order.
- Vendor-owned products scoped to the vendor's active store.
- Product types (physical, digital, service) and conditions (new, used, refurbished).
- Flexible product attributes stored as JSON key/value data.
- Administrator-defined per-category field schemas (text, number, single choice, multiple choice, boolean), including required/visible/filterable flags and option lists.
- Seller product forms automatically render the fields defined for the selected category; submitted values are validated against that schema.
- Up to ten distinct ISO currency prices per product, with decimal precision.
- Stock quantity and inventory tracking.
- Product image uploads (JPG, PNG, WebP; up to eight images, 4 MB each).
- Product and category translation tables with locale-aware display fallback.
- Public catalog search by product name, SKU, short description and current-locale translated name/short description.
- Nested category filtering, currency-specific price ranges and deterministic price/date sorting.
- Public attribute filters generated from the selected category's filterable field definitions; values are validated against the live category schema, including multi-select values with OR matching.
- Responsive product cards and product detail layout using the shared storefront shell.
- Product detail image gallery, seller/location summary, inventory indicator, product specifications and active-currency price rows.
- Seller edits return the product to moderation.
- New products remain pending until an administrator approves them.
- Administrator approval/rejection actions are written to the audit log.

## Main routes

| Route | Access | Purpose |
|---|---|---|
| `/` | Public | Dynamic homepage |
| `/products` | Public | Searchable and filterable product catalog |
| `/products/{product-id}` | Public | Public product detail |
| `/vendor/products` | Approved vendor | Seller product list |
| `/vendor/products/create` | Approved vendor | Add product |
| `/vendor/products/{product}/edit` | Product owner | Edit product |
| `/admin/categories` | Super admin | Manage categories |
| `/admin/categories/{category}/attributes` | Super admin | Define dynamic category-specific fields |
| `/admin/products` | Super admin | Review product submissions |

## Product status lifecycle

`pending_review` → `active` after administrator approval.

A rejected product remains unavailable publicly. Editing an existing product sends it back to `pending_review`. Public product queries use the `Product::published()` scope or an equivalent explicit check: active status, public visibility and a publication timestamp not later than the current time.

## Pricing rules

Prices are separate rows keyed by product and currency. The catalog requires a selected active currency for min/max price filtering or price sorting. Amounts in different currencies are never compared or presented as converted equivalents. Active currencies only are loaded on public pages. No exchange-rate conversion is implied.

## Shared-hosting image storage

Product images are stored below `public/uploads/products`, so a public storage symlink is not required. The directory includes an Apache rule that denies PHP-family script execution and directory listing. Keep the upload directory writable by PHP, but do not grant world-writable permissions.

The host's PHP upload limits must allow at least 4 MB per file and the configured maximum number of files. The application validates MIME/type and size server-side. The detail page uses the first image as the main image and shows the remaining images as thumbnails; image reordering and interactive thumbnail switching remain future work.

## Dynamic data model

Product-specific specifications are held in a JSON object, not hard-coded columns. Category-specific field definitions are managed separately in `category_attribute_definitions`, so an administrator can add a field to a category without altering PHP or running a new migration.

Prices are separate rows keyed by product and currency. Exchange-rate sources and conversion rules belong to a separate, explicitly configured currency module.

## Before production

- Apply migrations to a new or backed-up database.
- Configure PHP upload limits and writable upload directories.
- Complete translation editing for all storefront interface strings.
- Add image replacement/reordering, thumbnail switching and image processing.
- Add product policy checks, moderation notes and automated tests.
- Run the full application on the exact shared-host PHP/MySQL environment.

This module is committed source code, not a claim that the application has already been installed or runtime-tested.
