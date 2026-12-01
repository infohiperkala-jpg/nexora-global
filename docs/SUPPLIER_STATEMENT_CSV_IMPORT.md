# Supplier statement CSV import

Phase 045 adds a controlled CSV intake path for supplier statements.

## File contract

The upload must be a comma-delimited UTF-8 CSV with exactly these headers:

\`transaction_date,entry_type,external_reference,description,signed_amount\`

- \`transaction_date\`: strict \`YYYY-MM-DD\` date inside the statement period.
- \`entry_type\`: \`invoice\` or \`payment\`.
- \`external_reference\`: supplier invoice number or supplier payment reference.
- \`description\`: optional text.
- \`signed_amount\`: up to 9 decimal places; invoices must be positive and payments negative.

The statement header (supplier, currency, period, opening and reported closing balances) is supplied separately in the admin form. Currency must match the supplier's configured currency.

## Limits and safety

- Maximum upload: 10 MiB.
- Maximum rows: 10,000.
- Required header set and every row are validated before database import.
- The original file is stored on the private local disk, not the public web root.
- SHA-256 is recorded and duplicate files are rejected per supplier.
- Original file metadata and imported row count are audited.
- Source download is available only through the authenticated admin route.
- The statement and all parsed rows are created in one database transaction; the stored file is deleted if the import fails.

## Route

POST \`/admin/supplier-statements/import-csv\` (rate limited).

## Deliberate limitations

Only the documented CSV layout is supported. Excel XLS/XLSX, semicolon-delimited locale CSV, OFX, MT940, CAMT.053, OCR and automatic fuzzy matching are not supported. The import does not auto-match rows or create adjustment journals; the existing exact matching workflow remains the next controlled step. Duplicate-file detection is based on the SHA-256 of the uploaded bytes per supplier.
