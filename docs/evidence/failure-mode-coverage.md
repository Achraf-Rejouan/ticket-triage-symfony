# Failure-mode coverage audit

- Initial audit date: 2026-12-12 (commit `724a959`)
- Closure date: 2026-12-12 (Phase 3)
- PRD reference: `docs/PRD.md` §8, "Failure modes"
- Method: every test file under `tests/` was read and each §8 row was matched to a concrete test
  method. The initial audit did not run the tests. The Phase 3 column names the test added to close
  the gap.

## Mapping

| PRD §8 failure | Existing proof found by the audit | Status before Phase 3 | Test added in Phase 3 |
|---|---|---|---|
| LLM timeout or 5xx | `tests/Api/ClassificationFlowTest.php::aTransientErrorIsRetriedByTheTransport` (timeout retried by the real transport, then succeeds); `::exhaustedRetriesFallBackAndKeepTheTicket` (timeout exhausts the retries, then falls back). The 5xx branch maps to the same `TransientLlmError` in `OpenAiCompatibleLlmClient`; `tests/Unit/Classification/ClassificationPipelineTest.php::fallsBackWhenTheTransportHasNoRetriesLeft` scripts `ServerError`. | Covered (timeout integrated; 5xx shares the transient path) | — |
| LLM returns invalid JSON | `tests/Unit/Classification/ClassificationPipelineTest.php::repromptsOnceWithTheValidationError` and `::fallsBackWhenTheRepromptIsAlsoInvalid`; `tests/Unit/Classification/OutputValidatorTest.php::rejectsInvalidJson`; `tests/Api/ClassificationFlowTest.php::invalidJsonIsRepromptedOnceAndThenStored`. | Covered | — |
| LLM returns out-of-schema value | `tests/Unit/Classification/OutputValidatorTest.php::rejectsAnUnknownCategory`, `::rejectsAnUnknownPriority`, `::rejectsAnUnknownLanguage`; `tests/Unit/Classification/ClassificationPipelineTest.php::fallsBackWhenTheRepromptIsAlsoInvalid` (scripted `OutOfSchema`). | Covered | — |
| LLM outage for all tickets | No test created several tickets, failed every LLM call, and asserted every ticket ended as `FALLBACK` with an empty queue. | **MISSING** | `tests/Api/LlmOutageTest.php::everyTicketFallsBackWhenTheProviderIsDownForAllOfThem` (3 tickets, 12 scripted failures, real transport and worker). |
| Worker killed mid-processing | No test ran a worker as a subprocess, killed it after delivery, and asserted redelivery with exactly one classification. | **MISSING** | `tests/Api/WorkerRedeliveryTest.php::aKilledWorkerLeavesTheMessageForRedeliveryAndOnlyOneClassificationIsStored` (real `messenger:consume` subprocess, `SIGKILL`, 2 s test-only `redeliver_timeout`). |
| Duplicate request, same key | `tests/Api/IdempotencyTest.php::sameKeyAndSamePayloadReturnsTheExistingTicket` (one row, one message); `::sameKeyWithDifferentPayloadIsAConflict`; `scripts/concurrency-check.sh`, raw output in `docs/evidence/concurrency-check.txt`. | Covered | — |
| Prompt injection in ticket body | `tests/Unit/Classification/PromptBuilderTest.php::delimitsTheTicketAsUntrustedDataAndEscapesTheClosingTag` proved the delimiter escaping. There was no hostile sample whose stored result was checked. | **PARTIAL — integration test MISSING** | `tests/Unit/Classification/PromptBuilderTest.php::keepsAHostileBodyInsideTheSingleDataBlock` (exactly one real `<ticket>`/`</ticket>` pair, body between them) and `tests/Api/HostileInputTest.php::hostileTextCannotOverrideTheValidatedStoredResult` (out-of-schema answer rejected; only validated fields stored). |
| Database unavailable | `tests/Api/HealthTest.php::healthReportsTheDatabaseAsAvailable` covered only the `200` path. | **MISSING** | `tests/Api/DatabaseUnavailableTest.php::healthReturns503WhenTheDatabaseIsUnreachableAndRecoversAfterwards` (real kernel with a closed-port `DATABASE_URL`, then restored and checked again). |

## Closure notes

- Every §8 row now has a test. The two rows marked "Covered" before Phase 3 were not changed; the
  new work did not duplicate them.
- The hostile-input proof has two layers because they answer different questions:
  `PromptBuilderTest` inspects the built prompt and proves the body cannot close the data block;
  `HostileInputTest` proves that even when the model returns an out-of-schema answer for hostile
  text, the validator rejects it and only the accepted fields reach the database.
- `DatabaseUnavailableTest` does not mock a connection. It boots the real kernel with
  `DATABASE_URL` pointing at `127.0.0.1:1`, gets a real connection refusal, and then restores the
  original URL and checks the healthy response again.
- `WorkerRedeliveryTest` uses the real Doctrine transport. The production transport now has
  `redeliver_timeout: 60`; the `when@test` block uses `2` so the test can observe the transport's
  redelivery instead of waiting an hour. The decision and its trade-offs are in
  `docs/adr/0003-llm-fallback.md`.
- CI runs the whole suite through `composer test`; the workflow now also provides the Messenger
  and LLM environment variables and creates `.env` from `.env.example` before bootstrapping the
  test kernel. The workflow has still not been executed on GitHub, so CI is configured but not
  proven green.
