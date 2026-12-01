# Digital archive, customer 360 and modular styles

## Digital archive (زونکن دیجیتال)

Migration: `2026_12_01_000025_create_digital_archive_and_accounting_parties`.

- `documents` stores a controlled record link (allowlisted entity key + numeric ID), title, original filename, category, document date, description, uploader, MIME type, extension, size, SHA-256 checksum, visibility and private storage path.
- `document_folders` provides customer-owned nested folder structure and parent-folder support. The admin customer profile can create private root/subfolders, see document counts, and file documents into them; parent-folder ownership is checked.
- Files use Laravel's `local` disk, whose configured root is `storage/app/private`; they are not published under `public/uploads` and are served only through authenticated download routes.
- Accepted file formats are PDF, JPG/JPEG, PNG, WebP, DOC/DOCX, XLS/XLSX, CSV and TXT, maximum 20 MB per file. SVG and executable files are not accepted.
- The browser registration page at `/register` accepts up to five optional `documents[]` uploads and the JSON registration endpoint retains the same capability. They are saved as registration records in the new customer's digital file; a failed DB operation removes uploaded files.
- Admin users can attach files to customer profiles, orders, payment attempts, return requests, support tickets, vendor profiles, vendor withdrawal requests and native accounting journals. Vendor withdrawal requests accept evidence at submission and administrators can attach the final bank payout receipt when marking a request paid; both are stored on that exact withdrawal record. The accounting journal attachment panel is intended for bank deposit/withdrawal slips, receipts, invoices and supporting evidence.
- Return requests accept customer evidence at submission and display it in both the admin return-review queue and Customer 360. Vendor withdrawal requests accept evidence at submission and admins can attach the final bank payout proof when recording payment.
- Customer-shared files are downloadable by the owning customer only. Private files are staff-only. Admin archive search is available at `/admin/documents`; customer-facing shared documents are listed at `/account/documents`.
- A SHA-256 checksum is stored for traceability. This is not a digital signature or proof of authenticity.

## Customer 360

- Admin customer directory: `/admin/customers`.
- Customer file: `/admin/customers/{customer}`.
- Existing linked information is consolidated: profile and roles, orders/items, payment attempts, return requests/refund attempts, support tickets, credit applications/contracts/installments/transactions, vendor profile/stores, vendor withdrawals, vendor operational ledger entries and attached documents.
- The profile now provides one unified document register across the customer's own registration files and documents attached to each related order, payment, return, ticket, credit application/contract/transaction, vendor profile and withdrawal. Each item retains its original record link and secure download route.
- Order links open an administrator order detail page containing order items, status history, fulfillments, payment attempts, returns and record-level archive panels.
- The customer profile links to the native customer subsidiary ledger; vendor accounts also link to a vendor subsidiary ledger.
- Journal lines now support an optional party dimension: `customer` uses a user ID and `vendor` uses a vendor profile ID. The journal service validates both the type and record existence. Subsidiary reports reuse exact-decimal general-ledger calculations and include posted entries only.
- Support tickets now have a separate customer/admin conversation module. Loan/credit/installment, membership/application and broader CRM case modules do not yet exist. The profile explicitly identifies those as not yet implemented; no fake records or balances are shown.

## CSS boundaries

- Admin dashboard: `public/css/admin/dashboard.css`
- Accounting and ledger screens: `public/css/admin/accounting.css`
- Customer 360: `public/css/admin/customers.css`
- Sign-in: `public/css/auth/login.css`
- Registration: `public/css/auth/register.css`
- Digital archive panels: `public/css/admin/digital-archive.css`
- Admin finance: `public/css/admin/finance.css`
- Vendor finance: `public/css/vendor/finance.css`

New modules should add their own stylesheet under `public/css/admin/{module}.css` (or the matching vendor/storefront area) rather than growing a shared global stylesheet. This phase extracts the dashboard and accounting screens and gives customer/archive screens independent styles; remaining legacy views will be migrated module-by-module.

## Security and deployment notes

- Private files require writable `storage/app/private` and appropriate filesystem permissions on shared hosting.
- Do not create a public symlink for the private document disk. Do not expose `storage_path` or private paths in HTML.
- Admin archive routes are behind the existing `auth` + `role:super-admin` middleware. Customer download checks both the `customer_shared` visibility flag and the resolved owner of the linked record.
- Supported entity types are explicitly mapped in `DocumentEntityResolver`; request input cannot select arbitrary PHP model classes.
- The current admin upload UI supports record attachments and customer folders. Customer self-upload after signup outside support-ticket conversations, retention/legal-hold controls, virus scanning, OCR, document versioning, electronic signatures and granular staff permissions remain future work.
