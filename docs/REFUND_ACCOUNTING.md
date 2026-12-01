# Settlement-aware refund accounting

An administrator posts a balanced reversal only after a provider-verified refund. The journal reverses the original commission, debits unpaid vendor payable or vendor recovery receivable for already-paid proceeds, and credits payment clearing. Refund attempts are idempotent by ledger source. See the implementation and test suite for exact controls.