# Supplier statement reconciliation

Phase 044 provides a controlled manual reconciliation workflow for supplier account statements.

## Sign convention

- Invoice entries are positive (increase the amount owed to the supplier).
- Payment entries are negative (reduce the amount owed).
- The statement's currency must match the supplier's configured currency.
- Every line date must fall inside the statement period.

## Exact matching rules

An invoice line is matched only to a posted supplier invoice for the same supplier when supplier invoice number, transaction date, currency and positive amount match exactly.

A payment line is matched only to one posted supplier payment belonging to the same supplier when payment reference, payment date, currency and negative amount match exactly. Ambiguous duplicate payment references are rejected.

A posted invoice or payment can be matched only once across all supplier statements. Matched lines and completed statements are immutable.

## Balance proof

A statement can be completed only when it has at least one line, every line has been matched, and:

\`opening balance + sum(signed statement lines) = reported closing balance\`

The equality is exact at the stored 9-decimal precision. This is a reconciliation of supplier-statement entries to the marketplace's posted AP records; it does not import bank statements or independently prove a bank balance.

## Admin workflow

- GET \`/admin/supplier-statements\`
- POST \`/admin/supplier-statements\`
- POST \`/admin/supplier-statements/{statement}/lines\`
- POST \`/admin/supplier-statement-lines/{line}/match\`
- POST \`/admin/supplier-statements/{statement}/complete\`

## Current boundaries

CSV/OFX/MT940 import, OCR, automatic fuzzy matching, credit/debit note matching, exchange-rate revaluation, discrepancy adjustment journals, supplier portal access and automated emails are not implemented. Unmatched or ambiguous lines must be investigated manually; the module never invents balancing entries.
