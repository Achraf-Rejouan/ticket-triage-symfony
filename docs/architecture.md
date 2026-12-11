# Architecture

This document describes the system as it exists. Anything planned is explicitly marked as
planned and points to the PRD phase that will build it.

## Current state (Phase 0)

```mermaid
flowchart LR
  Client[Client] -->|HTTP :8080| App[app container<br/>Symfony 7.4 + PHP 8.3]
  App -->|Doctrine DBAL| DB[(db container<br/>PostgreSQL 16)]
  Worker[worker container] -->|Doctrine DBAL| DB
  Worker -->|polls| Q[(messenger_messages)]
  DB --- Q
```

- `app` runs Doctrine migrations, then PHP's built-in server with `public/index.php` as the
  front controller and router. The database is not published on a host port; only `8080` is.
- `worker` starts after `app` is healthy and consumes the `async` Messenger transport. Both
  `async` and `failed` use the `messenger_messages` table.
- The transport table is created by a Doctrine migration whose DDL was generated with
  `messenger:setup-transports` against PostgreSQL 16 (see ADR 0001).
- There are no routes yet. Every request receives a 404 until Phase 1 adds controllers.

## Planned layers (Phases 1 to 5)

The code will be organised as a hexagonal-lite structure under `src/`, with dependencies pointing
inward:

- `Domain/`: entities, value objects (`Category`, `Priority`, `Language` as backed enums), the
  `Classification` result and domain exceptions. No framework imports.
- `Application/`: use cases, Messenger messages and handlers, and the ports `LlmClient` and
  `Classifier`.
- `Infrastructure/`: Doctrine repositories, `OpenAiCompatibleLlmClient`, `FakeLlmClient`,
  `RulesClassifier`, controllers and listeners.

The request flow planned for Phase 1 and Phase 2:

1. `POST /api/tickets` validates the API key and payload, stores a `PENDING` ticket, dispatches
   `ClassifyTicket` and returns `202`.
2. The worker consumes the message, calls the `LlmClient` port and validates the raw output.
3. Invalid output is re-prompted once; transient failures are retried with backoff; when retries
   are exhausted the `RulesClassifier` produces the fallback classification.
4. The result and its metadata (provider, model, attempts, latency, tokens) are stored, and the
   ticket becomes `CLASSIFIED` or `FALLBACK`.
5. `GET /api/tickets/{id}` and `GET /api/tickets` expose the stored data.

None of these steps is implemented yet.

## Runtime configuration

- `DATABASE_URL`, `APP_SECRET`, `DEFAULT_URI` and `MESSENGER_TRANSPORT_DSN` come from environment
  variables. Docker Compose sets them for the containers; host tooling reads `.env`, which is not
  committed (only `.env.example` is).
- `composer.json` pins `config.platform.php` to `8.3`, matching the container image, while the
  host may run a newer PHP.
