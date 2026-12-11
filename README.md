# TicketTriage

TicketTriage classifies free-text support tickets (category, priority, language, summary) with
an LLM that is treated as an unreliable dependency: output is validated, retried and replaced by
a rules-based fallback when it fails. Classification is asynchronous, idempotent and measured
against a labelled evaluation set.

**Status: Phase 1.** The intake API exists: tickets are validated, stored and read back, with API
key authentication and database-enforced idempotency. Classification itself does not exist yet,
so tickets stay `PENDING`. See `docs/PRD.md` §11 for the plan.

## What exists today

- Symfony 7.4 LTS, PHP 8.3 in containers, `declare(strict_types=1)` everywhere.
- Docker Compose stack with `app`, `worker` and `db` (PostgreSQL 16). The database has **no host
  port**; the app and worker reach it over the Compose network.
- Domain enums (`Category`, `Priority`, `Language`, `TicketStatus`), the `Ticket` and
  `Classification` entities, and Doctrine migrations for both tables and the Messenger transport.
- `POST /api/tickets`, `GET /api/tickets/{id}`, `GET /api/tickets` (filters and pagination) and
  `GET /health`.
- `X-API-Key` authentication for every `/api` route; `/health` is intentionally open.
- Idempotency enforced by a unique constraint on `idempotency_key`. The handler inserts first and
  reads the existing row only after the unique violation, so two concurrent requests cannot both
  create a ticket.
- PHPUnit integration tests against the real PostgreSQL database (21 tests): lifecycle,
  authentication, idempotency, validation and health.
- `scripts/concurrency-check.sh` fires 50 parallel requests with one key and reports the row
  count and the distinct ticket ids returned.
- GitHub Actions workflow running lint, static analysis and tests against PostgreSQL 16. **It has
  not been executed on GitHub yet.**

## Quick start

```bash
cp .env.example .env          # host tooling only; the stack sets its own environment
docker compose up -d --build
curl -s http://localhost:8080/health
```

The API listens on <http://localhost:8080>. The local API key is `local-dev-key` by default
(`API_KEY` in `.env`); change it outside local use.

Stop the stack with `docker compose down`. Use `docker compose down -v` to also drop the database
volume.

## Using the API

Create a ticket:

```bash
curl -i -X POST http://localhost:8080/api/tickets \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: local-dev-key' \
  -H 'Idempotency-Key: ticket-2026-0001' \
  -d '{"subject":"Printer down","body":"Nothing prints since this morning."}'
```

`202 Accepted` with `{"id": "<uuid>", "status": "PENDING"}` and a `Location` header. Repeating
the same key with the same payload returns `200 OK` and the existing ticket; reusing the key with
a different payload returns `409 Conflict`.

Read one ticket or list them:

```bash
curl -s -H 'X-API-Key: local-dev-key' http://localhost:8080/api/tickets/<uuid>
curl -s -H 'X-API-Key: local-dev-key' \
  'http://localhost:8080/api/tickets?status=PENDING&category=billing&priority=high&page=1&per_page=20'
```

The list response is `{"items": [...], "page": 1, "per_page": 20, "total": 1}`, newest first.
`status`, `category`, `priority` and `page`/`per_page` are validated; unknown values return `400`.

Errors are JSON: `{"error": "..."}` with `401` (missing or wrong key), `400` (malformed request or
bad filter), `404` (unknown ticket) or `422` (invalid ticket fields).

Limits: `subject` is required and at most 255 characters, `body` is required and at most 20 000
characters, `Idempotency-Key` is required and at most 255 characters. Both fields are trimmed
before hashing and storage.

## Commands

| Command | Purpose |
|---|---|
| `docker compose up -d --build` / `make up` | start app, worker and database |
| `composer lint` / `make lint` | PHP-CS-Fixer in dry-run mode |
| `composer analyse` / `make analyse` | PHPStan level 6 |
| `make test` | PHPUnit in the app container, against the real PostgreSQL test database |
| `make concurrency` | 50 parallel POSTs with one idempotency key |
| `make console` | `bin/console` inside the app container |
| `make migrate` | Doctrine migrations inside the app container |

`composer test` runs PHPUnit directly and needs a reachable database; use `make test` so the
suite executes inside the Compose network. The test bootstrap creates and migrates the
`app_test` database on the first run.

`make eval` and `make load` are placeholders that refuse to run until their phases (PRD §11)
build them.

## Tests and measured evidence

Tests use the real PostgreSQL service, not a mock or SQLite. The database is derived from
`DATABASE_URL` with the `_test` suffix from `config/packages/doctrine.yaml`.

The concurrency check was run against the stack with 8 PHP built-in server workers:

```text
$ ./scripts/concurrency-check.sh
...
     49 200
      1 202
Distinct ticket id count: 1
Ticket rows in the database for this key: 1
```

The raw output, date, commit and environment are in `docs/evidence/concurrency-check.txt`.

## Known limits

- **`POST /api/tickets` does not enqueue `ClassifyTicket` yet.** FR1's enqueue half, FR5 to FR9
  (LLM pipeline, validation, retry, fallback) and the worker's handler arrive in Phase 2.
  A created ticket therefore stays `PENDING` forever for now.
- `GET /health` is unauthenticated so an orchestrator can probe it without a secret. Every
  `/api` route requires `X-API-Key`.
- The GitHub Actions workflow is committed but has not run on GitHub; CI is not proven green.
- The container runs PHP's built-in development server with 8 workers. It is a local development
  setup, not a production web server.
- The app image includes dev dependencies so tests can run inside the container.
- Host PHP is 8.5 while the containers pin PHP 8.3. Composer's `platform.php` is set to `8.3`, so
  `composer.lock` matches the container.
- No evaluation or load-test figures exist yet. Anything not measured is reported as "not
  measured".

## Documentation

- `docs/PRD.md`: requirements and delivery plan
- `docs/architecture.md`: current components and planned layers
- `docs/adr/`: architecture decision records
- `docs/learning-notes.md`: notes on the Symfony/Doctrine/Messenger constructs used
- `docs/backlog.md`: ideas that are deliberately out of scope
- `docs/evidence/`: raw command output backing every reported figure
