# Delivery roadmap

The marketplace is intentionally delivered in verifiable phases. A phase is complete only when its acceptance criteria and tests pass.

Status: [x] implemented and CI-checked; [~] partial foundation; [ ] not implemented.

## Phase 0 — Repository and design baseline
- [x] Establish project purpose and repository documentation.
- [x] Define modular-monolith boundaries and provider safety rules.
- [x] Add MySQL 8 schema installer for phpMyAdmin and matching Laravel migrations.
- [x] Select Laravel 13 with PHP 8.3+ as the current supported baseline.
- [~] Confirm production host, exact PHP/MySQL patch versions, and backup/restore process.

## Phase 1 — Application skeleton
- [x] Create Laravel application scaffold with Composer.
- [x] Add environment example, application configuration and health endpoint.
- [x] Configure PHP lint, Composer validation, route checks, Blade compilation, PHPUnit feature tests and CI.
- [~] Add authentication, account roles and vendor onboarding; email verification, password recovery, MFA and granular permission policies remain outstanding.
- [x] Add Laravel migrations and a phpMyAdmin installer for the current initial schema.

**Acceptance:** automated CI validates PHP, SQLite, MySQL 8 migrations, the phpMyAdmin SQL installer, route registration, Blade compilation and feature tests. A real shared-hosting installation and backup restoration drill are still outstanding.

## Phase 2 — Vendor and catalog
- [x] Vendor application, administrator approval and initial store provisioning.
- [~] Store profiles; vendor teams and delegated staff permissions remain outstanding.
- [x] Dynamic product categories, per-category attribute definitions, multi-currency prices, image uploads and translation data structures.
- [x] Product moderation and publication lifecycle.
- [~] Append-only inventory movement ledger and product variants. Multi-warehouse locations, per-warehouse stock allocation, two-step dispatch/receipt transfers and a separate warehouse movement ledger are implemented. Checkout now reserves order quantities across available warehouse locations, buyer cancellation releases those reservations, and seller shipment consumes the reserved warehouse stock with an auditable movement. Multi-line transfer editing after draft creation, supplier records, approved purchase orders and controlled partial/final goods receipts into warehouses are implemented. Warehouse-level weighted-average valuation now snapshots supplier currency, base currency and purchase FX rate, with immutable receipt valuation layers; supplier invoicing, AP aging/payment, opening stock valuation and automated reservation expiry remain outstanding. Goods receipt now posts a balanced Inventory/GRNI journal when the store mapping and open fiscal period are configured.

**Acceptance:** the initial seller product workflow and administrator moderation are implemented. Translated product editing, option-combination generation, opening stock valuation and production security testing remain outstanding.

## Phase 3 — Pricing and discovery
- [~] Multiple active currencies and up to ten currency prices per product; customer-segment price lists and negotiated price rules remain outstanding.
- [~] Currency display and administrator-maintained manual reference rates; verified automated exchange-rate ingestion is not connected.
- [~] Public search, nested category filters, category-defined attribute filters and price sorting; product comparison is not implemented.
- [ ] B2B minimum quantities, quote requests, tax and shipping quote interfaces.

**Acceptance:** price values are stored as decimals and each price retains its currency code. Currency conversion, source/timestamp provenance for automated rates, and rounding tests remain future work.

## Phase 4 — Cart, checkout and orders
- [~] Authenticated currency-specific cart and transactional checkout foundation; guest carts and full address/shipping workflow remain outstanding.
- [~] Immutable order and line-item snapshots with currency and seller references.
- [~] Pending-payment/cancelled transitions, status history, per-store vendor fulfillment, seller shipment tracking and administrator-confirmed delivery.
- [~] Buyer return requests, delivery/quantity eligibility, administrator review and refund-pending state; verified provider refunds, ledger reversals and dispute/chargeback handling remain outstanding.
- [~] Tracked inventory decrement at order placement and buyer cancellation release are now backed by an append-only, actor-attributed stock movement ledger; automatic reservation expiry remains outstanding.
- [ ] Notifications through configured adapters.

**Acceptance:** checkout is transactional and duplicate submissions do not create duplicate orders or reservations.

## Phase 5 — Payments, credit and accounting
- [~] Provider adapter contract, payment attempts, verified-webhook boundary and unconnected-by-default registry; real provider adapters and sandbox tests remain outstanding.
- [~] Payment attempts, webhook event idempotency and balanced collection journal foundation; refund attempts and verified webhook boundary are modeled, while provider adapters, settlement-aware reversal journals and reconciliation remain outstanding.
- [~] Return-request lifecycle with no premature refund status or ledger posting; provider-verified refund execution and balanced reversal accounting remain outstanding.
- [ ] Installment schedules and credit eligibility boundaries.
- [~] Initial double-entry clearing/liability accounts and payment posting. Native chart of accounts, fiscal periods, immutable journals, ledger reporting, trial balance, guarded period closing, bank statement matching and initial financial statements (trial balance, income statement, balance sheet) are implemented. Controlled year-end closing journal to retained earnings and next-year opening balance carry-forward are now implemented. Mapped direct cash-flow reporting now classifies operating, investing, financing, excluded and unclassified movements and reconciles them to the ledger cash change. Bank statement imports, audited cash-equivalent policy, indirect-method reporting, and automated FX sourcing remain outstanding. Native chart of accounts, fiscal years/monthly periods, immutable posted journals, general/subsidiary ledger reporting, trial balance and guarded period/year closing are implemented. Bank accounts can now be linked to ledger asset accounts; CSV/OFX statement imports are audited, duplicate-safe and matched to posted journal lines with exact currency/date/amount checks. Exact one-to-one posted-line suggestions (with ambiguous matches left for manual selection) and exact posted-ledger versus statement ending-balance verification now guard reconciliation completion. Automated bank fees, approval workflow, multi-currency translation and live provider feeds remain outstanding. Native chart of accounts, fiscal years/monthly periods, immutable posted journals, general/subsidiary ledger reporting and trial balance are implemented; guarded period/year closing with draft-journal checks and actor/timestamp records is now added. Bank reconciliation, recurring journals, opening/closing balance workflows and automated FX sourcing remain outstanding.
- [~] Commission rules, vendor-dimension ledger entries, delivery-triggered seller earnings/commission accrual, ledger-derived balances and withdrawal request/approval/manual payout journals; refunds, fees, automated provider payouts and reconciliation remain outstanding.
- [x] No provider marked connected without successful verification.

**Acceptance:** payment idempotency and webhook/ledger foundations are covered by CI. Vendor withdrawal and commission override tests are included; automated delivery settlement is implemented and covered by feature tests; full reconciliation and real-provider certification remain outstanding.

## Phase 6 — Logistics, messaging and internationalization
- [~] Seller-entered carrier/tracking references and administrator-confirmed delivery events; carrier API adapters and automated tracking webhooks remain outstanding.
- [ ] Email/SMS/messaging templates and delivery logs.
- [~] Locale management, language switching, translation tables and RTL layout foundation; full translation editing and time-zone management remain outstanding.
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


## Phase 8 — Returns and refund controls
- [x] Buyer return requests scoped to their own paid order lines and confirmed-delivered seller fulfillment.
- [x] Database-configured return window and cumulative quantity limits across active requests.
- [x] Administrator review, returned-item receipt and refund-pending workflow.
- [~] Refund attempts, webhook deduplication, exact cumulative line limits and administrator-posted settlement-aware reversal journals are implemented; provider adapters, sandbox certification, automated vendor recovery offsets, disputes and write-offs remain outstanding.
- [ ] Disputes, chargebacks, evidence retention and vendor recovery/negative-balance policy.

## Phase 9 — Dynamic workflow engine foundation
- [x] Database-backed workflow definitions, custom statuses, allowed transitions, runtime instances and transition history.
- [x] Administrator workflow designer with status colors/order, initial and terminal flags, role restrictions, required notes and audit logging.
- [x] Runtime service with row locking, idempotent start, configured-transition validation and terminal completion.
- [~] Order adapter mirrors checkout, verified payment, buyer cancellation and final delivery; fulfillment adapter mirrors per-store opening, seller shipment and administrator-confirmed delivery; return adapter mirrors buyer submission, admin review, item receipt and refund-pending after commit. Vendor adapter and customer-facing workflow history remain outstanding.
- [ ] Conditional transitions, translated labels, visual graph editor, notifications and scheduled transitions.

**Acceptance:** workflow engine feature tests cover idempotent start, status transition, role/note constraints, terminal completion and rejection of unconfigured paths. The engine cannot independently authorize the underlying business entity; callers must enforce entity authorization.


## Phase 10 — Native accounting engine
- [x] Hierarchical chart-of-accounts schema with account classes, normal balance, parent-child hierarchy and posting controls.
- [x] Fiscal years and independently controlled accounting periods.
- [x] Journal headers and multi-currency journal lines with historical exchange-rate snapshots.
- [x] Draft journal creation and guarded posting service with period locks and balanced base-currency validation.
- [x] Admin chart-of-accounts and fiscal-year screens; manual two-line journal draft entry and guarded posting.
- [x] Model-level immutability for posted journal headers and lines.
- [ ] Configurable journal line count, automatic exchange-rate conversion, approval limits, immutable reversal workflow and audit trail.
- [x] Initial posted-only trial balance by account, using stored base-currency debit/credit snapshots.
- [~] Account-level general ledger with opening balance, date filters, posted-only movements and exact running balance; trial balance, income statement, balance sheet and mapped direct cash-flow report are implemented. Scalable pagination and formal indirect-method cash flow remain outstanding.
- [~] Inventory valuation subledger with immutable weighted-average receipt layers and automated posted Inventory/GRNI goods-receipt journals using explicit per-store account mappings; opening stock valuation, supplier invoice matching/AP aging, landed costs, fixed assets, tax, cost centers, projects and payroll subledgers remain outstanding.

**Acceptance:** posted journals are immutable, source-idempotent, balanced in base currency, and cannot be posted into a closed period. The native engine remains independent of all external accounting products.


## Phase 11 — Digital archive and customer 360
- [x] Private digital archive records with checksum, categories, dates, uploader and visibility metadata.
- [x] Customer-owned folder records and private file storage outside the public web root.
- [x] Registration endpoint supports optional identity/registration document uploads.
- [x] Admin archive attachments for customer, order, payment attempt, return request, vendor profile, vendor withdrawal and accounting journal records.
- [x] Secure customer-shared document list/download with owner checks; private files remain staff-only.
- [x] Global archive search and record-level document panels.
- [x] Customer 360 directory/profile aggregates existing orders, payments, returns, vendor activity, withdrawals and documents; admin order detail opens from the customer profile.
- [x] Customer/vendor party dimensions on native journal lines and posted-only subsidiary ledger reports.
- [~] Separate CSS files for dashboard, accounting, customer and archive modules; remaining legacy module views will be extracted incrementally.
- [ ] Loan/credit/installment and support-ticket modules, CRM case timeline, customer self-service upload after registration, OCR/antivirus, versioning, legal hold and granular staff permissions.

**Acceptance:** private files are never served from public uploads; registration and customer download boundaries have feature tests; journal party dimensions are validated and reported from posted entries only.


## Phase 12 — Customer support center
- [x] Customer ticket creation, category/priority, ticket reference and conversation timeline.
- [x] Owner-scoped customer ticket access and customer replies/reopen behavior.
- [x] Admin ticket queue with search, status/priority filters, public replies, internal notes and status control.
- [x] Private archive attachments on support tickets, including customer-uploaded evidence and admin-only files.
- [x] Customer 360 ticket timeline and ticket evidence panels.
- [~] SLA/escalations, notifications, support-team assignments, saved replies and customer satisfaction remain outstanding.

**Acceptance:** customer ownership is enforced, internal notes are hidden from customers, and ticket attachments use private storage and the archive download permission checks.


## Phase 13 — Native credit and installment ledger
- [x] Configurable credit products with currency, principal limits, flat monthly rate, term cap and chart-of-account mappings.
- [x] Customer credit applications with private evidence attachments and administrator review/approval/rejection.
- [x] Contract snapshots and exact nine-decimal installment schedules with deterministic final-installment remainder.
- [x] Actual disbursement evidence and customer installment payment submissions remain pending until finance verification.
- [x] Verified disbursements and collections post balanced, immutable native accounting journals with customer party dimensions.
- [x] Customer 360 and digital archive include credit applications, contracts and transaction evidence.
- [~] Flat-interest method only; reducing-balance/annuity, fees, penalty interest, guarantors/collateral, credit scoring, rescheduling, overdue automation, dunning and regulatory workflows remain outstanding.

**Acceptance:** approval does not create cash or ledger movements; only verified real transactions post journals. Overpayments, repeated verification, closed periods and missing account mappings are rejected. Interest and principal use exact decimal-string arithmetic.

## Phase 14 — Shared-hosting installer and versioned updates
- [x] Define and record the development checkpoint and secure cPanel installer/updater acceptance specification.
- [x] Add VERSION, release manifest, changelog and PHP 8.4 production-dependency cPanel ZIP workflow.
- [x] Build a guided first-install flow for PHP/extensions, empty-database validation, SQL schema installation, APP_KEY, first Super Admin and private installation lock.
- [x] Add public_html installer/index bridges, dotfile protection, static-asset deployment guide and no-SSH cPanel instructions for nokiya.ir.
- [ ] Add Super Admin **به‌روزرسانی نسخه** module with installed version, release history, package validation and staged update flow.
- [~] Add Super Admin resumable private chunk upload with a 2,000 MB application ceiling, configurable 1 MiB default chunks, per-chunk and whole-file SHA-256 verification, resume status and final signed-archive inspection. A bounded hourly Artisan cleanup command removes expired uploading sessions and private chunks; Phase 050 adds stale assembly recovery every ten minutes using a shared per-upload lock (cPanel scheduler cron must be configured for both); actual host limits are displayed but not guaranteed.
- [~] Signed manifest verification and read-only ZIP inventory inspection reject protected inventory paths, traversal, symlinks/special files, extra/missing entries, unsupported/encrypted compression, oversized expansion and high compression ratios; PHP 8.3/8.4 CI verified with 138 tests / 652 assertions; Phase 051 adds isolated private extraction only, while live replacement and activation remain disabled.
- [ ] Add backup preflight, maintenance/update lock, audit history, migration execution, health checks and safe failure recovery.
- [x] Produce cPanel-ready PHP 8.4 ZIP and document both private-app/public-document-root and `public_html` bridge layouts.

**Current status:** first-run installer and bridge are present and included in the PHP 8.4 package. The signed manifest verifier and read-only ZIP inspector are implemented and CI-verified on PHP 8.3/8.4 (132 tests / 612 assertions). The Super Admin resumable chunk upload, interrupted-assembly recovery and signed archive verification are implemented as private staging foundations. Verified packages can be expanded into an isolated private staging tree with per-file hash checks. Copying files into the live application, backup/rollback, release activation and update audit remain outstanding. The 2,000 MB value is only an application ceiling, not a host capability guarantee. A 2,000 MB UI limit must never be represented as guaranteed unless the actual hosting stack supports it; browser upload and host-level limits must be measured and displayed honestly. No live hosting installation is considered verified until tested on a real cPanel account with backup/restore.


## Phase 15 — Sales invoices and proformas
- [x] Store-level legal identity profile and sequential invoice numbering foundation.
- [x] Order-derived per-store proforma, official and informal sales documents with immutable line snapshots.
- [x] Proforma issue lifecycle without accounting journal posting.
- [x] Official invoice issuance gate requiring administrator-enabled jurisdiction profile and seller legal identifiers.
- [x] Issued-document immutability and reasoned void history.
- [~] Country-specific tax engines, certified e-invoice integrations, credit/debit notes, receivables settlement and automated sales journals remain outstanding.

**Acceptance:** invoice lifecycle tests must pass on SQLite and MySQL, and the phpMyAdmin installer must include the same invoice tables and migration record. No country tax compliance is claimed by this generic foundation.


## Phase 20 — Supplier statement CSV intake
- [x] Import the documented UTF-8 CSV schema with strict dates, entry types and signed amounts.
- [x] Enforce 10 MiB and 10,000-row limits and reject malformed rows.
- [x] Store the original CSV privately and retain SHA-256, filename, MIME, size, uploader and imported row count.
- [x] Reject duplicate source files for the same supplier.
- [x] Create the statement and all rows transactionally; clean up the private file if import fails.
- [x] Provide authenticated administrator download of the original source.
- [x] Add isolated admin form, feature tests, documentation and phpMyAdmin schema.
- [ ] XLS/XLSX, semicolon CSV, OFX, MT940, CAMT.053, OCR and fuzzy matching remain outstanding.

**Acceptance:** malformed or duplicate files must not create partial statements; source files stay private; CSV import, migrations and SQL installer checks must pass.

## Phase 19 — Supplier statement reconciliation
- [x] Create supplier statements with supplier, currency, period, opening and reported closing balances.
- [x] Record invoice and payment lines using a signed-amount convention.
- [x] Match only exact posted invoice/payment references, dates, currencies and amounts.
- [x] Prevent reusing one posted invoice or payment across multiple statement lines.
- [x] Require all lines to match and prove the exact closing balance before completion.
- [x] Lock completed statements and matched lines against edits/deletion.
- [x] Add administrator workflow, isolated CSS, feature tests and phpMyAdmin schema.
- [~] Documented CSV import is implemented in Phase 20; OFX/MT940, OCR, credit/debit note matching, fuzzy suggestions and discrepancy journals remain outstanding.

**Acceptance:** exact supplier invoice/payment matching, currency/sign controls, duplicate-match prevention, closing-balance proof, immutability and SQLite/MySQL/phpMyAdmin checks must pass. No balancing journal is fabricated.

## Phase 18 — Supplier remittance evidence
- [x] Attach PDF/image remittance evidence to posted supplier payments.
- [x] Store evidence on private local storage with SHA-256, uploader, MIME type and metadata in the digital archive.
- [x] Keep evidence private and accessible only through authenticated administrator document routes.
- [x] Add payment-level evidence history and upload controls with isolated CSS.
- [x] Test upload authorization, archive metadata and private storage.
- [~] Manual supplier statement reconciliation and balance proof are implemented in Phase 19; statement file import, duplicate-file detection and automated matching suggestions remain outstanding.

**Acceptance:** evidence upload must reject non-posted payments, keep documents private, clean up a stored file if metadata creation fails, and pass the full test suite plus SQLite/MySQL and phpMyAdmin schema checks. Evidence upload never modifies posted payment or journal values.

## Phase 17 — Supplier payments and AP aging
- [x] Record manual supplier payments against posted supplier invoices with partial and final settlement.
- [x] Enforce invoice-currency and original FX-rate snapshots; FX remeasurement and realized gain/loss are explicitly blocked until configured.
- [x] Prevent overpayments and use invoice-scoped payment references for idempotent retries.
- [x] Post balanced native journals: debit accounts payable and credit a configured active bank/cash asset account.
- [x] Keep posted payment records immutable and expose invoice due, overdue, paid and outstanding views.
- [x] Add payment schema to the phpMyAdmin installer and isolated admin CSS.
- [~] Basic due/overdue/settled view is present; formal aging buckets and supplier statement reconciliation remain outstanding.

**Acceptance:** tests cover partial and final settlement, exact base-currency posting, duplicate request idempotency, overpayment rejection, closed-period rejection and immutable posted payments. No bank transfer is executed by this module; the administrator records a payment that has already occurred externally.

## Phase 16 — Supplier invoices and GRNI matching
- [x] Vendor supplier-invoice draft submission tied to an approved purchase order.
- [x] Admin three-way quantity matching against posted, not-yet-invoiced goods receipt lines.
- [x] Exact GRNI value allocation across partial invoices, including rounding-residue preservation.
- [x] Native accounts-payable journal posting with configured purchase-price / FX variance handling.
- [x] Idempotent journal source linkage, immutable matched invoices, isolated admin styling and phpMyAdmin schema.
- [~] Tax accounting, separate FX gain/loss, supplier credit/debit notes and supplier statement reconciliation remain outstanding; payment recording and remittance evidence are implemented in later phases.

**Acceptance:** supplier invoice tests, SQLite and MySQL migrations, and the phpMyAdmin installer must pass. No tax treatment is assumed.


## Phase 050 — interrupted release assembly recovery
- [x] Serialize active archive assembly and stale-session recovery with a private per-upload file lock.
- [x] Recheck archive regular-file safety, exact byte length, whole-file SHA-256 and signed ZIP manifest before recovering a stale assembly as verified.
- [x] Reject and clean up interrupted partial or invalid archives; skip active locks and sessions whose state has changed.
- [x] Schedule bounded recovery every ten minutes with a 15-minute inactivity threshold.
- [x] Cover signed-archive recovery, truncated-archive rejection and active-lock exclusion with feature tests.
- [x] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46710134191`, 135 tests / 629 assertions.
- [x] Build PHP 8.4 cPanel package: run `46710134265`, artifact `15523165516`, 7,514,629 bytes, SHA-256 `1cd06673f1352864ff8e3f1f6d66ca4c75519f27a0f9f397086dbedcdd873d8c`.
- [x] Archive extraction is implemented in Phase 051 as isolated private staging only; live activation, backup and rollback remain disabled.


## Phase 051 — isolated private release extraction (CI verified)
- [x] Add extraction-path and extracted-at metadata through Laravel migration 050 and the phpMyAdmin SQL installer.
- [x] Add a throttled Super Admin endpoint and UI control for verified package extraction.
- [x] Recheck whole-archive SHA-256, trusted signed manifest and exact inventory before extraction; bind the manifest to the previously verified record.
- [x] Stream files into a separate private temporary tree, validating signed size and SHA-256 during extraction.
- [x] Reject symlinked paths, unsafe targets and unexpected files; use private permissions and atomically rename the completed tree.
- [x] Make extraction idempotent and verify the existing private tree against the signed inventory before reuse.
- [x] Test successful extraction, tampered staged files, changed archive rejection, unverified-session rejection and the rendered UI.
- [x] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46712040187`, 138 tests / 652 assertions.
- [x] Build PHP 8.4 cPanel package: run `46712040055`, artifact `15522382324`, 7,519,043 bytes, SHA-256 `760d4b6cf62dd3ef72f13232a27d5d8719a1c8e836cd8943de4021045fcc7b19`.
- [ ] Live file replacement, database backup, migrations, activation, release history and rollback remain outstanding.


## Phase 052 — read-only live-file change preview (CI verified)
- [x] Add a read-only service that compares the signed manifest inventory with the current application root.
- [x] Recheck the original archive SHA-256, trusted signed manifest and private extracted tree before comparison.
- [x] Validate each staged file size and SHA-256; reject unexpected files, symlinks, special entries and unsafe/out-of-root live targets.
- [x] Classify each manifest file as add, replace or unchanged using live file existence, size and SHA-256.
- [x] Support optional, explicit signed deletion paths; reject traversal, protected paths, duplicates, case collisions and file/directory path conflicts.
- [x] Include existing and already-absent deletion targets in the read-only preview; never infer deletions from omitted files.
- [x] Return paginated results, summary counts, both current/release hashes, timestamp and explicit read-only/applied=false metadata.
- [x] Add a throttled, owner-checked Super Admin endpoint and safe text-only browser rendering.
- [x] Test replacement and explicit deletion classification, no live-file mutation, unsafe deletion rejection, unexpected staged-file rejection and rendered preview controls.
- [x] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46715311530`, 139 tests / 667 assertions.
- [x] Build PHP 8.4 cPanel package: run `46715648238`, artifact `15522674362`, 7,525,002 bytes, SHA-256 `37f2e32bb2ddfa79da58148d09ec272b4ea39ede8f65a7970a272de1b7385e01`.
- [x] Verify signed deletion behavior in PHP 8.3 CI and PHP 8.4 cPanel package (run IDs and artifact recorded in Phase 053 below).
- [ ] No live files are copied, replaced or deleted; backup, maintenance mode, migration execution, activation, release history and rollback remain outstanding.


## Phase 053 — explicit signed deletion inventory (CI verified)
- [x] Extend the strict signed manifest contract with an optional `deletions` list; absence means no deletions.
- [x] Validate each deletion path against traversal, protected locations, duplicate/case-colliding paths, manifest.json, file/directory overlap and configured archive-entry limits.
- [x] Include deletion and already-absent deletion operations in the paginated read-only preview without mutating live files.
- [x] Update the manifest JSON Schema, Super Admin preview summary and cPanel updater documentation.
- [x] Add unit and feature tests for valid signatures, unsafe/overlapping paths and no live-file deletion.
- [x] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46717428258`, 142 tests / 719 assertions.
- [x] Build PHP 8.4 cPanel package: run `46717428603`, artifact `15525891007`, 7,528,053 bytes, artifact SHA-256 `1f3928a7349abf9f15d4fbe9f410c0d7f01e875b19`, expires 2026-12-15.
- [ ] Live deletion execution remains disabled until reviewed backup, rollback and atomic activation are implemented.


## Phase 054 — immutable release preflight plans (CI pending)
- [x] Store a creator-owned, expiring preflight record with canonical manifest and complete file-operation snapshot hashes.
- [x] Persist the operation snapshot and summary for future review; do not mutate it during revalidation.
- [x] Re-inspect the signed archive and recompute live file changes before transitioning `prepared` to `ready`; changes become `stale`, expired plans become `expired`.
- [x] Lock the plan row during revalidation and restrict lookup to its creator.
- [x] Wire Super Admin plan creation and revalidation into the updater UI.
- [x] Mirror schema in `INSTALL_ALL.sql` and add lifecycle tests.
- [ ] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI and PHP 8.4 cPanel artifact.
- [ ] Keep activation, backups, rollback and live mutations disabled until separately implemented and reviewed.

## Phase 055 — verified private file backup (CI verified)
- [x] Create a private, creator-owned backup for each ready preflight plan.
- [x] Include only existing replace and explicit delete targets; store a manifest with SHA-256, size and file metadata.
- [x] Verify every ZIP entry and archive checksum after creation.
- [x] Recheck all planned operations before and after backup; refuse stale live state.
- [x] Enforce application file-count/byte ceilings and check reported free disk space.
- [x] Make the backup endpoint idempotent and transition the plan to backed_up only after verification.
- [x] Add updater control, tests and phpMyAdmin SQL schema.
- [x] Verify PHP 8.3 / MySQL 8 / phpMyAdmin CI: run `46720653210`, 149 tests / 757 assertions.
- [x] Build PHP 8.4 cPanel package: run `46720653546`, artifact `15526318125`, 7,538,821 bytes, SHA-256 `438b22760f100bbd6fc8e3f235020b338a882b4402021df8d927902a544748f4`, expires 2026-12-15.
- [ ] Database backup, restore rehearsal, live activation, migration execution, rollback and maintenance mode remain outstanding.


## Phase 056 — consistent private MySQL database snapshot (CI verified)
- [x] Stream a consistent InnoDB logical SQL snapshot through gzip to private storage.
- [x] Reject non-InnoDB tables and unsupported views/triggers/routines/events.
- [x] Preserve binary values, table schemas, rows, row counts and schema metadata.
- [x] Enforce table/row/byte ceilings and verify compressed and uncompressed SHA-256.
- [x] Require verified file backup first; move plan to fully_backed_up only after database snapshot verification.
- [x] Add idempotent retries, admin route/UI and phpMyAdmin SQL schema.
- [x] Run MySQL integration test plus PHP 8.3 / MySQL 8 / SQL import CI and PHP 8.4 cPanel tests.
- [ ] Restore rehearsal into a separate empty database, verify restored row counts/checksums and test recovery.
- [ ] Back up private user uploads and media files; external provider state and hosting configuration remain outside the backup.
- [ ] Live activation, migration execution, maintenance mode and rollback remain disabled.


## Phase 056 — MySQL snapshot, restore rehearsal and off-host download (CI verified)
- [x] Export MySQL 8 InnoDB tables into a private gzip logical snapshot with bounded streaming and fail-closed unsupported-object checks.
- [x] Record and verify archive/content hashes, table/row counts and backup manifest.
- [x] Require the verified file backup first and bind both snapshots to one preflight plan.
- [x] Add CI restore rehearsal into a newly created empty MySQL database.
- [x] Add owner-scoped, integrity-checked backup downloads for off-host retention.
- [x] PHP 8.3: 154 tests / 770 assertions (1 skipped); MySQL restore rehearsal 1 test / 16 assertions; MySQL 8 migrations and phpMyAdmin import passed, run `46724914624`.
- [x] PHP 8.4 cPanel package: run `46724914681`, artifact `15527349379`, 7,552,077 bytes, SHA-256 `eb8a9569f2f6cf32e4c2de9e542e3bd38abf9150933c27a1979e968f46f95fe6`, expires 2026-12-15.
- [ ] Production restore rehearsal, user-upload backup, live activation, migrations and rollback remain outstanding.


## Phase 058 — immutable backup-pair verification (CI verified; further hardening in progress)
- [x] Add an immutable creator-owned verification record bound to one preflight plan, one verified file backup and one verified MySQL backup.
- [x] Recheck private paths, regular-file status, exact archive byte lengths and SHA-256 digests before recording success.
- [x] Verify embedded ZIP manifest identity, exact archive inventory, every file-entry size/hash, safe paths, duplicate names and ZIP special entries.
- [x] Verify GZIP through bounded streaming inflate; require the true stream-end marker, exact compressed-byte consumption and configured expanded-content ceiling.
- [x] Bound ZIP expanded file contents by configured backup file-count and total-byte ceilings, validate integer sizes and SHA-256 syntax, and stop streaming if actual expanded bytes exceed the declared or configured limits.
- [x] Bound the embedded ZIP manifest to a configurable 16 MiB default, validate its declared size before reading, and stream/hash it instead of loading the entire decompressed manifest into memory.
- [x] Reject `.env*`, `.htaccess` and `.user.ini` path segments at any depth, including nested paths under `public/`.
- [x] Cross-check release identity, database content/archive digests, byte counts, file-backup reference and table/row inventory totals.
- [x] Revalidate locked plan/backup metadata and canonical immutable-record digest before idempotent reuse.
- [x] Test truncated/trailing-byte/over-limit GZIP, over-limit ZIP expansion and oversized embedded manifest, unexpected ZIP entries, ZIP symlink, root `.env.production`, nested `public/assets/.htaccess`, inconsistent table inventory, mismatched backup reference, immutable-record tampering, owner isolation and stale/expired plans.
- [x] MySQL 8 matched-pair restore rehearsal: verify a real snapshot against its file ZIP, extract to a disposable temporary directory and validate file SHA-256, restore SQL into a fresh disposable MySQL database and validate table count plus a known user row.
- [x] PHP 8.3: 158 tests / 823 assertions (1 skipped); MySQL 8 migrations, phpMyAdmin SQL import and matched-pair restore rehearsal 1 test / 31 assertions: run `46738596938`.
- [x] PHP 8.4 cPanel package: run `46738597076`, artifact `15536573603`, 7,569,463 bytes, SHA-256 `b7f57fa5d06be729ab09a8ef877de58fd6a192bc64fb5c287ac1b8960e270064`, expires 2026-12-15.
- [x] File backup verification rejects unsafe path variants, control characters, Windows drive prefixes, dot/empty segments and protected paths including `.env` variants, `.htaccess`, `vendor`, `config`, private storage and deployment installer assets; `.env.production` adversarial test passes.
- [x] CI covers commit `541ea7a`; PHP 8.3 suite and PHP 8.4 cPanel package pass. Further ZIP path-variant/concurrency fault-injection and a host-specific cPanel restore rehearsal remain outstanding.
- [ ] Live activation, replacement, migrations and rollback remain disabled.
