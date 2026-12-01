# Dynamic workflow and status designer

## Administrator capabilities

The Super Admin can create workflow definitions for an entity key (for example `products`, `support_cases`, or `returns`) at `/admin/workflows`. Each workflow can define:

- A unique workflow code and entity type key.
- Custom statuses with a unique code, display label, color, sort order, initial/terminal flags and active state.
- Allowed directed transitions between statuses.
- An optional required role for each transition.
- An optional requirement for a human-entered transition note.
- Enable/disable controls for workflows and individual transitions.
- Audit-log records for workflow, status and transition configuration changes.

Status codes are stable machine identifiers; labels and colors are presentation metadata. The designer does not execute user-supplied PHP, SQL, Blade or JavaScript.

## Runtime engine

`App\\Services\\WorkflowEngine` provides two explicit operations:

- `start(workflowCode, entityType, entityId, actorId)` creates one workflow instance at the configured initial status. Repeated starts return the existing instance.
- `transition(instance, targetStatusId, actor, note)` locks the instance, checks the configured transition path, verifies optional role and note requirements, increments an optimistic version counter and appends a transition log.

Workflow instances are generic references by an allowlisted-style entity key and numeric entity ID; they do not dynamically instantiate arbitrary PHP model classes. The application service calling the engine must authorize access to the underlying business entity before starting or transitioning its workflow.

## Financial and domain safety boundary

This engine is a configurable workflow foundation. It is not yet wired to replace the hard-coded order, payment, fulfillment, return or vendor state machines. That separation is intentional: changing an order's display status must never mark a payment as settled, release a shipment, approve a refund or post a ledger journal. Each business module needs an explicit adapter that maps approved workflow transitions to its own domain invariants and side effects.

The engine itself does not move money, send messages or call providers. Financial provider confirmation and double-entry ledger services remain authoritative.

## Database and shared-hosting support

Migration `2026_11_30_000020_create_workflow_engine_tables.php` creates workflow definitions, statuses, transitions, runtime instances and append-only transition logs. The phpMyAdmin installer includes the matching MySQL 8 schema and migration record 020. No worker, Redis, Node build, Docker or external service is required.

## Verification and remaining work

Feature tests cover idempotent start, initial-state logging, allowed transitions, role and note enforcement, terminal completion and rejection of unconfigured transitions.

Not yet included: workflow designer edit/delete for workflow definitions, translation of labels, conditional rules based on entity data, scheduled transitions, notifications, visual drag-and-drop graph, per-entity adapter integration, and migration of existing legacy statuses into this engine.
