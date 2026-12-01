# Native credit, loan and installment module

Migration: `2026_12_01_000027_create_credit_and_installment_tables`.

## Product setup

Super Admin creates credit products with:
- unique product code and name;
- active platform currency;
- minimum and maximum principal;
- monthly flat-interest rate in basis points;
- maximum term in months;
- mapped loan-receivable asset account, cash/bank asset account and interest-income revenue account;
- customer-facing terms.

All three ledger accounts must be active posting accounts and must be distinct. Receivable and cash mappings must be asset-class accounts; interest must be revenue-class.

## Application and approval

Customers can submit applications with amount, term and purpose. A supporting file can be attached directly to the application in the private digital archive. Customers can see only their own applications and contracts.

Administrator review may approve or reject a submitted/under-review application. Approval snapshots the product rate and creates an immutable-in-practice contract record plus a monthly installment schedule. Approval alone does not disburse money and does not post an accounting journal.

## Schedule calculation

Current supported method is **flat monthly interest on original principal**, not reducing-balance interest:
- monthly rate is stored as basis points (100 bps = 1% per month);
- total interest = principal × monthly rate × number of months;
- principal and interest are split evenly at nine decimal places;
- any division remainder is assigned to the final installment;
- all calculations use exact decimal-string arithmetic, not binary floating point.

The customer contract view shows principal, interest, total and due dates.

## Disbursement and collection controls

A disbursement is recorded only after the actual transfer has occurred and must match the approved principal exactly. It remains pending verification until an administrator verifies the bank reference and attaches supporting evidence.

Customers can submit an installment payment amount, bank reference, note and receipt. The payment remains pending verification and does not reduce the receivable until finance verifies it.

Verification:
- locks the transaction, contract and installment;
- checks current outstanding amount and prevents overpayment;
- allocates installment payments to interest first, then principal;
- requires an open accounting period and fiscal year;
- requires a positive, manually supplied historical exchange-rate snapshot;
- creates and posts an immutable, balanced accounting journal with customer party dimension;
- links the credit transaction to that journal;
- marks the transaction verified and updates installment/contract balances in the same database transaction.

Disbursement journal: debit loan receivable; credit cash/bank.
Installment collection journal: debit cash/bank; credit loan receivable for principal; credit interest income for interest.

Any journal/posting failure rolls back the transaction verification and installment balance update. Duplicate verification is blocked by transaction status and the unique accounting journal source.

## Digital archive

Document record types include:
- `credit_application`
- `credit_contract`
- `credit_transaction`

Customer-submitted application and payment evidence are customer-shared. Administrator disbursement evidence is also customer-shared. All files remain on the private local storage disk and are downloaded through ownership-checked routes.

## Current limitations and safeguards

- Interest method is flat, not reducing-balance/annuity. No automatic APR/IRR disclosure, penalty interest, grace period, fees, tax, early settlement rebate, guarantor workflow, collateral registry, credit bureau, risk scoring or automated underwriting.
- No automatic bank API. Bank transfers are manually evidenced and verified by an administrator.
- Exchange rates are entered and snapshotted manually at transaction verification; no rate provider is assumed connected.
- No automated overdue scheduler, dunning, reminders, write-offs, rescheduling, debt collection or legal workflow.
- No automatic recurring debit/card collection.
- Product mappings must be configured before a product can be used. No default bank or loan accounts are fabricated.
- This module is a software foundation, not a legal lending compliance certification. Lending availability, disclosures, licensing, consumer credit rules, AML/KYC and tax treatment must be reviewed for each operating country before real lending.
