# Architecture

This document describes the system as it exists. Anything planned is explicitly marked as
planned and points to the PRD phase that will build it.

## Current state (Phase 1)

```mermaid
flowchart LR
  Client[Client] -->|HTTP :8080| App[app container<br/>Symfony 7.4 + PHP 8.3]
  App -->|Doctrine DBAL| DB[(db container<br/>PostgreSQL 16)]
  Worker[worker container] -->|Doctrine DBAL| DB
  Worker -->|polls| Q[(messenger_messages)]
  DB --- Q
```

- `app` runs Doctrine migrations, then PHP's built-in server with `public/index.php` as the
  front controller and router. Only port `8080` is published.
- `worker` starts after `app` is healthy and consumes the `async` Messenger transport. Nothing
  dispatches a message yet: Phase 2 adds the `ClassifyTicket` message and its handler.
- `db` stores `tickets`, `classifications`, `messenger_messages` and the migration metadata.

### Layers and dependencies

```
src/
├── Domain/            enums, entities, value objects, domain exceptions
├── Application/       use cases, filters, ports
└── Infrastructure/    Doctrine adapter, HTTP controllers, security subscriber
```

Dependencies point inward: `Infrastructure` depends on `Application`, and `Application` depends
on `Domain`. The Application layer never imports Doctrine.

- `Domain/Enum`: `Category`, `Priority`, `Language`, `TicketStatus` as backed enums.
- `Domain/Entity`: `Ticket` and `Classification` (Doctrine attributes live here; Doctrine is the
  persistence library, not a framework dependency of the use cases).
- `Domain/ValueObject/TicketContent`: validates `subject`/`body` and computes the payload hash.
- `Application/Ticket`: `CreateTicket`, `GetTicket`, `ListTickets`, `TicketFilter`, `TicketPage`,
  `CreateTicketResult`, `IdempotencyConflict`, and the `TicketRepository` port.
- `Infrastructure/Doctrine/DoctrineTicketRepository`: the only class that knows SQL.
- `Infrastructure/Http`: thin controllers and the response presenter.
- `Infrastructure/Security/ApiKeySubscriber`: rejects `/api` requests without a valid
  `X-API-Key`.

### Request flow: `POST /api/tickets`

1. `ApiKeySubscriber` compares the header with `API_KEY` using `hash_equals` and returns `401`
   on a missing or wrong key.
2. The controller requires `Idempotency-Key`, decodes a JSON object and validates the fields
   through `TicketContent`.
3. `CreateTicket` builds a `PENDING` ticket, hashes the payload and **attempts the insert first**.
4. On a unique violation on `idempotency_key`, the repository resets the Doctrine manager and
   returns `false`; the use case reads the row that won and compares hashes.
5. Same hash: `200 OK` with the existing id. Different hash: `409 Conflict`.
6. New ticket: `202 Accepted` with the id and a `Location` header.

The unique constraint, not a `SELECT` followed by an `INSERT`, is what guarantees one row per key.

### Request flow: reads and health

- `GET /api/tickets/{id}` returns the ticket and `classification: null` until Phase 2.
- `GET /api/tickets` applies `status`, `category` and `priority` filters with offset pagination
  and returns `{items, page, per_page, total}`.
- `GET /health` runs `SELECT 1` and returns `200` when the database answers, `503` otherwise.
  It does not require the API key.

### Data model

- `tickets`: `id` (UUID), `idempotency_key` (unique), `payload_hash`, `subject`, `body`, `status`,
  `created_at`, `updated_at`.
- `classifications`: `ticket_id` (primary key, foreign key, cascade delete), `category`,
  `priority`, `language`, `summary`, `method`, `provider`, `model`, `attempts`, `latency_ms`,
  `prompt_tokens`, `completion_tokens`, `created_at`. The table exists; nothing writes to it yet.

The `ticket_id` primary key is also the one-classification-per-ticket guarantee.

## Planned work

- Phase 2: the `LlmClient` port, OpenAI-compatible adapter, `FakeLlmClient`, `RulesClassifier`,
  the `ClassifyTicket` message and handler, schema validation, retry and fallback. `POST` will
  then dispatch the message, and tickets will reach `CLASSIFIED` or `FALLBACK`.
- Phase 3: failure-mode tests, hostile input tests, CI green.
- Phase 4: evaluation dataset and `bin/console app:eval`.
- Phase 5: k6 load test, OpenAPI, final documentation.

## Runtime configuration

- `DATABASE_URL`, `APP_SECRET`, `API_KEY`, `DEFAULT_URI` and `MESSENGER_TRANSPORT_DSN` come from
  environment variables. Docker Compose sets them for the containers; host tooling reads `.env`,
  which is not committed (only `.env.example` is).
- `composer.json` pins `config.platform.php` to `8.3`, matching the container image, while the
  host may run a newer PHP.
- `PHP_CLI_SERVER_WORKERS=8` makes the built-in server handle requests in parallel so the
  concurrency check exercises real concurrent inserts.
