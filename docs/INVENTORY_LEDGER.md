# Inventory movement ledger

The initial stock ledger records product opening quantities, vendor stock adjustments, order reservations and buyer-cancellation releases.

- Every movement stores a signed quantity change, before/after quantities, actor, timestamp, and optional source reference.
- Product stock is updated under a row lock in the same database transaction as its movement.
- Order reservation and release movements are source-idempotent by product, movement type and order-item reference.
- The ledger is append-only by application convention; no edit/delete interface is provided.
- Negative stock is rejected.
- The current phase retains the product-level stock counter as the fast availability projection.

Not yet implemented: product variants, multiple warehouses/locations, transfers, cycle counts, returns-to-stock policy, purchase receiving, lot/serial tracking, valuation/cost layers, and stock reservation expiry. Historical stock that predates this migration is not automatically fabricated; opening movements are recorded for new products and subsequent explicit adjustments.


## Product variants

- Sellers can define active variants with a unique per-product SKU, option key/value pairs, a display name, independent stock and a signed price adjustment.
- Variant stock is tracked separately while the parent product stock counter remains the aggregate availability projection.
- Introducing the first variant converts the previous product-level stock balance to zero and establishes variant opening balances; the conversion and opening movements are recorded.
- Cart lines reference the selected variant; checkout revalidates its active state and available stock, applies the variant price adjustment, and snapshots SKU/name/options/price onto the order line.
- Order reservation and buyer cancellation release update both the variant balance and aggregate product balance in one transaction.
- Changing variant stock requires a reason and writes an append-only inventory movement.
- Existing cart rows without variants cannot be checked out once the product requires an active variant.
- Price adjustment is a fixed numeric amount applied to each configured product currency; it is not FX-converted and sellers should configure products only where that shared adjustment is commercially valid. Per-currency variant overrides remain future work.

Not yet implemented: option-combination generation, variant-specific images/barcodes/weight/dimensions, per-currency variant overrides, bulk import/export, variant-level returns/restocking and warehouse/bin allocation.


## Multi-warehouse inventory foundation

- Vendors can create warehouses per active store, including code, name, country, city, address and timezone.
- Existing product or variant stock can be allocated to warehouse locations; the sum of allocations across warehouses cannot exceed the global product/variant stock projection.
- Transfer drafts are store-scoped and contain product/variant quantities. Dispatch locks the source warehouse, checks available stock and writes outbound warehouse ledger entries. Receipt locks the destination warehouse and writes inbound entries.
- Transfer states are draft → in_transit → received. A transfer cannot be dispatched twice or received before dispatch. Global product/variant stock remains unchanged during an internal warehouse transfer because ownership-level inventory does not change.
- Warehouse quantities and movements are kept in dedicated tables and do not masquerade as global inventory movements.

Scope boundary: checkout still reserves against the existing product/variant global stock projection and does not yet choose a warehouse or decrement warehouse-level balances. This foundation must not be interpreted as warehouse-aware order fulfillment or shipping allocation.


## Warehouse-aware order reservation and shipping

- When a store has active warehouses, tracked order lines reserve stock across its warehouse balances, preferring the default warehouse and then other active locations.
- A warehouse reservation increases reserved quantity without changing physical on-hand quantity. Available-to-promise is on-hand minus reserved.
- Checkout still decrements the global product/variant stock projection through the existing inventory ledger. If warehouse locations are configured but cannot cover the full order line, checkout fails transactionally.
- Buyer cancellation releases each warehouse reservation and restores the global product/variant projection.
- Seller shipment converts each reserved allocation into an outbound physical movement: on-hand and reserved quantities both decrease; the global product/variant projection is not decremented a second time.
- Stores without warehouse setup retain the legacy global-inventory behavior. No warehouse allocation is fabricated for historic orders.

The allocation table records order item, warehouse, quantity and reserved/shipped/released state. Warehouse movement rows separately record on-hand and reserved before/after values.


## Warehouse cycle counts

- Vendors can create a draft physical count for one active warehouse, capture counted quantities per product/variant, and review expected/count/variance before completion.
- A count line snapshots the system quantity when entered. Completion rejects stale lines if the stock changed after counting, preventing an old count from overwriting newer movements.
- Completion is transactional and locks the count, warehouse, product/variant and warehouse stock rows. It rejects counts below reserved quantities.
- Positive or negative variance posts to both the warehouse movement ledger and the global product/variant inventory movement ledger. Variant counts also update the parent product aggregate.
- A completed count is immutable through the application; there is no reopen/edit action.

Scope boundary: counts are manually keyed; barcode scanning, blind counts, count sheets, approvals, recount workflow, scheduled cycle-count plans and variance-threshold approvals are not included yet.
