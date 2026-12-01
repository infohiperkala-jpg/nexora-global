# Sales invoices and proforma documents

## Current implementation

- A store can maintain one invoice profile with country code, registered legal name/address, tax identifier, invoice prefix, and next sequence number.
- Sales documents are created from order-line snapshots for the selected store. Multi-vendor orders therefore produce separate seller documents.
- Supported document types: proforma, official invoice, and informal invoice.
- Issuance locks the numbering row and allocates a unique sequential number under a database transaction.
- Proformas have a validity date and remain commercial quotations; issuing one does not create an accounting journal.
- Official invoice issuance is blocked unless the store profile has been reviewed and explicitly enabled, with country, legal name, tax number, registered address and tax-regime reference present.
- Seller identity and order item descriptions/prices are snapshotted on the invoice.
- Issued invoices and their lines are immutable. Void requires a reason and preserves the record.
- Each store uses an isolated CSS file for the invoice administration screen.

## Tax and legal limitations

This is a configurable document lifecycle foundation, not a country-certified tax or e-invoicing integration. No tax rate is assumed and no tax is calculated by default; documents are marked tax_not_assessed. A profile's official_enabled flag is an administrator-controlled readiness gate, not proof of government certification. Before using official invoices in a country, configure and verify the jurisdiction's legal requirements, tax treatment, mandatory fields, numbering rules, rounding rules, and any required e-invoice authority integration. No provider is represented as connected.

## Not yet implemented

- Jurisdiction-specific tax engines and tax code/rate catalogs.
- Legally mandated QR codes, fiscal signatures, e-invoice clearance/reporting APIs, and certified PDF layouts.
- Credit notes, debit notes, refunds linked to invoice balances, and receivables settlement.
- Buyer address/tax identity capture and multilingual invoice templates.
- Supplier invoice matching against purchase orders and GRNI balances.
- Automated sales invoice journal posting and accounts-receivable settlement.

Do not describe an invoice as legally compliant or tax-certified until the relevant market configuration and external certification have been independently completed.
