# ADR 0001: Use the Doctrine transport for Symfony Messenger

- Status: accepted
- Date: 2026-12-11
- Phase: 0

## Context

Ticket classification must happen asynchronously (PRD NFR1) and survive worker restarts and LLM
failures (PRD §8). AGENTS.md fixes the stack: Symfony Messenger with the Doctrine transport, no
Redis and no RabbitMQ. The project already runs PostgreSQL 16 for the domain data, and the
delivery budget is one working day.

## Decision

Use `symfony/doctrine-messenger` with the `messenger_messages` table in the existing PostgreSQL
database. Two transports share the table:

- `async`: normal classification messages.
- `failed`: messages that exhausted their handling, kept for inspection.

The table is created by a Doctrine migration. The DDL was generated with
`bin/console messenger:setup-transports` against PostgreSQL 16 and captured with `pg_dump`, so it
matches Symfony's own schema. `auto_setup` is disabled: schema changes belong in migrations.

The worker runs `messenger:consume async` and starts only after the `app` service is healthy, which
means migrations have already run.

## Alternatives considered

- **Synchronous handling.** Rejected: it violates NFR1 and makes LLM latency part of the request.
- **Redis transport.** Rejected by AGENTS.md, and it adds a second stateful service.
- **RabbitMQ / AMQP.** Rejected by AGENTS.md. It would add infrastructure the project does not
  need for one queue and one worker.
- **In-memory transport.** Rejected: messages are lost on restart and it cannot be used for the
  failure-mode tests.

## Consequences

- Messaging is at-least-once: a message can be delivered twice, so the handler and the database
  constraints must keep classification idempotent (PRD NFR2 and FR4).
- The worker polls PostgreSQL; at this scale the extra load is negligible, but it is not a
  high-throughput queue.
- Queue state is inside the same database as the domain data: a database outage stops both, and
  `/health` must report it (PRD FR11).
- The failure transport uses the same table with `queue_name = failed`; inspecting failed messages
  is a SQL query or `messenger:failed:show`.
