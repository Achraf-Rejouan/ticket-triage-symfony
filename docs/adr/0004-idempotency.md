# ADR 0004: Idempotency through a unique constraint and insert-first handling

- Status: accepted
- Date: 2026-12-11
- Phase: 1

## Context

`POST /api/tickets` accepts an `Idempotency-Key`. PRD FR4 requires the same key and payload to
return the existing ticket, the same key with a different payload to return `409`, and NFR2
requires exactly one row per key even when requests arrive concurrently. A check-then-insert
sequence has a race window: two requests can both pass the check and both insert.

## Decision

1. `tickets.idempotency_key` has a database unique constraint (migration
   `Version20261211211220`).
2. The request path always **attempts the insert first**. There is no pre-check.
3. A `UniqueConstraintViolationException` means another request won the race. Doctrine closes
   the entity manager after a failed flush and PostgreSQL aborts the surrounding transaction, so
   the repository resets the Doctrine manager before reading again.
4. The use case reads the existing row by key and compares `payload_hash`, a SHA-256 of the
   trimmed `subject` and `body` encoded as JSON.
5. Same hash: replay the existing ticket with `200`. Different hash: `409 Conflict`.

## Alternatives considered

- **SELECT then INSERT.** Rejected: two concurrent requests can both see no row and both insert;
  the second one fails with a 500 unless the unique violation is also handled.
- **`INSERT ... ON CONFLICT DO NOTHING`.** Correct and race-free, but it requires hand-written
  SQL and bypasses the ORM mapping. The chosen approach keeps the domain object as the source of
  truth and still relies on the database for correctness.
- **A Redis lock around the key.** Rejected: adds a second stateful service for a problem the
  existing database already solves, and the lock can expire while the insert is still running.
- **Application-level uniqueness (`in_array` over a cache).** Rejected: not durable across
  processes and not enforced by the database.

## Consequences

- Correctness does not depend on timing; the unique constraint is the arbiter.
- A losing request performs one failed insert plus one `SELECT`. That is acceptable at this
  scale and is visible in the concurrency evidence.
- The hash is computed over trimmed values, so payloads that differ only by surrounding
  whitespace are treated as the same request.
- The `payload_hash` column is stored, so a conflict response needs no second parse of the
  original request.
- The repository must reset the Doctrine manager on the unique violation; the reset is isolated
  in `DoctrineTicketRepository::insert`.
