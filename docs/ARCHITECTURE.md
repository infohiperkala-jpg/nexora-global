# Architecture

## 1. Architectural style

Start as a **modular monolith**. Each business capability owns its application services, domain rules and persistence boundaries. Modules communicate through explicit application interfaces and domain events rather than reaching into another module's internals. This keeps deployment simple while preserving future service-extraction options.

The application will use Laravel conventions, Composer autoloading and PSR standards. The exact Laravel/PHP versions must be selected together from currently supported releases. Do not force an unsupported PHP runtime or bypass Composer platform checks.

## 2. Planned modules

| Module | Responsibility |
|---|---|
| Identity & Access | Accounts, authentication, roles, permissions, sessions, MFA |
| Localization | Languages, translations, locale preferences, time zones |
| Currency & Pricing | Currencies, exchange-rate sources, price lists, tax-aware display |
| Vendor Management | Vendor onboarding, verification, stores, memberships |
| Catalog | Categories, products, attributes, media, variants |
| Inventory | Stock locations, reservations, movements, availability |
| Search & Discovery | Search indexing, filters, recommendations |
| Cart & Checkout | Carts, checkout orchestration, shipping/tax quotes |
| Orders | Order lifecycle, line snapshots, cancellations, returns |
| Payments | Provider adapters, payment intents, refunds, reconciliation |
| Credit & Installments | Eligibility, schedules, receivables, provider integration |
| Messaging | Email/SMS/messaging adapters, templates, delivery logs |
| Logistics | Carrier adapters, labels, tracking, delivery events |
| Accounting | Double-entry ledger, journals, settlements, fees |
| Promotions | Coupons, campaigns, rules and limits |
| Reviews & Trust | Ratings, moderation, disputes, fraud signals |
| Administration | Platform configuration, audit trail, moderation and reports |
| API & Integrations | Versioned API, webhooks, partner credentials |

## 3. Marketplace models

The domain must support B2C, B2B, C2C and C2B without assuming every seller is a company. Seller type, buyer type, verification status, catalog visibility, minimum order quantities and negotiated pricing are explicit data/rules rather than hard-coded UI branches.

## 4. Core data principles

- Use internal immutable IDs; do not use email, phone or SKU as primary keys.
- Store timestamps in UTC and render them in the user's selected time zone.
- Store money as fixed-precision decimal amounts with an explicit ISO currency code; never use floating point for money.
- Preserve order-line product name, SKU, unit price, tax and discount snapshots at purchase time.
- Keep exchange-rate source, observed time and rate history.
- Use foreign keys, unique constraints and indexes for integrity.
- Use soft deletion only where business/legal retention rules allow it.
- Use append-only audit and financial records where practical.

## 5. Security and privacy

- Apply least privilege and deny-by-default authorization.
- Hash passwords using Laravel's supported password hashing.
- Protect state-changing requests against CSRF; validate and authorize every request.
- Rate-limit login, password reset, OTP, checkout and public API endpoints.
- Keep secrets in environment/secret storage, never in Git.
- Encrypt sensitive data at rest where required; minimize collection and define retention.
- Record privileged actions in an audit log.
- Use signed, timestamped webhooks with replay protection.
- Do not store payment-card PAN or CVV. Delegate card handling to compliant hosted/tokenized providers.

## 6. External provider adapters

Every external provider is an adapter behind an internal interface. Provider configuration has explicit states such as NOT_CONFIGURED, SANDBOX_READY, CONNECTED and DISABLED. A provider is not CONNECTED until valid credentials are configured and a successful sandbox/health check is recorded.

No real payment, SMS, messaging, currency or logistics connection is implied by placeholder code. Sandbox and production credentials must be separate.

## 7. Financial correctness

Payment callbacks are untrusted until signature verification. Use idempotency keys and unique provider event IDs. Reconcile provider settlements against internal orders and ledger entries. Refunds, chargebacks, fees and vendor payouts must be traceable. Never silently mutate a posted journal entry; use reversal/correction entries.

## 8. Runtime and upgrade policy

- Target actively supported PHP and Laravel releases.
- Declare the actual PHP/framework compatibility in composer.json when the application scaffold is introduced.
- Run automated tests and static analysis against the supported PHP version matrix.
- Upgrade in a dedicated branch: backup, dependency audit, automated tests, staging verification, approval, then production deployment.
- Do not use deprecated APIs when supported alternatives exist; track deprecation warnings during upgrades.

## 9. Environments and operations

Separate local, test, staging and production environments. Use migrations for schema changes, backups with restore drills, structured logs, health checks, queue monitoring and error alerting. Production debug mode must be off.
