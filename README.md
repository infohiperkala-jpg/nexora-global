# NEXORA GLOBAL

A modular, international multi-vendor marketplace foundation for B2C, B2B, C2C and C2B commerce.

> **Project status:** Foundation / Phase 0. This repository contains planning and the first database baseline. It is not yet a production-ready marketplace.

## Product vision

NEXORA GLOBAL is planned as a multilingual, multi-currency marketplace with vendor storefronts, product catalogs, flexible price lists, order management, payment-provider integrations, logistics integrations, accounting, and administrative controls.

## Technology direction

- Backend: PHP with Laravel, using Composer and PSR standards.
- Database: MySQL (administrable through phpMyAdmin).
- Frontend: server-rendered, accessible interfaces initially; API-ready boundaries for future clients.
- Architecture: modular monolith first, with explicit domain boundaries and the option to extract services later.
- Compatibility: target actively supported PHP and Laravel releases. Runtime compatibility is governed by the selected framework release and its Composer constraints; never bypass those constraints. Upgrade PHP/framework in a separate tested change.

## Repository map

- `docs/ARCHITECTURE.md` — system boundaries, modules, security and integration principles.
- `docs/ROADMAP.md` — phased delivery plan and acceptance criteria.
- `database/schema/001_core_schema.sql` — initial MySQL schema baseline for core identity, localization, catalog and vendor data.

## Local setup (planned application phase)

1. Install a currently supported PHP release that satisfies the selected Laravel version.
2. Install Composer and MySQL.
3. Create a database and import the SQL baseline using phpMyAdmin or the MySQL CLI.
4. Copy `.env.example` to `.env` once the application scaffold is added; never commit real secrets.
5. Install dependencies with `composer install` after the Laravel application scaffold and lockfile are introduced.

## Important integration rules

- No payment, SMS, messaging, currency-rate or shipping provider is considered connected until credentials and a successful sandbox/health check are configured.
- Never store card numbers or CVV. Use hosted/tokenized payment flows from compliant providers.
- Financial operations must be auditable, idempotent where appropriate, and represented with immutable ledger entries.
- Secrets, production data and personal data must not be committed to this repository.
- SQL files are versioned schema baselines; production changes should use reviewed Laravel migrations.

## Delivery approach

Build and verify one bounded phase at a time. See [the roadmap](docs/ROADMAP.md). Do not treat this repository as production-ready until security review, automated tests, operational configuration and provider certification are complete.
