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

This is a weighted-average valuation foundation at warehouse/variant stock-row level. It does not yet include opening inventory valuation import, landed-cost allocation, supplier invoices, AP/GRNI journal automation, tax, inventory write-downs, inter-warehouse value transfer, or valuation re-costing. Goods receipts now create and immediately post an immutable, balanced native journal: debit Inventory and credit Goods Received Not Invoiced (GRNI). Each store must have an explicit inventory/GRNI account mapping, and the receipt date must fall inside an open fiscal period whose base currency matches the purchase-order snapshot. The journal stores the supplier party dimension, transaction-currency amount, base-currency valuation and the purchase FX snapshot. The journal source is unique to the receipt, so the same receipt cannot create a second journal.


## Goods receipt accounting

Migration `2026_12_01_000039_create_inventory_account_mappings_table` adds one inventory/GRNI account mapping per store. The mapping is configured by a Super Admin in the Native Accounting screen, once per store. If the mapping, open period, base-currency match or valid account is missing, receipt posting fails transactionally and stock/valuation changes roll back. The journal is posted in the same transaction as the goods receipt; no supplier invoice or payment is implied. Supplier invoice matching, AP aging and payment remain separate workflows.

## Shipment COGS implementation

Warehouse-backed order shipment now has a weighted-average COGS posting path. For each physical `order_shipped` movement, the service snapshots the source warehouse average cost, reduces inventory value, preserves the remaining average cost, records an immutable `inventory_cost_movements` audit row, and posts a balanced accounting journal (debit configured COGS / credit configured inventory). The movement, valuation change, journal, and allocation status are committed in the same database transaction. A missing cost basis, missing COGS account mapping, currency mismatch, or closed accounting period blocks shipment rather than silently dispatching unvalued goods.

Each store must configure an active posting inventory asset account and a distinct active posting COGS account (expense or cost class) in Admin → Accounting → Inventory account mappings. The phpMyAdmin installer includes the new schema.

## Explicit operational boundary (not production-ready for full COGS)

The current weighted-average implementation covers purchase receipts and warehouse-backed order shipment, but not every stock movement. Purchase receipts create immutable receipt valuation layers; shipments create immutable cost-movement audit rows. It does not yet calculate or post the cost/value movement for:

- saleable returns, quarantined returns, quarantine release, and scrapped returns; the product-level `return_scrapped` movement audit is now recorded for direct scrap receipts, but no warehouse valuation or scrap-loss journal is posted yet;
- inter-warehouse transfer dispatch and receipt (carrying-value handoff);
- cycle-count variances and manual warehouse allocation adjustments;
- opening warehouse balances and opening-cost imports.

These operations may update physical quantities and movement ledgers without updating inventory_value / average_unit_cost. The inventory-adjustment approval guard detects later physical movements by comparing the latest physical movement ID with last_valued_movement_id; this is a **staleness blocker**, not an automated valuation repair. Do not interpret a successful physical stock movement or a balanced goods-receipt journal as proof that COGS and inventory valuation are complete.

Until return, transfer and count valuation are implemented with immutable valuation records and appropriate accounting entries, deployments must treat inventory valuation as incomplete and must not rely on this module for complete gross margin, COGS, or warehouse carrying values. A future implementation must carry the source warehouse's weighted-average cost to the destination on transfer receipt, restore an appropriate cost on saleable returns, and route count/scrap variances to configured accounts. It must also include idempotency, currency/base-currency checks, open-period validation, and feature tests for each path.
