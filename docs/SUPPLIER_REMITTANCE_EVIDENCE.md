# Supplier remittance evidence

Phase 043 attaches bank remittance advice and payment proof to an already-posted supplier payment.

## Workflow

- Only a posted supplier payment can receive evidence.
- An administrator uploads PDF or common image formats (20 MiB maximum).
- Files are stored on Laravel's private `local` disk, outside the public web root.
- A SHA-256 digest, original filename, MIME type, size, uploader, payment date and description are recorded in the existing digital archive.
- Documents use the `supplier_invoice_payment` entity type and `supplier_remittance` category.
- Visibility is always `private`; evidence is not exposed to customers or public storefront routes.
- Admins can open the private archive download route from the payment ledger.

## Routes

- POST `/admin/supplier-payments/{payment}/remittance`
- The payment ledger is GET `/admin/supplier-payments`.

## Security and integrity

The upload is authenticated and restricted to the super-admin route group. It is not a payment execution mechanism and does not change posted payment or journal values. If document metadata creation fails, the newly stored file is deleted. Posted payments remain immutable; evidence is a separate archive record.

## Not included yet

Supplier statement import (CSV/OFX/MT940), statement-line matching to payment references, duplicate statement detection, unmatched-item resolution, statement balance proof, supplier portal evidence visibility and automated remittance emails are not implemented. Those require a separate reconciliation workflow and should not be inferred from this evidence attachment feature.
