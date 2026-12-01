# Bank statement imports

The treasury reconciliation screen accepts CSV, TXT (CSV-formatted), and OFX statement files. Imports are limited to 5 MB and 5,000 transactions per file.

## CSV format

A header row is required. The importer recognizes common aliases for:
- Date: `date`, `transaction date`, `booking date`, `posted date`
- Description: `description`, `name`, `memo`, `details`, `payee`, `transaction`
- Amount: `amount`, `signed amount`, `transaction amount`, `value`
- Optional reference: `reference`, `bank reference`, `ref`, `fitid`, `transaction id`

Dates accepted: ISO `YYYY-MM-DD`, `DD.MM.YYYY`, `DD/MM/YYYY`, and `DD-MM-YYYY`. Amounts are signed; positive means bank credit/deposit, negative means bank debit/withdrawal. Decimal comma and decimal point are supported. Locale-specific ambiguous date formats and bank-specific multi-column debit/credit exports are not inferred.

## OFX format

OFX 1.x SGML and OFX XML-style statement transaction blocks are supported. The importer reads posted date, signed amount, FITID, name and memo. Unsupported encodings or nonstandard provider extensions may need a bank-specific adapter.

## Audit and duplicate controls

Each upload creates an immutable import-batch record with original filename, format, SHA-256 checksum, actor, row counts and timestamp. Each imported statement row stores its batch ID and a normalized SHA-256 fingerprint. Re-importing the same transaction into the same reconciliation skips duplicates. Imported rows remain ordinary statement lines and must still be matched to posted ledger lines using the existing exact account/currency/date/amount checks.

The original upload is parsed in memory and is not retained as a publicly accessible file. A completed reconciliation cannot accept further imports. This import is not a live bank connection, does not verify the bank's ending balance, and does not automatically create ledger journals for fees or interest.
