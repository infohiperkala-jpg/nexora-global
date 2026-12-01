# Accounting ERP Integration Hub

## Supported ERP profiles

NEXORA maintains separate connector profiles for:

- **Sepidar System** (sepidar): the official public API reference documents GET /General/GenerationVersion, device registration, login, customers, items, invoices, receipts and returned invoices. The integration hub currently uses the documented GenerationVersion endpoint for a reachability check. This check is not an authentication, license or write-permission certification.
- **Hamkaran System Rahkaran** (rahkaran): Rahkaran is an ERP suite with financial and operational modules. Its tenant-specific service contract, enabled modules, API/WSDL, authentication and document schemas must be supplied by the customer's licensed implementation partner. NEXORA does not guess endpoint paths or request formats. A health path must be explicitly configured from that contract.

References:
- Sepidar official API reference: https://www.sepidarsystem.com/api/sepidar/
- Rahkaran product overview: https://rahkarsepanta.com/

## Integration hub

Migration: 2026_11_30_000023_create_erp_integration_hub_tables.

Tables:
- erp_connections: independent Sepidar/Rahkaran tenant profiles; credentials use Laravel encrypted-array casting.
- erp_entity_mappings: local-to-external codes for ledger accounts, currencies, vendors, customers, products, warehouses, tax codes and cost centers.
- erp_sync_jobs: immutable accounting export snapshots, payload SHA-256, idempotency key, attempts, provider reference and result state.
- erp_sync_logs: append-only operational events for each export job.

Administrator page: /admin/erp.

## Journal export process

1. Configure a separate ERP connection and credentials/tenant settings.
2. Run its health check. A successful health check only confirms that the configured endpoint responds.
3. Map every NEXORA ledger account and currency to the external ERP code. Map vendor detail parties when ledger lines carry a vendor dimension.
4. Select an immutable NEXORA ledger transaction and queue its canonical nexora.accounting-journal.v1 JSON snapshot.
5. The exporter validates double-entry equality per currency, records missing mappings, computes a SHA-256 payload hash and uses a stable idempotency key.
6. Download the canonical JSON for review or invoke the connector dispatch boundary.

## Write safety and current provider boundary

**No real ERP journal write is enabled by default.** The current public Sepidar reference exposes sales and operational documents, but the reviewed public endpoint catalogue does not establish a version-independent journal-voucher endpoint and schema. A Rahkaran write contract is likewise tenant/module specific and has not been supplied. Therefore both adapters hold journal jobs in requires_review rather than claiming that a document was posted. The exact licensed API contract, account/voucher schemas, period controls, authentication, idempotency behavior and sandbox certification must be added before writes are enabled.

The integration hub is designed so provider-specific payload transformation is isolated in each connector; canonical journal snapshots are not coupled to a vendor's database schema. Never write directly to a Sepidar or Rahkaran database.

## Shared-hosting network architecture

Sepidar deployments are often installed on a customer-managed Windows/server network. A shared-hosting web server cannot normally reach a private ERP LAN address. Use a customer-approved VPN or a separately deployed outbound-only bridge/agent with firewall allowlists; do not expose ERP SQL Server or unauthenticated service ports to the public internet. The current phase performs an administrator-triggered HTTP reachability check from the PHP host and does not include a Windows bridge agent or background worker.

## Operational controls and limitations

- Connection secrets are encrypted at rest; they are never included in export JSON.
- Do not commit credentials, confidential tenant IDs, or customer data.
- Export jobs are idempotent by connection plus payload identity.
- A mapping gap blocks queue dispatch.
- Provider timeout, unknown outcome or unsupported schema must never be treated as success.
- Multi-company, fiscal-year, branch, project, cost-center, tax, inventory and currency mappings require explicit per-tenant configuration.
- No direct database access, automated posting, invoice creation, receipt creation, stock synchronization, tax filing or Rahkaran document write is claimed in this phase.
- Test using a licensed sandbox/company and accountant-approved mapping sheet before production.
