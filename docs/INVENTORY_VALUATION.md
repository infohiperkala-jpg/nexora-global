# Inventory valuation — weighted average

This milestone adds a warehouse-level moving weighted-average cost basis for supplier goods receipts.

## Calculation

Each purchase order snapshots the platform base currency and the transaction-to-base exchange rate. When the supplier currency equals the base currency, the rate is fixed to 1. For a different currency, the user must enter the approved rate when creating the order; no live FX provider is assumed.

For a receipt line:

- Base unit cost = transaction unit cost × the order's snapshotted exchange rate
- Base receipt value = base unit cost × received quantity
- New warehouse inventory value = previous warehouse value + base receipt value
- New weighted-average unit cost = new warehouse inventory value ÷ new warehouse quantity

The receipt line stores transaction currency, unit cost, rate, base unit cost and base line value. An immutable valuation layer records before/after quantity, value and average cost. Warehouse stock stores the current base-currency valuation.

## Controls

- Valuation is applied in the same database transaction as receipt posting and stock ledger updates.
- The receipt's order rate is a snapshot; later currency-rate changes do not rewrite historic cost.
- Each receipt line can create only one valuation layer.
- Existing warehouse stock with quantity but no opening cost basis is not silently assigned a zero cost. Further receipts are blocked until an opening valuation is recorded.
- A stock row cannot mix valuation base currencies.
- Posted valuation layers cannot be edited or deleted.

## Scope not yet implemented

This is a weighted-average valuation foundation at warehouse/variant stock-row level. It does not yet include opening inventory valuation import, landed-cost allocation, supplier invoices, AP/GRNI journal automation, tax, inventory write-downs, inter-warehouse value transfer, or valuation re-costing. The goods receipt does not post an accounting journal in this milestone; journal posting requires configured inventory/GRNI account mappings and a tested reconciliation flow.
