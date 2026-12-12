# TicketTriage

TicketTriage classifies free-text support tickets (category, priority, language, summary) with
an LLM that is treated as an unreliable dependency: output is validated, retried and replaced by
a rules-based fallback when it fails. Classification is asynchronous, idempotent and measured
against a labelled evaluation set.

**Status: Phase 4.** The intake API, the asynchronous classification pipeline, the PRD §8
failure-mode suite, a 120-ticket evaluation set and `bin/console app:eval` exist. A ticket is
classified by an OpenAI-compatible LLM, its output is validated, a bad answer is re-prompted once,
transient errors are retried by Messenger, and the rules classifier takes over when the LLM cannot
deliver. A killed worker is recovered by transport redelivery. Tickets reach `CLASSIFIED`,
`FALLBACK` or `FAILED`. Both the rules baseline and a real local `qwen2.5:7b` have been measured;
the reports are in `docs/evidence/`. See `docs/PRD.md` §11 for the plan.

## What exists today

- Symfony 7.4 LTS, PHP 8.3 in containers, `declare(strict_types=1)` everywhere.
- Docker Compose stack with `app`, `worker` and `db` (PostgreSQL 16). The database has **no host
  port**; the app and worker reach it over the Compose network.
- Domain enums (`Category`, `Priority`, `Language`, `TicketStatus`, `ClassificationMethod`), the
  `Ticket` and `Classification` entities, and Doctrine migrations for both tables and the Messenger
  transport.
- `POST /api/tickets`, `GET /api/tickets/{id}`, `GET /api/tickets` (filters and pagination) and
  `GET /health`.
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
  will not be retried.
- Transport redelivery after 60 seconds: a worker killed after receiving a message leaves the row
  in `messenger_messages`, and the next worker picks it up.
- Failure-mode tests against the real database and transport: total LLM outage, a worker killed
  with `SIGKILL` mid-processing, hostile ticket text, and an unreachable database returning `503`.
- PHPUnit tests against the real PostgreSQL database and the real Messenger transport (77 tests):
  lifecycle, authentication, idempotency, validation, health, classification flows, the §8
  failure modes, and hand-computed metric examples. The failure-mode mapping is in
  `docs/evidence/failure-mode-coverage.md`.
- `data/eval/tickets.jsonl`: 120 synthetic tickets (40 each in French, English and Arabic, fully
  crossed over the five categories and four priorities). `data/eval/README.md` states the origin
  and the label definitions; `data/eval/REVIEW.md` is the owner's fixed-seed review sample.
- `bin/console app:eval --provider=rules|llm` writes a Markdown report with accuracy, macro-F1,
  per-class precision/recall, the category confusion matrix, latency p50/p95 and provenance
  (provider, model, endpoint, timeout, date, commit, dataset sha256). It refuses to evaluate
  `FakeLlmClient`.
- `scripts/concurrency-check.sh` fires 50 parallel requests with one key and reports the row
  count and the distinct ticket ids returned.
- GitHub Actions workflow running lint, static analysis and tests against PostgreSQL 16, with the
  Messenger and LLM environment variables the test kernel needs. **It has not been executed on
  GitHub yet.**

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

With `LLM_BASE_URL` empty (clear it in `.env`), the adapter raises a permanent error and every
ticket is classified by the rules baseline. That is how the system satisfies NFR5. To use the
local Ollama on this machine:

```bash
# 1. Bind Ollama to docker0 only, never 0.0.0.0.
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

# 2. Point the containers at the docker0 address. The compose network gateway
#    is 172.19.0.1, so host-gateway would point at the wrong host address.
#    This is set by extra_hosts in docker-compose.yml.
# 3. Use the model from .env / .env.example:
LLM_BASE_URL=http://host.docker.internal:11434/v1
LLM_MODEL=qwen2.5:7b

docker compose up -d app worker
docker compose exec app curl -s http://host.docker.internal:11434/api/tags
```

`LLM_API_KEY` is optional (Ollama ignores it); `LLM_TIMEOUT` defaults to 10 seconds. The variables
are passed to both `app` and `worker` by `docker-compose.yml`.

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
| `k6 run scripts/load.js` | load test (PRD Phase 5, not available yet) |

`composer test` runs PHPUnit directly and needs a reachable database; use `make test` so the
suite executes inside the Compose network. The test bootstrap creates and migrates the
`app_test` database on the first run.

`make eval` runs the command in a one-off app container with `.git` and `docs/evidence/` mounted,
so the report records the commit and survives the container. The image excludes `.git`.

## Tests and measured evidence

Tests use the real PostgreSQL service, not a mock or SQLite. The database is derived from
`DATABASE_URL` with the `_test` suffix from `config/packages/doctrine.yaml`. Classification flow
tests also use the real Doctrine Messenger transport and a real `Worker`; only the external LLM is
replaced by `FakeLlmClient`, which is what makes the retry timings deterministic.

At the Phase 4 commit the suite reported:

```text
OK (77 tests, 396 assertions)
```

The worker-level tests cover: valid output, one re-prompt, rules fallback after two invalid
answers, a transient error recovered by the transport, exhausted retries falling back, a total
outage across several tickets, a worker killed with `SIGKILL` and recovered by redelivery, hostile
input, and the `FAILED` transition. `DatabaseUnavailableTest` boots the real kernel against a
closed port and checks `503`, then restores the database and checks `200`. The raw output, date,
commit and environment are in `docs/evidence/phase-3.md`; the row-by-row §8 mapping is in
`docs/evidence/failure-mode-coverage.md`. Unit tests in `tests/Unit/Evaluation/` pin the metric
definitions to small hand-computed examples (a missing prediction is a false negative, macro-F1
averages classes, nearest-rank percentiles, one fence stripped).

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

## Evaluation results

`data/eval/tickets.jsonl` holds 120 synthetic tickets, balanced 40/40/40 across French, English
and Arabic and fully crossed over the five categories and four priorities. The prompt and the
rules were not tuned on this set. Dates, commits, the dataset sha256 and the full per-class tables
are in the reports under `docs/evidence/`.

| Provider | Category accuracy / macro-F1 | Priority accuracy / macro-F1 | Language accuracy / macro-F1 |
|---|---|---|---|
| `RulesClassifier` (baseline) | 0.450 / 0.476 (54/120) | 0.408 / 0.376 (49/120) | 1.000 / 1.000 (120/120) |
| `qwen2.5:7b`, run 1 | 0.633 / 0.613 (76/120) | 0.642 / 0.635 (77/120) | 0.967 / 0.983 (116/120) |
| `qwen2.5:7b`, run 2 | 0.633 / 0.613 (76/120) | 0.642 / 0.635 (77/120) | 0.967 / 0.983 (116/120) |

The LLM was `qwen2.5:7b` (7.6B parameters, `Q4_K_M`), served by Ollama on the host CPU with a
10-second request timeout. Both full runs made the same predictions, which is expected at
temperature 0; latency varied slightly (p50 7394.7 vs 7397.8 ms, p95 9709.7 vs 9719.5 ms over
120 tickets). Per-ticket outputs were not stored, so the reports show identical aggregate counts,
not row-by-row equality. Each run took about 907 seconds.

Four of the 120 LLM requests per run ended without an answer, all with 0 invalid outputs and four
provider errors, so the failures are transport errors at the 10-second boundary rather than schema
errors. The evaluation deliberately has no Messenger retry and no rules fallback: a failed ticket
counts as a wrong prediction and stays in the denominator. In production those transient errors
would be retried by the transport, so the evaluation is a lower bound on delivered classifications,
not a simulation of the worker's retry path. No response needed fence stripping and no answer was
invalid after validation in either run.

The rules baseline recognises language by Unicode script, so its 1.000 language score is not
evidence of understanding. Its category recall is weak for `technical_issue` (0.250) and
`feature_request` (0.333); the LLM is much better on category but weak on `other` (recall 0.167)
and on priority `medium`/`urgent` (0.433/0.500). Those per-class numbers and the confusion matrices
are in the reports.

Reports:

- `docs/evidence/eval-rules.md`
- `docs/evidence/eval-llm-run-1.md`
- `docs/evidence/eval-llm-run-2.md`
- `docs/evidence/eval-llm-probe.md` and `eval-llm-probe-warm.md` (five-ticket timing probes; the
  first probe includes the model's cold start)

## Known limits

- **The evaluation set is synthetic, not traffic.** The 120 tickets were written by the coding
  assistant for this purpose, so the scores describe that set. They are not a sample of real
  support traffic, and a hosted provider or another model may rank differently. `FakeLlmClient`
  results are never reported as model performance.
- **The labels have not been independently reviewed yet.** A second annotator has not checked
  them. `data/eval/REVIEW.md` is the owner's fixed-seed 30-ticket sample; the agreement rate is
  filled in by hand and is currently unmeasured.
- **The 10-second timeout costs answers.** Four of 120 requests per LLM run timed out and count as
  failures. The p95 was already 9.7 seconds, so the margin is thin. Production retries transient
  errors, but the evaluation does not, by design; the effect of those retries on final delivery is
  not measured here.
- **The LLM numbers come from one model on one CPU.** `qwen2.5:7b` at `Q4_K_M` ran on the host CPU
  through Ollama. Latency is specific to that machine and would change with a GPU, a different
  quantization or a remote provider. No second model was compared.
- **Redelivery has a 60-second window.** A worker killed mid-processing is recovered after at most
  about a minute, not instantly. A handler that legitimately ran longer than 60 seconds could be
  delivered twice; the current LLM timeout is 10 seconds, so that cannot happen with the shipped
  configuration.
- **The rules baseline is keyword matching.** It recognises French, English and Arabic keywords
  and picks the first matching category in a fixed order. It is a fallback and a baseline, not a
  trained classifier.
- **A fallback is not retried later.** Once a ticket is `FALLBACK`, it stays that way; there is no
  background job that re-classifies it with the LLM when the provider recovers.
- `GET /health` is unauthenticated so an orchestrator can probe it without a secret. Every
  `/api` route requires `X-API-Key`.
- The GitHub Actions workflow is committed but has not run on GitHub; CI is not proven green.
- The container runs PHP's built-in development server with 8 workers. It is a local development
  setup, not a production web server.
- The app image includes dev dependencies so tests can run inside the container.
- Host PHP is 8.5 while the containers pin PHP 8.3. Composer's `platform.php` is set to `8.3`, so
  `composer.lock` matches the container.
- No load-test figures exist yet. Anything not measured is reported as "not measured".

## Documentation

- `docs/PRD.md`: requirements and delivery plan
- `docs/architecture.md`: current components and planned layers
- `docs/adr/`: architecture decision records
- `docs/learning-notes.md`: notes on the Symfony/Doctrine/Messenger constructs used
- `docs/backlog.md`: ideas that are deliberately out of scope
- `docs/evidence/`: raw command output backing every reported figure
