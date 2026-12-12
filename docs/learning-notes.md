# Learning notes

Plain-language notes on the constructs used in each phase. The owner reads these to be able to
explain the code.

## Phase 0

- **Symfony Flex recipes.** `composer require` does not only download code: Flex applies a recipe
  that creates `config/packages/*.yaml`, `bin/console`, `public/index.php` and the `.env` skeleton.
  Those files are ours to edit afterwards.
- **`symfony/runtime` and `public/index.php`.** The front controller returns a closure that builds
  the `Kernel`; the runtime decides whether to run it as a web request or a console command. That
  is why `bin/console` and `public/index.php` look so similar.
- **`config.platform.php`.** Composer resolves dependencies as if the host ran PHP 8.3, so the
  lockfile matches the `php:8.3-cli` image even though the host has PHP 8.5.
- **Doctrine transport.** Messenger stores each message as a row in `messenger_messages`; the
  worker polls the table. The schema came from `messenger:setup-transports` and was captured with
  `pg_dump`, then replayed as a migration so the table is versioned.
- **Compose health and dependency order.** `db` has a `pg_isready` healthcheck, `app` waits for it
  and runs migrations before serving, and `worker` waits for `app` to be healthy. That ordering is
  what makes `docker compose up` deterministic.
- **Healthcheck without curl.** The app healthcheck uses `php -r` with `fsockopen`, so the image
  does not need an extra HTTP client just to prove the server accepted a connection.
- **`.env` is not committed.** The image copies `.env.example` to `.env` at build time because
  Symfony's runtime requires the file to exist; real environment variables from Compose win.

## Phase 1

- **Doctrine entities in `Domain/`.** The mapping lives in attributes (`#[ORM\Entity]`,
  `#[ORM\Column]`), and `enumType: TicketStatus::class` stores a backed enum as a string. Mapping
  the entity's `id` as `guid` makes PostgreSQL use its native `UUID` type.
- **Derived identity.** `Classification` uses a `OneToOne` association as its `#[ORM\Id]`, so the
  primary key *is* `ticket_id`: one classification per ticket comes from the schema, not from
  application checks.
- **`flush()` runs in a transaction.** Doctrine's unit of work opens a transaction, so a unique
  violation aborts it and Doctrine closes the entity manager. That is why the repository calls
  `resetManager()` before re-reading, rather than catching the exception and reusing the manager.
- **Insert-first idempotency.** The unique index decides which concurrent request wins. Catching
  `UniqueConstraintViolationException` and then reading the winner avoids the classic
  check-then-insert race (see ADR 0004).
- **Kernel event listener for auth.** `ApiKeySubscriber` listens to `kernel.request`; a
  `RequestEvent` can carry a response, which short-circuits the controller with a `401`. It only
  runs for main requests and matches the `/api` prefix.
- **`KernelTestCase` versus `WebTestCase`.** `createClient()` lives on `WebTestCase`; calling
  `bootKernel()` first makes it refuse to boot a second kernel. The test database setup therefore
  uses its own `new Kernel('test', true)` instance and shuts it down afterwards.
- **PHPUnit environment precedence.** `KernelTestCase` reads `$_ENV['APP_ENV']` before
  `$_SERVER`, so `<server>` entries lose against real container environment variables. `<env
  force="true">` updates `$_ENV` and `putenv`, which makes the test environment win.
- **Test database lifecycle.** The suite creates `app_test` (`doctrine:database:create`) and runs
  migrations once per process, then truncates the tables before each test. No mocking of
  PostgreSQL.

## Phase 2

- **A port is just an interface the use case owns.** `LlmClient` lives in `Application/`, not in
  `Infrastructure/`. The OpenAI adapter implements it, and the fake implements it too, so the
  pipeline never knows which one it is talking to.
- **One bus dispatch, two processes.** `CreateTicket` dispatches `ClassifyTicket` through the
  message bus. Because the message is routed to the `async` transport, the dispatch only writes a
  row to `messenger_messages`; the HTTP request returns `202` without waiting for the LLM. The
  `worker` container runs `messenger:consume async` and picks that row up.
- **Retry flow, end to end.** The handler throws, the worker catches it, and
  `SendFailedMessageForRetryListener` (priority `100`) decides whether to retry. It checks the
  delivery count against `max_retries: 3`, and if a retry is allowed it sends the message back to
  the transport with a `RedeliveryStamp` and a delay computed by the strategy (`1000 ms` times
  `multiplier 2`). The row stays in `messenger_messages` with a future `available_at`. On the next
  delivery `RetryCountMiddleware` reads the `RedeliveryStamp` and puts the count into a
  `HandlerArgumentsStamp`; `HandleMessageMiddleware` passes that array as extra handler arguments,
  which is why the handler can declare `int $retryCount = 0`.
- **Why a custom middleware has to be listed explicitly.** Autoconfiguration tags message handlers,
  but a class that only implements `MiddlewareInterface` is not added to a bus by itself. It must
  appear under `framework.messenger.buses.messenger.bus.default.middleware`, before
  `handle_message` so the stamp is present when the handler arguments are built.
- **Re-prompt versus retry.** An invalid answer is handled in the same delivery: the pipeline calls
  the model again with the validator's error in the prompt. A transient provider error is
  rethrown and handled by Messenger with backoff. Keeping the two apart means a content problem
  does not burn the three transport retries.
- **`RedeliveryStamp` versus our own counter.** The transport owns the truth about how many times
  a message was delivered. Reading it instead of keeping a database column means a worker restart
  cannot lose the count, and there is only one place to look when debugging.
- **Listener priorities decide the outcome.** `SendFailedMessageForRetryListener` runs at `100`,
  our `MarkTicketFailedListener` at `0`, and `SendFailedMessageToFailureTransportListener` at
  `-100`. By the time our listener runs, `WorkerMessageFailedEvent::willRetry()` already reflects
  the retry decision, so we only mark the ticket `FAILED` when no retry is left, before the
  message goes to the `failed` transport.
- **Delayed retries and LISTEN/NOTIFY.** The PostgreSQL transport normally waits up to 60 s before
  checking for a message whose `available_at` is in the future. The async transport sets
  `check_delayed_interval: 1000` so a 1 s backoff actually waits about 1 s, not a minute. This was
  found by an integration test that ran the real worker.
- **Idempotent consumption.** A redelivered message for a ticket that is no longer `PENDING` is
  acknowledged without calling the model again. The status check is the cheap guard; the unique
  primary key on `classifications.ticket_id` is the database-level guarantee behind it.

## Phase 3

- **A killed worker is invisible to Messenger.** `SIGKILL` gives the process no chance to dispatch
  `WorkerMessageFailedEvent`, so the retry listener never runs. The Doctrine transport only knows
  that `messenger_messages.delivered_at` is set. Its `redeliver_timeout` decides when that row is
  offered again: 3600 seconds by default. Production now uses 60 seconds, and `when@test` overrides
  it to 2 seconds. The test does not simulate the transport; it kills a real `messenger:consume`
  process and lets the next real worker pick the row up.
- **`proc_open` and `SIGKILL`.** The test starts the worker as a child process with `proc_open`,
  waits until the message row has `delivered_at`, and calls `proc_terminate($process, 9)`. Signal 9
  is uncatchable, which is what makes the test represent a crash rather than a graceful stop.
- **A test-only delay inside the fake.** The child worker needs to stay in the handler long enough
  to be killed. `FakeLlmClient` reads `FAKE_LLM_DELAY_MS` and sleeps before answering. Only the
  child's environment gets that variable, so the in-process worker used afterwards answers
  immediately. This is test-double behaviour, not a change to the real adapter.
- **Why the redelivery test waits three seconds.** The test transport's `redeliver_timeout` is two
  seconds. Waiting longer than that makes the row selectable again; the second worker then delivers
  it, and the handler's `PENDING` guard plus the primary key on `classifications.ticket_id` keep the
  result to one row.
- **Total outage is a scheduling problem, not just a failure.** Three tickets each need four
  deliveries, but their retry delays overlap: while ticket A waits one second, the worker can fail
  ticket B and C. The test still consumes 12 deliveries, but wall-clock time is closer to the
  longest retry schedule than to 3 × 7 seconds. The assertions are about the final state: every
  ticket `FALLBACK`, every classification `rules`, and an empty `messenger_messages` table.
- **Hostile text needs two proofs.** `PromptBuilder` JSON-escapes `<` and `>`, so a body containing
  `</ticket><ticket>` becomes `\u003C/ticket\u003E...` and cannot close the data block. That is a
  prompt-shape proof. Separately, `OutputValidator` builds a `ClassificationResult` from the four
  known fields only, so an out-of-schema answer or an extra injected field never reaches the
  database. The integration test uses a hostile body and checks the stored result, but the fake
  model ignores the body; the unit test is what proves the delimiters.
- **A real database failure, not a mocked one.** `DatabaseUnavailableTest` boots a separate kernel
  with `DATABASE_URL` pointing at `127.0.0.1:1`. The `/health` controller performs its normal
  `SELECT 1`, gets a real connection refusal, and returns `503`. The test then restores the original
  URL, boots another kernel, and checks `200`. No DBAL connection is mocked; only the address is
  temporarily wrong.
- **Environment precedence matters for that test.** Symfony's `%env(resolve:DATABASE_URL)%` is read
  at runtime, so a fresh kernel sees the changed value. The test writes `$_ENV`, `$_SERVER` and
  `putenv` to cover the places Dotenv and PHP populate, and restores all of them in `finally`.
- **CI is more than `composer test`.** The workflow now provides `MESSENGER_TRANSPORT_DSN` and the
  `LLM_*` variables, and creates `.env` from `.env.example`, because the repository does not commit
  `.env`. The subprocess worker inherits the same environment and therefore the same test database.
  The workflow has not run on GitHub yet, so this is configured, not proven.


## Phase 4: evaluating a classifier honestly

- **Macro-F1 averages classes, not tickets.** F1 for one class is `2PR / (P + R)`, where precision
  is "of the tickets predicted as this class, how many were right" and recall is "of the tickets
  that truly are this class, how many did we find". Macro-F1 takes the plain mean of the per-class
  F1 values, so a small class counts as much as a large one. That is why it is lower than accuracy
  when `other` is rarely predicted: 24 of 120 tickets, but only 4 recalled in the first LLM run.
- **A confusion matrix is a table you can audit.** Rows are the true label, columns are the
  prediction, and the diagonal is correct. A `failed` column keeps tickets with no valid answer in
  the table instead of deleting them; that is why every row totals 24 in the report.
- **A missing answer is a wrong answer.** The scorer gives the true class a false negative and no
  predicted class a false positive. Dropping failed tickets would inflate accuracy, so the
  denominator stays at 120.
- **Percentiles use the nearest rank.** With 120 values, p50 is the 60th sorted value and p95 is
  the 114th. No average of two neighbours is invented, so every reported latency is a real ticket.
- **A Markdown fence is presentation.** `JsonCodeFence` removes exactly one fence that wraps the
  whole answer; text before it still fails validation. Ollama returned bare JSON in both full runs,
  so the fence-strip count was 0, but production now tolerates the common local-model habit.
- **Two identical runs are a result, not a bug.** Temperature is 0 and the prompt is fixed, so the
  two runs produced the same accuracy, per-class tables and confusion matrix. The only variance
  was latency (p50 7394.7 vs 7397.8 ms). The four timeouts also repeated: 10 seconds is close to
  the model's p95. Per-ticket outputs were not stored, so this is identical aggregation, not proof
  that every row was identical.

## Phase 5: measuring the API, not the model

- **An arrival-rate executor is not "many users".** k6's `constant-arrival-rate` starts a fixed
  number of iterations per second regardless of how long each one takes. The run asked for 10/s
  for 30 s and reported 301 iterations: the first one starts at t=0, then ten per second. VUs are
  a consequence, not the input.
- **k6 can live on the Compose network.** `docker run --network symfony_default` resolves `app` by
  service name, so the test needs no published port and no host networking. The image is pulled
  once; the script is streamed on stdin (`k6 run - < scripts/load.js`).
- **HTTP latency is not classification latency.** `POST /api/tickets` commits a row and dispatches
  a Messenger message; the model runs later in another container. That is why the load test
  reports both request percentiles and a separate queue-drain time polled from PostgreSQL.
- **An empty `LLM_BASE_URL` is a feature, not a broken test.** The adapter raises a permanent
  error, the pipeline goes straight to rules, and every ticket becomes `FALLBACK`. The load test
  therefore measures the API and the fallback path, and says so; it does not claim model
  throughput.
- **A drain condition needs both tables.** Checking only `tickets.status = 'PENDING'` can be true
  while a message still sits in `messenger_messages`, and checking only the queue can be empty
  after a handler has loaded a ticket but before it flushes. The scripts wait for both: no
  `PENDING` ticket and no `async` row.
- **The end-to-end run is a correctness check, not a benchmark.** It posts the 120 real dataset
  rows through the public API with 120 distinct idempotency keys at 0.2 s intervals, then waits for
  the worker. The useful output is the final state (120 `CLASSIFIED`, 0 retries, 0 lost), not the
  1038.9 s wall clock, which is one CPU running a 7B model.
- **Changing one variable makes a clean comparison.** The 10 s and 30 s runs used the same model,
  prompt, rules and dataset; only `LLM_TIMEOUT` changed. The 30 s run removed the four timeouts,
  but its p95 was 10822.7 ms, so a longer timeout buys answers at the cost of waiting longer for
  the tail.
- **OpenAPI is a test, not a description.** Curling each route exposed a real mismatch worth
  documenting: a malformed UUID does not match the route, so Symfony returns its framework 404
  page, while a well-formed unknown UUID returns the JSON error. The contract now states that
  difference instead of pretending the API is uniform.
- **The built-in server is part of the measurement.** `php -S` with `PHP_CLI_SERVER_WORKERS=8`
  served the load test. The percentiles describe that server and this machine; a different
  server or a real deployment would need its own run.
