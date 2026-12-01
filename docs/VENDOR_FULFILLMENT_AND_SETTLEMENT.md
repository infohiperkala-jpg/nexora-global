# Vendor fulfillment and delivery settlement

## Workflow

1. A verified payment webhook changes the order to `paid` and creates one fulfillment record per store in the order. The fulfillment records are unique by order and store.
2. Each approved seller sees only fulfillment records belonging to their own stores at `/vendor/fulfillments`.
3. The seller records a carrier/delivery method, tracking reference and optional note. This changes the fulfillment from `awaiting_shipment` to `shipped`; it does not release funds.
4. An administrator reviews delivery evidence and confirms delivery at `/admin/fulfillments`.
5. The confirmation transaction locks the fulfillment, order and vendor, verifies a successful payment attempt, calculates the applicable commission, writes a balanced ledger journal and then marks the fulfillment delivered. The unique ledger source prevents a second settlement journal.

## Accounting entries

For each delivered store group, using the order currency:

- Debit `CUSTOMER_ORDER_LIABILITY` by the store group's gross order line total.
- Credit `VENDOR_PAYABLE` by the net amount after commission.
- Credit `PLATFORM_COMMISSION_REVENUE` by the commission amount.

Commission is calculated in integer basis points and rounded half-up to the smallest stored fractional unit (9 decimal places). No floating-point percentage arithmetic is used in the settlement calculation. Seller finance balances automatically reflect posted `VENDOR_PAYABLE` credits and become eligible for withdrawal through the existing finance module.

## Safety and scope boundaries

- A seller cannot confirm delivery or settle their own fulfillment. Only the administrator route can confirm delivery.
- A fulfillment can be shipped only for a paid order with a succeeded payment attempt.
- An order line without a store blocks fulfillment creation.
- Settlement is blocked unless the sum of all order line totals equals the order grand total. Shipping and tax are currently zero in checkout; they must be explicitly allocated before future shipping/tax amounts can be settled.
- The settlement arithmetic currently accepts up to 9 whole and 9 fractional digits per order line/order total. This is an explicit guard against integer overflow in the shared-hosting-safe integer arithmetic.
- Carrier names and tracking references are entered by the seller. No carrier API, tracking webhook, proof-of-delivery integration or automatic delivery detection is connected.
- Administrator delivery confirmation is a human-reviewed attestation, not an independently verified carrier event.
- This phase does not implement partial refunds, return deductions, chargeback reserves, shipping allocation, tax withholding, multi-currency conversion, split commission tiers or automatic payout.
- Payment provider adapters remain unconfigured by default. A real paid order requires a connected, verified provider webhook.

## Routes

- Seller: `GET /vendor/fulfillments`
- Seller: `POST /vendor/fulfillments/{fulfillment}/ship`
- Administrator: `GET /admin/fulfillments`
- Administrator: `POST /admin/fulfillments/{fulfillment}/delivered`

The phpMyAdmin installer includes migration `2026_11_30_000018_create_vendor_fulfillments_table`.
