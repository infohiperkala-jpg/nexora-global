# Vendor fulfillment workflow adapter

The optional generic workflow engine now mirrors each seller fulfillment independently.

## Configuration

Create an active workflow definition at `/admin/workflows` with:
- Code: `vendor_fulfillment_lifecycle`
- Entity type: `vendor_fulfillment`
- Initial active status: `awaiting_shipment`

Add active statuses with domain-matching codes such as `shipped` and `delivered`, then configure explicit directed transitions. Labels, colors, ordering, terminal flags, optional role gates and required notes remain administrator-configurable.

## Integrated events

- When a verified payment opens a per-store fulfillment, its initial state is mirrored after the surrounding transaction commits.
- When the authorized seller marks their own fulfillment shipped, the shipped state is mirrored after commit.
- When an administrator confirms delivery, the delivered state is mirrored after the delivery and balanced vendor-settlement journal transaction commits.

## Safety boundaries

- The `vendor_fulfillments` row remains authoritative for shipment state.
- The adapter never changes fulfillment status, carrier/tracking data, order status, payment state or ledger entries.
- Only the existing seller service can mark a fulfillment shipped, after checking ownership, paid order and successful payment.
- Only the existing administrator confirmation service can mark it delivered and post the vendor payable/commission journal. A workflow transition cannot release funds.
- The initial configured status must be exactly `awaiting_shipment`. Missing or disabled workflow configuration/paths safely leaves the mirror unchanged and does not block the business transaction.
- Adapter exceptions are logged with fulfillment ID and exception class only.
- Each store in a multi-vendor order has its own independent workflow instance.

## Not included yet

Carrier API/webhook verification, automatic delivery detection, buyer proof-of-delivery, returns/refunds, workflow notifications, and workflow history presentation on the vendor/admin screens remain outstanding.
