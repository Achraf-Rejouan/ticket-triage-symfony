# Failure-mode coverage audit

- Audit date: 2026-12-12
- Code commit: b8354f4
- Source of truth: the test files under `tests/`, read at this commit. No test was taken from
  memory and no test was run for the audit itself.
- PRD reference: `docs/PRD.md` §8, "Failure modes".

## Mapping

| PRD §8 failure | Existing proof | Status before Phase 3 |
|---|---|---|
| LLM timeout or 5xx | `tests/Api/ClassificationFlowTest.php::aTransientErrorIsRetriedByTheTransport` (timeout is retried by the real transport, then succeeds) and `::exhaustedRetriesFallBackAndKeepTheTicket` (timeout exhausts the retries and falls back). The 5xx branch is mapped to the same `TransientLlmError` in `OpenAiCompatibleLlmClient`; `tests/Unit/Classification/ClassificationPipelineTest.php::fallsBackWhenTheTransportHasNoRetriesLeft` scripts `ServerError`. | Covered (timeout integrated; 5xx shares the transient path) |
| LLM returns invalid JSON | `tests/Unit/Classification/ClassificationPipelineTest.php::repromptsOnceWithTheValidationError` and `::fallsBackWhenTheRepromptIsAlsoInvalid`; `tests/Unit/Classification/OutputValidatorTest.php::rejectsInvalidJson`; `tests/Api/ClassificationFlowTest.php::invalidJsonIsRepromptedOnceAndThenStored`. | Covered |
| LLM returns out-of-schema value | `tests/Unit/Classification/OutputValidatorTest.php::rejectsAnUnknownCategory`, `::rejectsAnUnknownPriority`, `::rejectsAnUnknownLanguage`; `tests/Unit/Classification/ClassificationPipelineTest.php::fallsBackWhenTheRepromptIsAlsoInvalid` (scripted `OutOfSchema`). | Covered |
| LLM outage for all tickets | No test creates several tickets, fails every LLM call, and asserts every ticket ends as `FALLBACK` with an empty queue. | **MISSING** |
| Worker killed mid-processing | No test runs a worker as a subprocess, kills it after delivery, and asserts redelivery with exactly one classification. | **MISSING** |
| Duplicate request, same key | `tests/Api/IdempotencyTest.php::sameKeyAndSamePayloadReturnsTheExistingTicket` (same payload, one row, one message); `::sameKeyWithDifferentPayloadIsAConflict`; `scripts/concurrency-check.sh` with the raw output in `docs/evidence/concurrency-check.txt`. | Covered |
| Prompt injection in ticket body | `tests/Unit/Classification/PromptBuilderTest.php::delimitsTheTicketAsUntrustedDataAndEscapesTheClosingTag` proves `</ticket><ticket>` is escaped and cannot close the data block. There is no integration test with a hostile ticket whose stored result is checked. | **PARTIAL — integration test MISSING** |
| Database unavailable | `tests/Api/HealthTest.php::healthReportsTheDatabaseAsAvailable` covers only the `200` path. No test makes the database unreachable and expects `503`, then restores it. | **MISSING** |

## Notes on the audit

- The two `ClassificationFlowTest` tests use a real PostgreSQL database, the real Doctrine
  Messenger transport and a real `Worker`; only `FakeLlmClient` is substituted for the external
  provider. They are integration tests, not mocks of the bus or the database.
- `PromptBuilderTest` is a unit test: it inspects the built prompt string directly. It proves the
  delimiter escaping, but it does not prove that a hostile body cannot influence what is stored.
  The missing integration test is therefore a real gap, not a duplicate of the unit test.
- "Database unavailable" is the only §8 row whose expected status (`503`) is absent from the
  suite. `HealthTest` proves the healthy branch only.
