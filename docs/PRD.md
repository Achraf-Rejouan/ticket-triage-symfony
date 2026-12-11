# PRD: TicketTriage

Version 1.0 · Owner: Achraf Rejouan · Status: ready for implementation

## 1. Summary

TicketTriage is a Symfony API that receives free-text support tickets and classifies each one
(category, priority, language, short summary) using an LLM. The LLM is treated as an unreliable
dependency: its output is validated, retried, and replaced by a rules-based fallback when it
fails. Classification is asynchronous, idempotent, observable, and measured against a labelled
evaluation set.

The project exists to demonstrate production-style PHP/Symfony engineering: async processing,
failure handling, idempotency, testing against real infrastructure, and honest measurement.

## 2. Goals and non-goals

**Goals**
- G1. Accept tickets quickly and process them asynchronously
- G2. Return only validated, schema-conformant classifications
- G3. Survive LLM failures (timeouts, invalid output, outages) without losing a ticket
- G4. Guarantee one classification per idempotency key, even under concurrent requests
- G5. Measure quality and performance with reproducible commands
- G6. Document decisions (ADRs) and limits honestly

**Non-goals**
- User accounts, a frontend, multi-tenancy, email ingestion, ticket replies
- Model training or fine-tuning
- Claims about production accuracy on real customer data

## 3. Users

- **Support integrator** (developer): sends tickets via the API, reads results
- **Support lead** (human): reads classifications, wants to know when the system used the fallback

## 4. Classification schema

| Field | Type | Values |
|---|---|---|
| `category` | enum | `billing`, `technical_issue`, `account_access`, `feature_request`, `other` |
| `priority` | enum | `low`, `medium`, `high`, `urgent` |
| `language` | enum | `fr`, `en`, `ar` (Arabic script or Tunisian Arabic text) |
| `summary` | string | 1 sentence, at most 200 characters |

Priority guidance used in the prompt and the rules: `urgent` = service down or money lost,
`high` = blocked user, `medium` = degraded or unclear impact, `low` = question or suggestion.

## 5. Functional requirements

| ID | Requirement |
|---|---|
| FR1 | `POST /api/tickets` accepts `{subject, body}` and an `Idempotency-Key` header, stores the ticket as `PENDING`, enqueues a `ClassifyTicket` message and returns `202` with the ticket id |
| FR2 | `GET /api/tickets/{id}` returns the status and, when ready, the classification and `method` (`llm` or `rules`) |
| FR3 | `GET /api/tickets` lists tickets with filters `status`, `category`, `priority` and pagination |
| FR4 | Same `Idempotency-Key` and same payload returns the existing ticket; same key with a different payload returns `409` |
| FR5 | A worker consumes messages, calls the `LlmClient` port, and validates the output against the schema |
| FR6 | If the output is invalid JSON or violates the schema, re-prompt once with the validation error, then fall back |
| FR7 | Transient errors (timeout, 429, 5xx) are retried with exponential backoff, at most 3 retries |
| FR8 | When retries are exhausted, classify with `RulesClassifier`, set status `FALLBACK` and `method=rules` |
| FR9 | Each classification stores: provider/model name, attempts, latency in ms, token counts when the provider returns them |
| FR10 | Requests require an `X-API-Key` header; missing or wrong key returns `401` |
| FR11 | `GET /health` reports app and database status |
| FR12 | `bin/console app:eval` runs the evaluation set and writes a report (see §9) |

Status lifecycle: `PENDING` → `CLASSIFIED` or `FALLBACK`. A message that fails even the fallback
goes to the failure transport and the ticket becomes `FAILED`.

## 6. Non-functional requirements

| ID | Requirement |
|---|---|
| NFR1 | `POST /api/tickets` returns without waiting for the LLM |
| NFR2 | Exactly one ticket row per idempotency key, enforced by a database unique constraint, not only by application code |
| NFR3 | Ticket text is untrusted: delimited in the prompt, never interpreted as instructions; output validated |
| NFR4 | No secrets in the repository; configuration through environment variables |
| NFR5 | `docker compose up` starts a working system with no API key (uses the rules classifier) |
| NFR6 | CI runs lint, static analysis and tests on every push |
| NFR7 | Logs are structured (JSON) and include ticket id, attempt number and outcome |

## 7. Architecture

```mermaid
flowchart LR
  C[Client] -->|POST /api/tickets| API[Symfony API]
  API --> DB[(PostgreSQL)]
  API -->|ClassifyTicket| Q[(Messenger transport)]
  Q --> W[Worker]
  W --> P[Classification pipeline]
  P -->|port| L[LlmClient]
  L --> O[OpenAI-compatible adapter]
  L --> F[FakeLlmClient - tests only]
  P -->|invalid or exhausted| R[RulesClassifier]
  W --> DB
```

The `OpenAiCompatibleLlmClient` speaks the chat-completions protocol, so it works with a hosted
provider or a local server such as Ollama (cost-free evaluation). Base URL, model and key come
from environment variables.

### Data model

`tickets`: `id` (uuid), `idempotency_key` (unique), `payload_hash`, `subject`, `body`, `status`,
`created_at`, `updated_at`.

`classifications`: `ticket_id` (unique FK), `category`, `priority`, `language`, `summary`,
`method`, `provider`, `model`, `attempts`, `latency_ms`, `prompt_tokens`, `completion_tokens`,
`created_at`.

## 8. Failure modes

| Failure | Expected behaviour | Proof |
|---|---|---|
| LLM timeout or 5xx | retry with backoff, then fallback to rules | integration test |
| LLM returns invalid JSON | one re-prompt, then fallback | unit test with scripted client |
| LLM returns out-of-schema value | rejected by validator, same path as above | unit test |
| LLM outage for all tickets | tickets end as `FALLBACK`, none lost | integration test |
| Worker killed mid-processing | message redelivered, one classification only | integration test |
| Duplicate request, same key | one ticket row | concurrency script + test |
| Prompt injection in ticket body | output still validated; body never changes behaviour | test with hostile samples |
| Database unavailable | `/health` fails, request returns 503 | integration test |

## 9. Evaluation plan

**Dataset.** `data/eval/tickets.jsonl`, 120 synthetic tickets generated with an LLM, balanced
across languages (fr, en, ar, including some Tunisian Arabic mixed with French) and categories,
with labels for `category`, `priority`, `language`. The README states plainly that the data is
synthetic.

**Human review.** The owner reviews a random sample of 30 tickets and records the agreement rate
with the labels in `data/eval/REVIEW.md`. Disagreements are fixed in the dataset.

**Runs.** `bin/console app:eval --provider=rules` for the baseline and
`--provider=llm` for a real provider. `FakeLlmClient` is never evaluated.

**Metrics (reported per run, per label).** Accuracy, macro-F1, per-class precision and recall,
confusion matrix for `category`, and latency p50/p95 for the LLM run. Each report records
provider, model, date, commit hash and dataset hash.

**Performance.** `k6 run scripts/load.js` measures API throughput and queue drain time. State
the client configuration used (a simulated LLM latency is allowed if it is declared in the report).

## 10. Test plan

- Unit: schema validator, rules classifier, prompt builder, idempotency hashing
- Integration (real PostgreSQL and Messenger): ticket lifecycle, retry then fallback, invalid
  output path, idempotency, worker redelivery, hostile ticket text
- Concurrency: `scripts/concurrency-check.sh` fires 50 parallel requests with one key and prints
  the row count (expected 1)
- CI: all of the above except the real-provider evaluation and the load test

## 11. Delivery plan (one working day)

| Phase | Work | Output |
|---|---|---|
| 0 | Repository scaffold, Docker Compose, CI skeleton, docs skeleton, ADR 0001 | `docker compose up` works |
| 1 | Entities, migrations, `POST/GET` endpoints, API key auth, idempotency | FR1 to FR4, FR10, FR11 |
| 2 | `LlmClient` port, OpenAI-compatible adapter, Fake client, pipeline, validation, retry, fallback | FR5 to FR9 |
| 3 | Tests for §8, CI green, hostile-input tests | all failure-mode proofs |
| 4 | Dataset, `app:eval`, human review of 30 tickets, baseline and real-provider runs | `docs/evidence/` |
| 5 | k6 load test, OpenAPI, architecture doc, ADRs, README with measured results and limits | final docs |

If time runs out, cut Phase 5's load test first and say so in the README. Never cut the evidence
or the known-limits section.

## 12. Documentation deliverables

`README.md` (quick start, results table, known limits), `docs/PRD.md`, `docs/architecture.md`,
`docs/adr/0001` to `0004` (Messenger transport, LLM port, fallback strategy, idempotency),
`docs/openapi.yaml`, `docs/evidence/`, `docs/learning-notes.md`, `docs/backlog.md`.

## 13. Success criteria

- All FR and NFR items implemented or listed under known limits
- CI green on the main branch
- Every number in the README traces to a file in `docs/evidence/`
- The owner can explain each component, the retry and fallback flow, and the idempotency design
  without notes

## 14. Risks

| Risk | Mitigation |
|---|---|
| No paid API key available | OpenAI-compatible adapter works with a local Ollama model; the baseline needs no key |
| LLM-labelled dataset is biased | human review of a sample; stated as synthetic |
| Scope too large for one day | phase order in §11; cut load test first |
| Agent-written code not understood | learning notes after each phase; owner reads before merging |
