# ADR 0003: Re-prompt once for bad output, retry the transport, then fall back to rules

- Status: accepted
- Date: 2026-12-12
- Phase: 2

## Context

The LLM can fail in two different ways, and they need different handling:

1. **The call fails.** Timeout, HTTP 429 or 5xx. The provider may succeed later, so waiting and
   calling again is reasonable.
2. **The call succeeds but the answer is unusable.** Not JSON, or JSON that violates the PRD §4
   schema. Calling the same prompt again unchanged has a poor chance of helping; the model needs
   to be told what was wrong.

PRD FR6 requires one re-prompt with the validation error, then a fallback. FR7 requires up to
three retries with exponential backoff for transient errors. FR8 requires the `RulesClassifier`,
status `FALLBACK` and `method=rules` when retries are exhausted. NFR5 requires the system to keep
working with no provider configured.

## Decision

**Invalid output stays inside one delivery.** The pipeline makes the call, validates, and on
`InvalidLlmOutput` calls again with the validation error in the prompt. If the second answer is
also invalid it falls back to `RulesClassifier` immediately. A bad answer is not a transport
failure, so it does not consume a Messenger retry.

**Transient errors use the Messenger retry strategy.** The pipeline rethrows `TransientLlmError`.
The transport is configured with `max_retries: 3`, `delay: 1000`, `multiplier: 2`, so deliveries
are separated by roughly 1 s, 2 s and 4 s. On the fourth delivery (`retryCount >= 3`) the pipeline
stops throwing and falls back, so the message is acknowledged with a classification instead of
disappearing.

**Permanent errors fall back immediately.** A missing `LLM_BASE_URL` raises `PermanentLlmError`,
which skips the retries and produces the rules classification. That is how `docker compose up`
works with no API key (NFR5).

**The retry count reaches the pipeline through middleware.** `RetryCountMiddleware` reads
`RedeliveryStamp::getRetryCountFromEnvelope()` and attaches a `HandlerArgumentsStamp`. The handler
receives it as `int $retryCount = 0` and passes it to the pipeline. (How the stamps and listener
priorities fit together is explained in `docs/learning-notes.md`.)

**A failure that is not the LLM's fault fails the ticket.** If the pipeline itself throws (for
example the database is unavailable), the message goes to the failure transport after the retries.
`MarkTicketFailedListener` runs on `WorkerMessageFailedEvent`, skips events that will be retried,
and moves the ticket from `PENDING` to `FAILED`, so it does not stay `PENDING` forever.

## Alternatives considered

- **Retry invalid output through Messenger.** Rejected: it would mix a content problem with a
  transport problem, spend the retry budget on answers that will not improve without feedback, and
  make the logs harder to read.
- **No re-prompt, fall back on the first invalid answer.** Rejected: FR6 explicitly asks for one
  re-prompt, and a model often corrects itself when told which field was wrong.
- **More than one re-prompt.** Rejected: each re-prompt is a paid call with a diminishing chance
  of success; the rules fallback is cheaper and deterministic.
- **A circuit breaker in front of the provider.** Rejected for this scope: Messenger's retry plus
  the rules fallback already bound the damage, and a breaker adds shared state and tuning that the
  PRD does not ask for.
- **Storing no classification after a permanent failure.** Rejected: a `FAILED` ticket with no
  result is less useful to support staff than a rules result plus the failure recorded in the
  transport.

## Consequences

- Worst case for a transient outage is four deliveries over about 7 seconds, then a rules result.
- `attempts` counts LLM calls: earlier deliveries contribute one each, and the final delivery
  counts its re-prompt. `latency_ms` measures only time inside LLM calls in the final delivery, so
  it excludes the backoff sleeps. Both are stored on the classification and are not estimates.
- Provider and model are stored as `null` on a rules result; the columns describe the classifier
  that actually produced the row.
- The failure transport must be configured and inspected (`messenger:failed:show`); a `FAILED`
  ticket means the pipeline, not the provider, broke.

## Addendum: redelivery timeout for a killed worker (Phase 3)

### Context

The Doctrine transport marks a message with `delivered_at` when a worker receives it. If the
worker process dies before acknowledging it (for example, `SIGKILL`), no failure event is
dispatched and the normal retry listener never runs. The only way the message becomes available
again is the transport's `redeliver_timeout`, which defaults to 3600 seconds. That default means a
killed worker can leave a ticket unprocessed for an hour.

### Decision

- The production `async` transport sets `redeliver_timeout: 60`.
- The `when@test` block sets `redeliver_timeout: 2` so the killed-worker integration test can wait
  a few seconds instead of an hour. This is a test-only value; it is not read in dev or prod.
- The handler's existing guard makes redelivery safe: if the ticket is no longer `PENDING`, the
  message is acknowledged without a second classification. The primary key on
  `classifications.ticket_id` is the database-level backstop.

### Alternatives considered

- **Keep the 3600-second default.** Rejected: a worker restart would leave a ticket stuck for an
  hour, which contradicts the "none lost" goal even though the row still exists.
- **Use a few seconds in production too.** Rejected: `redeliver_timeout` must be longer than the
  slowest legitimate handler run. With `LLM_TIMEOUT=10`, a 60-second timeout leaves a wide margin;
  a two-second timeout would duplicate live calls routinely.
- **Make the test wait an hour.** Rejected: it would make the suite unusable. A test-only override
  exercises the same transport code with a shorter clock.

### Consequences

- A worker killed mid-processing is recovered after at most about 60 seconds in production.
- A handler that legitimately runs longer than 60 seconds could be delivered twice. The current
  handler cannot: the HTTP timeout is 10 seconds and the rules fallback is in-process.
- The test proves the transport's redelivery mechanism itself, not a simulated copy of it; it runs
  a real `messenger:consume` subprocess and kills it with `SIGKILL`.
