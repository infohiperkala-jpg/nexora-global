# Dynamic Product Catalog Module

## Current scope

The first catalog iteration is database-driven and includes:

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
- Public catalog search by name/SKU/short description, nested category, currency-specific price range, and sorting.
- Public attribute filters are generated from each selected category's filterable field definitions; select, multiselect, text, number, and boolean values are checked against the live category schema.
- Seller edits return the product to moderation.
- New products remain pending until an administrator approves them.
- Administrator approval/rejection actions are written to the audit log.

## Main routes

| Route | Access | Purpose |
|---|---|---|
| \`/\` and \`/products\` | Public | Product catalog |
| \`/products/{product-id}\` | Public | Product detail |
| \`/vendor/products\` | Approved vendor | Seller product list |
| \`/vendor/products/create\` | Approved vendor | Add product |
| \`/vendor/products/{product}/edit\` | Product owner | Edit product |
| \`/admin/categories\` | Super admin | Manage categories |
| \`/admin/categories/{category}/attributes\` | Super admin | Define dynamic category-specific fields |
| \`/admin/products\` | Super admin | Review product submissions |

## Product status lifecycle

\`pending_review\` → \`active\` after administrator approval.

A rejected product remains unavailable publicly. Editing an existing product sends it back to \`pending_review\`. A later moderation enhancement will include a visible rejection reason and a dedicated resubmission state.

## Shared-hosting image storage

Product images are stored below \`public/uploads/products\`, so a public storage symlink is not required. The directory includes an Apache rule that denies PHP-family script execution and directory listing. Keep the upload directory writable by PHP, but do not grant world-writable permissions.

The host's PHP upload limits must allow at least 4 MB per file and the configured maximum number of files. The application validates MIME/type and size server-side.

## Dynamic data model

Product-specific specifications are held in a JSON object, not hard-coded columns. Category-specific field definitions are managed separately in `category_attribute_definitions`, so an administrator can add a field to a category without altering PHP or running a new migration. Example:

\`\`\`json
{
  "color": "Graphite",
  "material": "Aluminium",
  "warranty_months": 24,
  "connectivity": ["Wi-Fi", "Bluetooth"]
}
\`\`\`

Prices are separate rows keyed by product and currency. Do not treat different currency amounts as converted equivalents. Exchange-rate sources and conversion rules belong to a separate, explicitly configured currency module.

## Before production

- Apply migrations to a new or backed-up database.
- Configure PHP upload limits and writable upload directories.
- Add a currency registry and validation against enabled currencies.
- Add full translation editing UI and locale management.
- Add image replacement/reordering and image processing.
- Add product policy checks, moderation notes, and automated tests.
- Run the full application on the exact shared-host PHP/MySQL environment.

This module is committed source code, not a claim that the application has already been installed or runtime-tested.
