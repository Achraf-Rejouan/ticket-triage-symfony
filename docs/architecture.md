# Architecture

This document describes the system as it exists. Anything planned is explicitly marked as
planned and points to the PRD phase that will build it.

## Current state (Phase 5)

```mermaid
flowchart LR
  Client[Client] -->|HTTP :8080| App[app container<br/>Symfony 7.4 + PHP 8.3]
  K6[k6 container<br/>scripts/load.js] -->|HTTP :8080| App
  E2E[scripts/e2e-real-llm.sh] -->|POST /api/tickets| App
  App -->|Doctrine DBAL| DB[(db container<br/>PostgreSQL 16)]
  App -->|dispatch ClassifyTicket| Q[(messenger_messages)]
  Worker[worker container] -->|consume async| Q
  Worker -->|Doctrine DBAL| DB
  Worker -->|HTTP chat completions| LLM[OpenAI-compatible provider<br/>or local Ollama]
  Worker -->|after retries| Failed[(failed transport)]
  Eval[bin/console app:eval] -->|direct HTTP| LLM
  Eval -->|reads| Dataset[(data/eval/tickets.jsonl)]
  DB --- Q
```

- `app` runs Doctrine migrations, then PHP's built-in server with `public/index.php` as the
  front controller and router, using eight server workers (`PHP_CLI_SERVER_WORKERS=8`). Only port
  `8080` is published.
- `worker` starts after `app` is healthy and consumes the `async` Messenger transport. It runs the
  classification pipeline and the rules fallback.
- `db` stores `tickets`, `classifications`, `messenger_messages` (async and failed queues) and the
  migration metadata.
- The LLM is optional. An empty `LLM_BASE_URL` makes the adapter raise a permanent error, and the
  worker classifies with rules instead.
- `k6` is not a Compose service. The load test joins the `symfony_default` network with
  `docker run --rm -i --network symfony_default grafana/k6 run - < scripts/load.js`, so it reaches
  `http://app:8080` without publishing another port.
- `scripts/e2e-real-llm.sh` drives the public HTTP API and reads the database for status counts; it
  does not import application code.

### Layers and dependencies

```
src/
├── Domain/            enums, entities, value objects, domain exceptions
├── Application/       use cases, Messenger messages and handlers, ports, pipeline
└── Infrastructure/    Doctrine adapter, HTTP controllers, LLM adapters, rules baseline, Messenger glue
```

Dependencies point inward: `Infrastructure` depends on `Application`, and `Application` depends
on `Domain`. The Application layer never imports Doctrine or Symfony HttpClient.

- `Domain/Enum`: `Category`, `Priority`, `Language`, `TicketStatus`, `ClassificationMethod`.
- `Domain/Entity`: `Ticket` and `Classification` (Doctrine attributes live here; Doctrine is the
  persistence library, not a framework dependency of the use cases).
- `Domain/ValueObject`: `TicketContent` (validates and trims `subject`/`body`, computes the
  payload hash) and `ClassificationResult` (the validated PRD §4 fields).
- `Application/Ticket`: `CreateTicket`, `GetTicket`, `ListTickets`, `TicketFilter`, `TicketPage`,
  `CreateTicketResult`, `IdempotencyConflict`, `ClassifyTicketDispatcher` and the
  `TicketRepository` port.
- `Application/Classification`: the `LlmClient` and `Classifier` ports, `PromptBuilder`,
  `JsonCodeFence`, `OutputValidator`, `ClassificationPipeline`, `ClassificationOutcome`,
  `RawLlmOutput` and the transient/permanent/invalid-output exceptions.
- `Application/Message`: `ClassifyTicket` and `ClassifyTicketHandler`.
- `Application/Evaluation`: `LabeledTicket`, `TicketPrediction`, `RunResult`, `Scorer` (accuracy,
  macro-F1, per-class precision/recall), `ConfusionMatrix`, `Latency`, `EvaluationRunner`,
  `EvaluationReport` and `EvaluationReportWriter`.
- `Infrastructure/Doctrine/DoctrineTicketRepository`: the only class that knows SQL.
- `Infrastructure/Http`: thin controllers (`TicketController`, `HealthController`) and
  `TicketPresenter`, which shapes every ticket response in one place.
- `Infrastructure/Llm`: `OpenAiCompatibleLlmClient` and the test-only `FakeLlmClient`.
- `Infrastructure/Classification/RulesClassifier`: the keyword baseline.
- `Infrastructure/Messenger`: `MessengerClassifyTicketDispatcher`, `RetryCountMiddleware` and
  `MarkTicketFailedListener`.
- `Infrastructure/Evaluation`: `JsonlTicketLoader`, `GitRevision` and `MarkdownReportWriter`.
- `Command/EvaluateCommand`: `app:eval`, which refuses `FakeLlmClient` and writes to
  `docs/evidence/` by default.
- `Infrastructure/Security/ApiKeySubscriber`: rejects `/api` requests without a valid
  `X-API-Key`.
- `docs/openapi.yaml`: the HTTP contract, checked against real responses in
  `docs/evidence/openapi-check.txt`.

### Request flow: `POST /api/tickets`

1. `ApiKeySubscriber` compares the header with `API_KEY` using `hash_equals` and returns `401`
   on a missing or wrong key. The check runs before the controller, so a bad key wins over a
   missing body or idempotency header.
2. The controller requires `Idempotency-Key` (after trimming, at most 255 characters), decodes a
   JSON object (`400` otherwise) and validates the fields through `TicketContent` (`422`
   otherwise).
3. `CreateTicket` builds a `PENDING` ticket, hashes the trimmed payload and **attempts the insert
   first**.
4. On a unique violation on `idempotency_key`, the repository resets the Doctrine manager and
   returns `false`; the use case reads the row that won and compares hashes.
5. Same hash: `200 OK` with the existing id. Different hash: `409 Conflict`.
6. New ticket: dispatch `ClassifyTicket` through the `async` transport, then `202 Accepted` with
   the id and a `Location` header. A replayed request does not dispatch a second message.

The unique constraint, not a `SELECT` followed by an `INSERT`, is what guarantees one row per key.

### Classification flow: `ClassifyTicket`

1. The worker receives the message. `RetryCountMiddleware` adds the previous delivery count from
   the `RedeliveryStamp` as a handler argument.
2. `ClassifyTicketHandler` loads the ticket and stops if it is missing or no longer `PENDING`
   (an idempotent redelivery).
3. `ClassificationPipeline` builds the prompt (`<ticket>` data block, JSON-only instructions) and
   calls the `LlmClient` port.
4. `OutputValidator` strips at most one surrounding Markdown fence, parses the JSON and validates
   the answer. Invalid output triggers exactly one re-prompt carrying the validation message; a
   second failure goes to rules.
5. `TransientLlmError` is rethrown, so the transport retries with 1 s, 2 s and 4 s delays. On the
   fourth delivery (`retryCount >= 3`) the pipeline goes to rules instead of throwing.
   `PermanentLlmError` (including an empty `LLM_BASE_URL`) goes to rules immediately.
6. The handler creates the `Classification`, sets `CLASSIFIED` or `FALLBACK`, and saves both rows
   in one flush.
7. If the pipeline itself throws, the message is retried and then sent to the `failed` transport.
   `MarkTicketFailedListener` moves a ticket that will not be retried from `PENDING` to `FAILED`.

### Evaluation flow: `app:eval`

1. `JsonlTicketLoader` validates every row of `data/eval/tickets.jsonl` before any prediction, so a
   malformed label fails the command instead of producing partial numbers.
2. `EvaluationRunner` runs either `RulesClassifier` (baseline) or the real `LlmClient` directly.
   The LLM path does one validation and one re-prompt; it has no Messenger retry and no rules
   fallback, so a failure stays a failure.
3. `Scorer` and `ConfusionMatrix` compute the metrics over all 120 rows. A null prediction is
   counted as wrong rather than dropped.
4. `MarkdownReportWriter` writes provenance, per-class tables, the category matrix, run counters
   and nearest-rank latency percentiles. `GitRevision` reads the hash without shelling out, so the
   image mounts `.git` read-only for the run.

### Load test flow: `scripts/load.js`

1. k6 runs a `constant-arrival-rate` scenario (default 10 iterations/s for 30 s) against
   `http://app:8080` on the Compose network.
2. Every iteration sends a unique `Idempotency-Key`, a valid `X-API-Key` and a fresh ticket body,
   then checks the `202` status and the presence of an `id`.
3. The script measures only the HTTP intake. Classification happens asynchronously, so the queue
   is drained separately by polling `tickets.status` and `messenger_messages`.
4. The measured run used an empty `LLM_BASE_URL`, which sends every ticket through the permanent
   error path to `RulesClassifier`. The numbers therefore describe the intake API and the rules
   fallback, not model latency.

### End-to-end flow: `scripts/e2e-real-llm.sh`

1. Starts `app`, `worker` and `db` with `LLM_TIMEOUT=30` and the real Ollama endpoint.
2. Truncates the local tables, POSTs the 120 evaluation tickets at 0.2 s intervals with distinct
   idempotency keys, and waits until no ticket is `PENDING` and the `async` queue is empty.
3. Reports status counts, classification methods, attempts, provider/model and the worker log.
4. It is a correctness check on a single CPU, not a throughput benchmark.

### Request flow: reads and health

- `GET /api/tickets/{id}` returns the ticket and its classification, or `classification: null`
  while the ticket is still `PENDING`. The route only matches a UUID; a malformed segment is a
  framework `404` page, while a well-formed unknown UUID returns JSON `{"error":"Ticket not found."}`.
- `GET /api/tickets` applies `status`, `category` and `priority` filters with offset pagination
  and returns `{items, page, per_page, total}`, newest first.
- `GET /health` runs `SELECT 1` and returns `200` when the database answers, `503` otherwise.
  It does not require the API key.

### Data model

- `tickets`: `id` (UUID primary key), `idempotency_key` (unique index), `payload_hash`, `subject`
  (255), `body` (text), `status`, `created_at`, `updated_at`.
- `classifications`: `ticket_id` (primary key, foreign key to `tickets.id`, cascade delete),
  `category`, `priority`, `language`, `summary`, `method`, `provider`, `model`, `attempts`,
  `latency_ms`, `prompt_tokens`, `completion_tokens`, `created_at`. The worker writes one row per
  classified ticket; `provider`/`model` are `null` for a rules result.
- `messenger_messages`: Messenger's Doctrine transport, with an index on
  `(queue_name, available_at, delivered_at, id)`. The `async` and `failed` queues share the table
  and are separated by `queue_name`.

The `ticket_id` primary key is also the one-classification-per-ticket guarantee.

## Planned work

- Phase 0 to 4 completed: scaffold, intake API, classification pipeline and failure modes,
  synthetic dataset and evaluation runs. The raw evidence is in `docs/evidence/phase-0.md` to
  `phase-4.md`.
- Phase 5 completed: the 30-second LLM run, the end-to-end run through the production path, the k6
  load test, OpenAPI, this architecture document and the README audit. Evidence is in
  `docs/evidence/phase-5.md`, `eval-llm-timeout-30s.md`, `e2e-real-llm.txt` and `load-test.txt`.
- Not planned: a second model or provider, a hosted deployment, a retraining loop, and a
  re-classification job for tickets that ended as `FALLBACK`.

## Runtime configuration

- `DATABASE_URL`, `APP_SECRET`, `API_KEY`, `DEFAULT_URI` and `MESSENGER_TRANSPORT_DSN` come from
  environment variables. Docker Compose sets them for the containers; host tooling reads `.env`,
  which is not committed (only `.env.example` is).
- `LLM_BASE_URL`, `LLM_MODEL`, `LLM_API_KEY` and `LLM_TIMEOUT` configure the OpenAI-compatible
  adapter. An empty base URL is valid and selects the rules fallback.
- `composer.json` pins `config.platform.php` to `8.3`, matching the container image, while the
  host may run a newer PHP.
- `PHP_CLI_SERVER_WORKERS=8` makes the built-in server handle requests in parallel so the
  concurrency check and the load test exercise real concurrent requests.
- The async transport sets `check_delayed_interval: 1000` so PostgreSQL checks delayed retry
  messages every second instead of every 60 seconds.
- The async transport sets `redeliver_timeout: 60` so a message delivered to a worker that dies is
  offered again within a minute. The `when@test` block overrides it to 2 seconds for the
  killed-worker test.
- The host's Ollama listens on `172.17.0.1:11434` only. Both Compose services map
  `host.docker.internal` to that address, because the Compose gateway is `172.19.0.1` and Docker's
  `host-gateway` alias would resolve to the wrong interface. Setup and revert steps are in the
  README and `docs/evidence/ollama-setup.md`.
