# NEXORA GLOBAL

A modular, international multi-vendor marketplace foundation for B2C, B2B, C2C and C2B commerce.

> **Project status:** Initial application implementation. The repository now includes a Laravel 13 application foundation, role-based access, vendor onboarding, dynamic product catalog, administrator moderation, database-backed settings, locale/currency management, CMS content studio, media library, and shared-hosting deployment files. It is not yet production-ready.

## Product vision

NEXORA GLOBAL is planned as a multilingual, multi-currency marketplace with vendor storefronts, product catalogs, flexible product attributes and price lists, order management, payment-provider integrations, logistics integrations, accounting, and administrative controls.

## Technology direction

- Backend: PHP 8.3+ with Laravel 13, Composer and PSR standards.
- Database: MySQL 8.x (administrable through phpMyAdmin).
- Frontend: server-rendered Blade interfaces; no Node.js build step is required for the initial shared-hosting release.
- Architecture: modular monolith first, with explicit domain boundaries and the option to extract services later.
- Shared hosting: file sessions/cache, synchronous queue, Apache rewrite rules, and public product image uploads protected against PHP execution.
- Compatibility: never bypass framework PHP constraints. Upgrade PHP/framework in a separate tested change.

## Repository map

- docs/ARCHITECTURE.md — system boundaries, modules, security and integration principles.
- docs/ROADMAP.md — phased delivery plan and acceptance criteria.
- docs/PROJECT_CHECKPOINT.md — latest verified development checkpoint and resume instructions.
- docs/CPANEL_INSTALLER_AND_UPDATER.md — implemented first-run installer/bridge status and remaining version-updater specification.
- docs/CPANEL_NO_SSH_INSTALL_PLAN.md — tailored deployment plan for cPanel without SSH, PHP 8.4 and `nokiya.ir`.
- docs/SHARED_HOSTING_INSTALLATION.md — cPanel/DirectAdmin deployment guide.
- docs/ACCOUNT_AND_DATABASE.md — account roles, migrations and first administrator provisioning.
- docs/CATALOG_MODULE.md — dynamic product catalog and category-defined attributes.
- docs/DYNAMIC_PLATFORM_CONFIGURATION.md — database-backed platform settings and safe configuration boundaries.
- docs/LOCALE_AND_CURRENCY.md — active locales, language switching, enabled currencies and manual-rate boundaries.
- docs/DYNAMIC_CMS.md — database-managed pages, banners and navigation.
- docs/DYNAMIC_WORKFLOW_ENGINE.md — administrator-defined workflow statuses, transitions and runtime history.
- docs/STOREFRONT.md — public homepage, CMS navigation, banners and catalog display.
- database/migrations/ — versioned Laravel schema migrations.
- database/sql/INSTALL_ALL.sql — complete initial MySQL schema for phpMyAdmin; import only into an empty database.
- database/schema/001_core_schema.sql — earlier planning baseline only; do not import alongside the complete installer or Laravel migrations.

## Installation overview

The steps below describe a source deployment and assume Composer/CLI access; they are **not** a ready-to-use no-SSH installer. For cPanel accounts without SSH, use the dedicated [no-SSH PHP 8.4 installation plan](docs/CPANEL_NO_SSH_INSTALL_PLAN.md). A prebuilt production ZIP, browser installer and secure version updater are still required before that route is production-installable.

For CLI-capable hosts, confirm PHP 8.3+, required Laravel extensions, MySQL 8.x and HTTPS; install locked production dependencies; configure a private environment file; create the schema using exactly one supported method; provision the first administrator through a trusted CLI session; and point the document root to `public/`.

Read the full shared-hosting installation guide before deploying.

## Dynamic catalog

Categories, product prices, stock, images and product moderation are database-driven. Super admins can define category-specific fields (text, number, single-choice, multiple-choice and boolean). Seller forms render and validate those fields automatically; adding a field does not require changing PHP or adding a database column.

See docs/CATALOG_MODULE.md.

## Important integration rules

- No payment, SMS, messaging, currency-rate or shipping provider is considered connected until credentials and a successful sandbox/health check are configured.
- Never store card numbers or CVV. Use hosted/tokenized payment flows from compliant providers.
- Financial operations must be auditable, idempotent where appropriate, and represented with immutable ledger entries.
- Secrets, production data and personal data must not be committed to this repository.
- Production schema changes should use reviewed Laravel migrations; the phpMyAdmin installer is only for a new initial database.

## Delivery approach

Build and verify one bounded phase at a time. Do not treat this repository as production-ready until security review, automated tests, MySQL/hosting validation, operational configuration and provider certification are complete.

## Dynamic internationalization

- Super Admin can manage active locales and currencies at `/admin/locales-currencies`.
- Product and category translation records are stored separately; new languages are not auto-translated.
- Currency exchange reference rates are explicitly manual until a real provider is configured.
- See `docs/LOCALE_AND_CURRENCY.md`.

## Dynamic content studio

- Super Admin manages pages, translations, banner placements and navigation at `/admin/content-studio`.
- Public published pages render at `/pages/{slug}` using allowlisted structured content blocks; HTML/scripts are not executed.
- See `docs/DYNAMIC_CMS.md`.

## Media library

- Super Admin media library: `/admin/media`.
- Uploads accept JPG, PNG, WebP and GIF images (up to 5 MB each, 12 per request); executable formats and SVG are rejected.
- Vendor product uploads support up to eight images per product.
- See `docs/MEDIA_LIBRARY.md` for hosting requirements and current limitations.


## Public storefront

- The homepage at `/` now renders active CMS hero banners, dynamic header/footer menus, active root categories and recently published products.
- The searchable and filterable catalog remains available at `/products`.
- Homepage product visibility follows the same published-product rules as the catalog; inactive currencies and unapproved listings are not exposed.
- See `docs/STOREFRONT.md` for current behavior and limitations.


## Catalog experience

- Catalog and product detail pages use the shared responsive storefront layout and locale-aware CMS navigation.
- Search includes current-locale translated product names and short descriptions.
- Category-defined filters support validated single-choice, multi-choice, text, number and boolean values.
- Price filtering and price sorting require an explicit active currency; cross-currency comparison is not performed.
- Product detail pages show the primary image first, remaining gallery images, active-currency prices, seller details, stock status and specifications.
- See `docs/CATALOG_MODULE.md` for current behavior and remaining work.

 
## Cart and order foundation

- Authenticated customers can manage persistent, currency-specific carts at `/cart` and view orders at `/account/orders`.
- Checkout revalidates catalog state and prices, records immutable line snapshots, uses a database transaction and reserves tracked inventory.
- Unpaid pending orders can be cancelled by their owner to release reserved stock. Payment, shipping, tax and automatic expiry are not connected in this phase.
- See `docs/CART_AND_ORDERS.md` for workflow, constraints and remaining production requirements.

 
## Payments and accounting foundation

- Payment attempts and verified webhook processing are modeled behind a provider contract; no real provider is enabled by default.
- Successful provider-confirmed payments post a balanced two-entry ledger journal (processor clearing / customer order liability).
- See `docs/PAYMENTS_AND_LEDGER.md`, `docs/REFUND_PROCESSING.md` and `docs/REFUND_ACCOUNTING.md`. Provider credentials and drivers remain unconfigured until certified.


## Vendor finance foundation

- Seller Center finance page: `/vendor/finance`; balances are calculated from vendor-dimension ledger entries, not editable wallet fields.
- Administrators manage the platform commission rate and vendor-specific overrides at `/admin/finance`.
- Withdrawal requests are balance-checked, reserved on approval and recorded as balanced ledger transfers. Recording a payout requires an external reference; the application does not send money.
- Vendor earnings are not yet generated because verified fulfillment and settlement posting remain future work. New sellers therefore have no withdrawable balance until genuine payable ledger entries exist.
- See `docs/VENDOR_FINANCE.md` for exact behavior and limitations.


## Vendor fulfillment and delivery settlement

- Verified payment success opens one fulfillment per store in the order.
- Sellers manage their own shipment details at `/vendor/fulfillments`; customers can see tracking details on the order page.
- Administrators review evidence and confirm delivery at `/admin/fulfillments`.
- Confirmed delivery posts a balanced journal: customer order liability debit, vendor net payable credit and platform commission revenue credit.
- Seller balances are therefore generated from confirmed delivered order lines, not fabricated or manually edited.
- Shipping and tax allocation, carrier integrations, buyer proof-of-delivery, refunds and automated payouts remain future work.
- See `docs/VENDOR_FULFILLMENT_AND_SETTLEMENT.md`.


## Dynamic workflow designer

- Super Admin configures workflow definitions at `/admin/workflows`, including entity type, custom status codes/labels/colors/order, initial and terminal states, allowed transitions, optional role gates and required notes.
- Runtime instances and append-only transition logs are stored in MySQL; repeated workflow starts are idempotent.
- The optional `order_lifecycle` adapter mirrors checkout, verified payment, buyer cancellation and final delivery only through explicitly configured matching statuses/transitions.
- The `vendor_fulfillment_lifecycle` adapter tracks each store's fulfillment independently through opening, seller shipment and administrator-confirmed delivery. The underlying order/payment/fulfillment services remain authoritative; workflow transitions cannot mark an order paid, confirm delivery or release vendor funds.
- The `order_return_lifecycle` adapter mirrors buyer submission, administrator review, returned-item receipt and refund-pending states after commit. It never issues a refund or posts reversal journals.
- Vendor workflow adapters and customer-facing workflow history remain future work.
- See `docs/DYNAMIC_WORKFLOW_ENGINE.md`, `docs/FULFILLMENT_WORKFLOW_ADAPTER.md` and `docs/RETURN_WORKFLOW_ADAPTER.md`.


## Returns and refund workflow

- Buyers can request returns for delivered order lines within the database-configured return window.
- Administrators review requests, confirm returned-item receipt and move eligible cases to refund pending.
- Refund attempts and refund webhook events are now modeled separately, with provider-side idempotency, exact decimal amount checks and matching of refund/payment references. No refund provider is registered by default.
- Verified refund events remain `verified_pending_accounting` until an administrator posts a balanced settlement-aware reversal journal. The journal reverses commission, recovers outstanding vendor payable or creates a vendor recovery receivable if the seller was already paid.
- See `docs/REFUND_PROCESSING.md` and `docs/REFUND_ACCOUNTING.md` for provider and accounting controls.
- The optional `order_return_lifecycle` workflow mirrors configured request/review/receipt/refund-pending states only. A refund is not complete until a future provider-verified refund and balanced reversal journal exist.
- See `docs/RETURNS_AND_REFUNDS.md` and `docs/RETURN_WORKFLOW_ADAPTER.md`.



## Native accounting engine

- NEXORA GLOBAL owns its accounting engine and does not require, install or connect to third-party accounting software.
- The first native module adds a hierarchical chart of accounts, fiscal years, accounting periods, journal headers and multi-currency journal lines with historical exchange-rate snapshots.
- Journal posting is controlled by a dedicated service; only balanced base-currency journals in open periods may be posted. Draft and posted states are distinct.
- See `docs/NATIVE_ACCOUNTING_CORE.md`. Super Admin can manage the chart of accounts, create fiscal years with monthly periods and enter multi-line draft journals at `/admin/accounting`; automatic FX conversion, approval routing and full financial reports are subsequent modules.


## Native general ledger

- The account-level general ledger is available at `/admin/accounting/general-ledger` from the accounting dashboard.
- It reports opening balances, posted debit/credit activity, original transaction currency, stored base-currency snapshots, exchange rate and exact running balance with optional date filters.
- Draft journals are excluded. The report uses decimal-string arithmetic and does not convert ledger amounts to floating point.
- Party-based subsidiary ledgers, financial statements, approval/period closing and large-ledger pagination remain future work.


## Digital archive and customer 360

NEXORA includes a private digital archive for registration documents, customer records, orders, payment attempts, return requests, vendor registration, withdrawals and accounting journals. The admin can file documents into customer folders, search the archive, and attach evidence to financial vouchers. Files are stored on the private local disk under `storage/app/private`, never served as public uploads. Customers can access only documents explicitly shared with them and linked to their own records.

The admin Customer 360 directory/profile consolidates existing order, payment, return, vendor, withdrawal, operational ledger and document history. Customer and vendor party dimensions on journal lines support account-level subsidiary ledger reports. The internal support ticket center includes customer conversations, administrator replies/internal notes, status tracking and private ticket attachments. Loan/credit/installment modules are not implemented yet.

Module styles are isolated in separate files under `public/css/admin/`; remaining legacy module styles will be extracted incrementally. See [Digital archive and customer 360](docs/DIGITAL_ARCHIVE_AND_CUSTOMER_360.md).


See [Support tickets](docs/SUPPORT_TICKETS.md) for the ticket workflow and its current boundaries.


## Native credit and installments

- Super Admin configures credit products and maps each product to loan receivable, cash/bank and interest-income accounts.
- Customers submit credit applications and evidence; approval creates a contract and exact installment schedule but does not disburse funds.
- Actual disbursements and installment receipts remain pending until manually verified against bank evidence; verification posts balanced native accounting journals.
- See [docs/CREDIT_AND_INSTALLMENTS.md](docs/CREDIT_AND_INSTALLMENTS.md) for calculation method, accounting entries and limitations.


See [supplier statement reconciliation](docs/SUPPLIER_STATEMENT_RECONCILIATION.md). [CSV import format](docs/SUPPLIER_STATEMENT_CSV_IMPORT.md).

- [cPanel bridge and no-SSH installation guide](deploy/cpanel/README.md).
