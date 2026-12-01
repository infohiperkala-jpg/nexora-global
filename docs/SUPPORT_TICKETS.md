# Customer support tickets

Migration: `2026_12_01_000026_create_support_ticket_tables`.

- Customers can open a ticket, select a category and priority, add messages and attach evidence files.
- Each ticket has a unique reference, owner, assignee, status, priority, category and timestamps for latest reply, resolution and closure.
- Customer routes are scoped to the authenticated owner. Customers cannot open another account's ticket.
- Admin queue supports search by ticket number, subject or customer, plus status and priority filters.
- Admins can reply publicly or add internal notes. Internal notes are excluded from customer conversation queries and views.
- Admins can assign themselves on reply and update ticket status. Customer replies reopen non-closed tickets.
- Ticket documents use the same private digital archive disk and are linked to the ticket record. Customer-uploaded ticket evidence is marked customer-shared; admin attachments can remain private.
- Customer 360 shows recent tickets, links to conversations and displays ticket evidence. The global archive can filter support-ticket documents.

## Current boundaries

- No SLA timers/escalation rules, email/SMS notifications, canned responses, team assignment matrix, satisfaction surveys or external helpdesk integrations.
- Admin assignment currently defaults to the first responding administrator; dedicated assignment controls and granular support-agent roles are future work.
- Customer attachments are limited to 20 MB and the archive allowlist. Virus scanning and OCR are not included.
- This is an internal ticket module; loan/credit/installment management remains a separate future module.
