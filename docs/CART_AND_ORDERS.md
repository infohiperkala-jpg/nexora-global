# Cart and order foundation

## Included in phase 11

- Authenticated customers have a persistent cart per currency. A cart never mixes currency codes.
- Adding or changing an item resolves the current product price from the database; browser-submitted prices are never accepted.
- Products must be published, public and held by an active store. Product quantity rules (minimum and step) are enforced.
- Checkout rechecks product publication, price/currency, minimum quantity and inventory inside a database transaction with row locks.
- Tracked stock is decremented atomically when an order is placed. An unpaid pending order can be cancelled by its owner; cancellation restores tracked stock once because the status transition is guarded.
- Order lines retain product name, SKU, store, quantity, unit price, currency and line total snapshots. Later catalog edits do not rewrite these snapshots.
- Checkout accepts an idempotency UUID and stores it per customer to prevent ordinary duplicate submissions.
- Customers can list orders, inspect line snapshots and status history.

## Explicit boundaries

- This is a first checkout foundation, not a completed payment workflow. Orders remain `pending_payment`; no payment is captured or simulated.
- Shipping and tax totals are zero until their quote/rules modules are implemented. The interface states this.
- No automatic expiration for unpaid orders exists yet. The buyer or an authorized operations process must cancel them to release stock.
- Inventory is an integer product-level quantity. Decimal order quantities are supported only for products that do not track inventory.
- One order can contain products from multiple stores, but vendor sub-orders, seller fulfillment views, shipping groups, returns and refunds are not included yet.
- Guest carts, addresses, coupons, checkout agreements, fraud checks and notifications are future work.
- The checkout total currently uses PHP numeric arithmetic before persisting decimal snapshots. Before production financial use, add decimal-safe money arithmetic and currency-specific rounding tests.
- Row-level locking behavior must be validated on the production MySQL/InnoDB version. SQLite tests do not prove MySQL concurrency behavior.

## Routes

- `GET /cart`
- `POST /cart/items`
- `PUT /cart/items/{item}`
- `DELETE /cart/items/{item}`
- `POST /cart/checkout`
- `GET /account/orders`
- `GET /account/orders/{order}`
- `POST /account/orders/{order}/cancel`

All routes require authentication. Order reads and cancellation are restricted to the owning customer.
