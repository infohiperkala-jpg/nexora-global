# Supplier purchasing and goods receiving

The vendor purchasing foundation adds store-scoped suppliers, purchase orders, approval, draft goods receipts and controlled posting into an active warehouse.

## Workflow

1. A vendor creates a supplier with a three-letter currency code.
2. A draft purchase order snapshots supplier currency, product/variant, ordered quantity and unit cost.
3. The vendor approves a non-empty order.
4. One or more draft receipts can be created against outstanding order lines and a warehouse.
5. Posting locks the receipt, order, warehouse, order lines and stock rows. It rechecks remaining ordered quantities and store ownership before changing inventory.
6. Each posted receipt increments warehouse on-hand quantity, product/variant global stock and both warehouse and global inventory movement ledgers. The order becomes partially received or received.

## Controls

- Purchase orders and receipts are scoped to the vendor's approved active store.
- Variants must belong to the selected product; products must belong to the store.
- A product/variant appears at most once in a purchase order; each order line appears at most once per receipt.
- Cumulative posted receipt quantity cannot exceed the ordered quantity. Draft receipts do not reserve quantity; competing drafts are revalidated when posted.
- Receipt posting is transactional and draft-only; a second post cannot duplicate stock.
- The receipt's warehouse must be active and owned by the same store.
- Currency and unit cost are recorded on purchase orders as source data. They are not yet inventory valuation entries.

## Deliberate limitations

This milestone does not create supplier invoices, accounts payable, GRNI/accrual journals, landed-cost allocation, tax calculation, payment runs, supplier statements, returns to suppliers, or weighted-average/FIFO valuation. No accounting journal is posted from a goods receipt until inventory valuation and liability account mapping are implemented and tested. The initial vendor form exposes one order line and one receipt line at a time; the database and validated request layer support up to 100 lines per document. No supplier integration is marked connected.
