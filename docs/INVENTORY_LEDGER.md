# Inventory movement ledger

The initial stock ledger records product opening quantities, vendor stock adjustments, order reservations and buyer-cancellation releases.

- Every movement stores a signed quantity change, before/after quantities, actor, timestamp, and optional source reference.
- Product stock is updated under a row lock in the same database transaction as its movement.
- Order reservation and release movements are source-idempotent by product, movement type and order-item reference.
- The ledger is append-only by application convention; no edit/delete interface is provided.
- Negative stock is rejected.
- The current phase retains the product-level stock counter as the fast availability projection.

Not yet implemented: product variants, multiple warehouses/locations, transfers, cycle counts, returns-to-stock policy, purchase receiving, lot/serial tracking, valuation/cost layers, and stock reservation expiry. Historical stock that predates this migration is not automatically fabricated; opening movements are recorded for new products and subsequent explicit adjustments.
