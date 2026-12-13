# TicketTriage

[![CI](https://github.com/Achraf-Rejouan/ticket-triage-symfony/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Achraf-Rejouan/ticket-triage-symfony/actions/workflows/ci.yml)

TicketTriage is an API-only Symfony service that classifies free-text support tickets into a
category, priority and language, and writes a one-line summary. The model is treated as an
unreliable dependency: its output is validated against a closed schema, a bad answer is
re-prompted once, transient failures are retried by Messenger, and a keyword-based rules
classifier takes over when the model cannot deliver. Classification is asynchronous and
idempotent, and every reported figure comes from a command whose raw output is stored in
`docs/evidence/`.

**Status: Phase 5, the final phase of the PRD.** The intake API, the asynchronous classification
pipeline, the PRD §8 failure-mode suite, a 120-ticket synthetic evaluation set,
`bin/console app:eval`, real-model evaluation runs at two timeouts, an end-to-end run through the
production path, a k6 load test, OpenAPI and the architecture document exist. The measured
results are below; what was not measured is under [Known limits](#known-limits).

Repository: <https://github.com/Achraf-Rejouan/ticket-triage-symfony>.

## What exists today

- Symfony 7.4 LTS, PHP 8.3 in containers, `declare(strict_types=1)` everywhere, PostgreSQL 16.
- Docker Compose stack with `app`, `worker` and `db`. The database has **no host port**; the app
  and worker reach it over the Compose network. The app serves the API with PHP's built-in server
  and eight server workers.
- Domain enums (`Category`, `Priority`, `Language`, `TicketStatus`, `ClassificationMethod`), the
  `Ticket` and `Classification` entities, and Doctrine migrations for both tables and the
  Messenger transport.
- `POST /api/tickets`, `GET /api/tickets/{id}`, `GET /api/tickets` (filters and pagination) and
  `GET /health`. The contract is in [`docs/openapi.yaml`](docs/openapi.yaml) and was checked
  against real responses in `docs/evidence/openapi-check.txt`.
- `X-API-Key` authentication for every `/api` route; `/health` is intentionally open.
- Idempotency enforced by a unique constraint on `idempotency_key`. The handler inserts first and
  reads the existing row only after the unique violation, so two concurrent requests cannot both
  create a ticket.
- Asynchronous classification through Messenger's Doctrine transport: `POST` dispatches
  `ClassifyTicket`, the `worker` container consumes it.
- An OpenAI-compatible `LlmClient` adapter (works with Ollama), a scripted `FakeLlmClient` for
  tests, and a keyword-based `RulesClassifier` baseline for French, English and Arabic.
- Schema validation against PRD §4, one re-prompt with the validation error, three transport
  retries with exponential backoff, and a rules fallback with status `FALLBACK`. One surrounding
  Markdown code fence is removed before validation; prose around it still fails.
- Provider, model, attempts, latency and token counts stored on every classification.
- A `failed` Messenger transport, and a listener that moves a ticket to `FAILED` when a message
  will not be retried. A worker killed mid-processing is recovered by transport redelivery.
- Failure-mode tests against the real database and transport: total LLM outage, a worker killed
  with `SIGKILL` mid-processing, hostile ticket text, and an unreachable database returning `503`.
- A 120-ticket synthetic dataset, a fixed-seed 30-ticket AI label check, and
  `bin/console app:eval --provider=rules|llm`, which writes accuracy, macro-F1, per-class
  precision/recall, the category confusion matrix, latency p50/p95 and provenance (provider,
  model, endpoint, timeout, date, commit, dataset sha256).
- `scripts/concurrency-check.sh`, `scripts/e2e-real-llm.sh` and `scripts/load.js` (k6).
- GitHub Actions workflow running lint, static analysis and tests against PostgreSQL 16. It is green
  on `main` ([run 49073945553](https://github.com/Achraf-Rejouan/ticket-triage-symfony/actions/runs/49073945553),
  1m1s); the first run, the checkout-action update and the raw `gh` output are recorded in
  [`docs/evidence/ci-first-run.md`](docs/evidence/ci-first-run.md).

## Quick start

```bash
cp .env.example .env          # host tooling only; the stack sets its own environment
docker compose up -d --build
curl -s http://localhost:8080/health
```

The API listens on <http://localhost:8080>. The local API key is `local-dev-key` by default
(`API_KEY` in `.env`); change it outside local use. The stack starts with the LLM configuration in
`.env`; with no reachable provider, the worker retries and then classifies with rules. Set
`LLM_BASE_URL=` (empty) to skip the provider entirely.

Stop the stack with `docker compose down`. Use `docker compose down -v` to also drop the database
volume.

## API examples

Create a ticket:

```bash
curl -i -X POST http://localhost:8080/api/tickets \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: local-dev-key' \
  -H 'Idempotency-Key: ticket-2026-0001' \
  -d '{"subject":"Printer down","body":"Nothing prints since this morning."}'
```

`202 Accepted` with `{"id": "<uuid>", "status": "PENDING"}` and a `Location` header. Repeating the
same key with the same payload returns `200 OK` and the existing ticket; reusing the key with a
different payload returns `409 Conflict`.

Read one ticket, list them, and check health:

```bash
curl -s -H 'X-API-Key: local-dev-key' http://localhost:8080/api/tickets/<uuid>
curl -s -H 'X-API-Key: local-dev-key' \
  'http://localhost:8080/api/tickets?status=CLASSIFIED&category=billing&priority=high&page=1&per_page=20'
curl -s http://localhost:8080/health
```

The list response is `{"items": [...], "page": 1, "per_page": 20, "total": 1}`, newest first.
`status`, `category`, `priority` and `page`/`per_page` are validated; unknown values return `400`.
`GET /api/tickets/{id}` returns the ticket with `classification: null` while it is `PENDING`.

Errors are JSON: `{"error": "..."}` with `401` (missing or wrong key), `400` (malformed request or
bad filter), `404` (unknown ticket), `409` (idempotency key reused with another payload) or `422`
(invalid ticket fields). A malformed UUID in the path does not match the route and returns
Symfony's framework `404` page rather than the JSON body; this is documented in the OpenAPI file.

Limits: `subject` is required and at most 255 characters; `body` is required and at most 20 000
characters; `Idempotency-Key` is required and at most 255 characters. Both fields are trimmed
before hashing and storage.

## How a ticket is classified

1. `POST /api/tickets` stores the ticket as `PENDING` and dispatches `ClassifyTicket` to the
   `async` transport. The response does not wait for the provider.
2. The worker calls the `LlmClient` port. The prompt puts the ticket text in a `<ticket>` block and
   tells the model that the block is data, not instructions (PRD NFR3).
3. `OutputValidator` checks the answer against PRD §4: the four enums and a summary of at most
   200 characters. Nothing is stored before it passes.
4. Invalid output is re-prompted **once** with the validator's message. A second invalid answer
   falls back to the rules classifier.
5. Timeout, HTTP 429 and 5xx are transient. The pipeline rethrows and Messenger retries three
   times, with delays of roughly 1 s, 2 s and 4 s. On the fourth delivery the pipeline falls back
   instead of throwing.
6. Rules results have `status: FALLBACK`, `method: rules`, and `provider`/`model` set to `null`.
   LLM results have `method: llm`. Both store `attempts`, `latency_ms` and token counts when the
   provider reported them.

## Using the local Ollama

The host's Ollama must not listen on `0.0.0.0`. On this machine it is bound to the docker0
address only, `172.17.0.1:11434`, through a systemd drop-in:

```bash
sudo mkdir -p /etc/systemd/system/ollama.service.d
sudo tee /etc/systemd/system/ollama.service.d/override.conf >/dev/null <<'EOF'
[Unit]
After=docker.service
Wants=docker.service

[Service]
Environment="OLLAMA_HOST=172.17.0.1:11434"
EOF
sudo systemctl daemon-reload
sudo systemctl restart ollama
```

`docker-compose.yml` maps `host.docker.internal` to `172.17.0.1` for both `app` and `worker`.
This is intentional: the Compose network gateway is `172.19.0.1`, so Docker's `host-gateway`
alias would point at the wrong host interface. Use the model from `.env` / `.env.example`:

```dotenv
LLM_BASE_URL=http://host.docker.internal:11434/v1
LLM_MODEL=qwen2.5:7b
LLM_TIMEOUT=10
```

`LLM_API_KEY` is optional (Ollama ignores it). Then rebuild and start:

```bash
docker compose up -d --build app worker
docker compose exec app curl -s http://host.docker.internal:11434/api/tags
```

To revert the host change:

```bash
sudo rm /etc/systemd/system/ollama.service.d/override.conf
sudo systemctl daemon-reload
sudo systemctl restart ollama
```

The service then returns to its packaged configuration (loopback only). The commands and their
output are recorded in `docs/evidence/ollama-setup.md`.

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
| `make eval` | rules evaluation; `make eval EVAL_PROVIDER=llm` for the real provider |
| `make e2e` | `scripts/e2e-real-llm.sh`: 120 tickets through the API with the real model |
| `make load` | k6 load test against the running stack (needs the `grafana/k6` image) |

`composer test` runs PHPUnit directly and needs a reachable database; use `make test` so the
suite executes inside the Compose network. The test bootstrap creates and migrates the
`app_test` database on the first run.

`make eval` runs the command in a one-off app container with `.git` and `docs/evidence/` mounted,
so the report records the commit and survives the container. The image excludes `.git`.

`make load` runs `docker run --rm -i --network symfony_default ... grafana/k6 run - < scripts/load.js`
with `RATE` and `DURATION` overridable. The measured run used `LLM_BASE_URL=` so every ticket took
the rules fallback path.

## Results

Every figure in this table links to the file in `docs/evidence/` that contains the command output,
date, commit and environment. The dataset is synthetic; see
[`data/eval/README.md`](data/eval/README.md).

| Measurement | Result |
|---|---|
| Quality gates (PHP 8.3.37, PHPUnit 12.5.48) | [77 tests, 396 assertions; PHPStan no errors; PHP-CS-Fixer 0 of 87 files](docs/evidence/phase-5.md) |
| CI on GitHub Actions | [green on `main`, run 49073945553, 1m1s](docs/evidence/ci-first-run.md) |
| Concurrency, one idempotency key | [50 parallel POSTs: 49× `200`, 1× `202`, one ticket row, one distinct id](docs/evidence/concurrency-check.txt) |
| Rules baseline (120 tickets) | [category 0.450 accuracy / 0.476 macro-F1 (54/120); priority 0.408 / 0.376 (49/120); language 1.000 / 1.000 (120/120)](docs/evidence/eval-rules.md) |
| AI label check, 30 tickets (not human) | [category 0.867, priority 0.867, language 1.000; same agent family as the labels, so weak and non-independent](docs/evidence/label-review-ai.md) |
| `qwen2.5:7b`, 10 s timeout, run 1 | [category 0.633 / 0.613 (76/120); priority 0.642 / 0.635 (77/120); language 0.967 / 0.983 (116/120); 4 provider errors; p50 7394.7 ms, p95 9709.7 ms; 906.9 s](docs/evidence/eval-llm-run-1.md) |
| `qwen2.5:7b`, 10 s timeout, run 2 | [category 0.633 / 0.613 (76/120); priority 0.642 / 0.635 (77/120); language 0.967 / 0.983 (116/120); 4 provider errors; p50 7397.8 ms, p95 9719.5 ms; 906.6 s](docs/evidence/eval-llm-run-2.md) |
| `qwen2.5:7b`, 30 s timeout | [category 0.658 / 0.625 (79/120); priority 0.675 / 0.662 (81/120); language 1.000 / 1.000 (120/120); 0 provider errors; p50 8245.5 ms, p95 10822.7 ms; 1028.2 s](docs/evidence/eval-llm-timeout-30s.md) |
| End-to-end, real model, production path | [120 posted, 120 `CLASSIFIED`, 0 `FALLBACK`, 0 `FAILED`, 0 Messenger retries, 0 lost; drain 1038.9 s](docs/evidence/e2e-real-llm.txt) |
| k6 load test, rules fallback | [301 POSTs at 10/s for 30 s; p50 35.15 ms, p95 38.88 ms, p99 44.70 ms; 0 % errors; queue drained 0.8 s after k6 exited](docs/evidence/load-test.txt) |

### Evaluation detail

`data/eval/tickets.jsonl` holds 120 synthetic tickets, 40 each in French, English and Arabic,
crossed over five categories and four priorities; the composition is re-counted in
[`docs/evidence/phase-5.md`](docs/evidence/phase-5.md). The prompt and the rules were not tuned on
this set, so the numbers are not a dev/test split result. The full per-class tables and confusion
matrices are in each report.

The 10-second runs show what the timeout costs: four requests per run ended without an answer, all
at the 10-second boundary. Ollama's journal confirms HTTP 500 at 10 s with a cancelled task, so
these are timeouts, not schema errors. The evaluation deliberately has no Messenger retry and no
rules fallback, so those four tickets count as wrong predictions. The 30-second run removed all
four failures and is reported separately; the 10-second reports are unchanged. No response in any
run needed fence stripping, and no response was invalid after validation.

The end-to-end run used the real model with `LLM_TIMEOUT=30` and the public API, not `app:eval`.
It posted the 120 tickets at 0.2 s intervals, waited for the queue to drain, and found 120
`CLASSIFIED` rows, zero retries, zero failed messages and zero lost tickets. The load test used an
empty `LLM_BASE_URL`, so it measures the intake API plus the rules fallback, not model throughput.
It is a single-CPU local setup and is not a capacity benchmark.

### Label review

`data/eval/REVIEW.md` is a fixed-seed sample of 30 tickets. It was checked by an **AI agent
(opencode, DeepSeek V4.1 Flash Free), not by a human**. The same agent family wrote the dataset
labels, so this is a weak, non-independent check. The per-field agreement between the agent's
answers and the dataset labels is category 26/30 (0.867), priority 26/30 (0.867) and language
30/30 (1.000). Eight tickets disagree on one field each; the ids, both labels and a one-line
reason are in `data/eval/REVIEW.md`, and the comparison is in
`docs/evidence/label-review-ai.md`. These are **AI-versus-dataset rates, not human agreement**.

No label in `data/eval/tickets.jsonl` was changed. The dataset sha256 is still
`d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360`, so the existing evaluation
reports remain valid for it. If a correction is approved later, the superseded reports move to
`docs/evidence/archive/` and the rules and LLM evaluations are re-run on the new hash.

## Known limits

- **The dataset is synthetic and model-labelled, and the label check is AI-only.** The 120
  tickets were written for this exercise, not sampled from real support traffic, so the scores
  describe that set only. A fixed-seed 30-ticket sample was checked by the same agent family that
  wrote the labels, not by a human; its agreement rates are weak and non-independent, and they are
  not human agreement. `FakeLlmClient` results are never reported as model performance.
- **One local 7B model on CPU.** `qwen2.5:7b` (7.6B parameters, `Q4_K_M`) ran on the host CPU
  through Ollama. Latency and accuracy are specific to that model, quantization and machine. No
  second model or hosted provider was compared.
- **The rules baseline detects language by script.** Its perfect language score is character-range
  detection, not understanding. Its category and priority scores are weak by design; it is a
  fallback, not a trained classifier.
- **There is no production traffic.** The end-to-end run posts the synthetic evaluation tickets,
  and the load test posts generated tickets. Neither is a production sample, and neither measures
  a real user population.
- **The app uses PHP's built-in server.** `php -S` with eight workers is a local development
  setup. It is not a production web server, and the load-test numbers apply to this setup only.
- **The 10-second timeout costs answers.** Four of 120 requests per run timed out and count as
  failures; the 30-second run had none. Production retries transient errors, but the evaluation
  does not, so its scores are a lower bound on delivered classifications rather than a simulation
  of the worker's retry path.
- **Redelivery has a 60-second window.** A worker killed mid-processing is recovered after at most
  about a minute, not instantly. A handler that legitimately ran longer than 60 seconds could be
  delivered twice; the LLM timeout is at most 30 seconds in the measured configurations.
- **A fallback is not retried later.** Once a ticket is `FALLBACK`, it stays that way; no
  background job re-classifies it with the LLM when the provider recovers.
- **The evaluation reports do not store per-ticket predictions.** The two 10-second runs produced
  identical aggregate scores and per-class tables; without row-level output this proves identical
  aggregation, not row-by-row equality.
- **Not measured:** a second model or provider, a hosted deployment, throughput under a GPU, the
  effect of Messenger retries on the four 10-second timeouts, independent human label agreement
  (the 30-ticket check is AI-only), and the behaviour of the system under real production traffic.

## Architecture decision records

- [`0001-messenger-doctrine-transport.md`](docs/adr/0001-messenger-doctrine-transport.md):
  why the Doctrine transport instead of Redis or RabbitMQ.
- [`0002-llm-client-port.md`](docs/adr/0002-llm-client-port.md): the `LlmClient` port, validation,
  fence stripping and `response_format`.
- [`0003-llm-fallback.md`](docs/adr/0003-llm-fallback.md): retry, re-prompt and the rules fallback.
- [`0004-idempotency.md`](docs/adr/0004-idempotency.md): the unique-constraint idempotency design.

## Documentation

- [`docs/PRD.md`](docs/PRD.md): requirements and delivery plan
- [`docs/architecture.md`](docs/architecture.md): components, flows and the data model
- [`docs/openapi.yaml`](docs/openapi.yaml): HTTP contract
- [`docs/adr/`](docs/adr/): architecture decision records
- [`docs/learning-notes.md`](docs/learning-notes.md): Symfony, Doctrine and Messenger constructs
- [`docs/backlog.md`](docs/backlog.md): ideas that are deliberately out of scope
- [`docs/evidence/`](docs/evidence/): raw command output backing every figure

## License

MIT, copyright 2026 Achraf Rejouan. See [`LICENSE`](LICENSE).
