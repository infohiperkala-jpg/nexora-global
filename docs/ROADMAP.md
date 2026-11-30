# Delivery roadmap

The marketplace is intentionally delivered in verifiable phases. A phase is complete only when its acceptance criteria and tests pass.

## Phase 0 — Repository and design baseline
- [x] Establish project purpose and repository documentation.
- [x] Define modular-monolith boundaries and provider safety rules.
- [x] Add an initial MySQL schema baseline for core identity, localization, vendor and catalog entities.
- [ ] Select the supported PHP/Laravel release pair based on hosting constraints.
- [ ] Confirm deployment target, supported MySQL version and backup/restore process.

## Phase 1 — Application skeleton
- [ ] Create Laravel application scaffold with Composer.
- [ ] Add environment example, configuration validation and health endpoint.
- [ ] Configure code style, static analysis, automated tests and CI.
- [ ] Add authentication, account lifecycle, roles and permissions.
- [ ] Add initial Laravel migrations corresponding to the reviewed SQL baseline.

**Acceptance:** clean install succeeds from documented steps; migrations run and roll back in a disposable test database; tests and static analysis pass.

## Phase 2 — Vendor and catalog
- [ ] Vendor onboarding and verification workflow.
- [ ] Store profiles and vendor team permissions.
- [ ] Product categories, attributes, variants, media and translations.
- [ ] Product moderation and publication lifecycle.
- [ ] Inventory locations and stock movement history.

**Acceptance:** a vendor can create a store and submit a translated product for moderation; unauthorized users cannot edit it.

## Phase 3 — Pricing and discovery
- [ ] Multiple price lists and customer segments.
- [ ] B2B minimum quantities and quote requests.
- [ ] Currency display and auditable exchange-rate ingestion.
- [ ] Search, filters and product comparison.
- [ ] Tax and shipping quote interfaces.

**Acceptance:** displayed prices identify currency, source and timestamp; calculations use decimal arithmetic and tests cover rounding.

## Phase 4 — Cart, checkout and orders
- [ ] Cart and checkout orchestration.
- [ ] Immutable order and line-item snapshots.
- [ ] Order status state machine, cancellations and returns.
- [ ] Inventory reservation and release.
- [ ] Notifications through configured adapters.

**Acceptance:** checkout is transactional and duplicate submissions do not create duplicate orders or reservations.

## Phase 5 — Payments, credit and accounting
- [ ] Provider adapter contract and sandbox-only integration tests.
- [ ] Payment intents, verified webhooks, refunds and reconciliation.
- [ ] Installment schedules and credit eligibility boundaries.
- [ ] Double-entry ledger, vendor balances, fees and settlement reports.
- [ ] No provider marked connected without successful verification.

**Acceptance:** idempotency, webhook signature verification, reconciliation and ledger invariants are tested.

## Phase 6 — Logistics, messaging and internationalization
- [ ] Carrier adapters, tracking and delivery events.
- [ ] Email/SMS/messaging templates and delivery logs.
- [ ] Locale, time-zone and translation management.
- [ ] Regional tax, address and compliance configuration.

**Acceptance:** provider outages degrade safely; messages and tracking events are auditable.

## Phase 7 — Operations and launch readiness
- [ ] Security review and threat model.
- [ ] Load, performance and accessibility testing.
- [ ] Backup restoration drill and disaster recovery plan.
- [ ] Monitoring, alerting, queue operations and incident runbooks.
- [ ] Privacy, legal, tax and payment-provider review for each launch market.

**Acceptance:** documented operational sign-off. The platform is not production-ready before this phase is completed.

## Scope discipline

Do not implement fake integrations, fake balances, simulated successful payments in production, or placeholder credentials. Use explicit sandbox fixtures in automated tests only. Prioritize a small, reliable launch region and expand market-by-market.
