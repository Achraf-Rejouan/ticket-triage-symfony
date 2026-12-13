# Phase 5 evidence

This file wraps the Phase 5 work. Each measurement has its own raw file; this page records the
commands, the environment and the decisions that connect them.

- Date (UTC): 2026-12-12
- Git commit at the start of the phase: `f10ac18` (`f10ac18d02a2cd8486477a063e6ae473e4d583d5`)
- Host: Arch Linux, kernel 7.3.8-arch1-1, x86_64
- CPU: AMD Ryzen 5 5500U with Radeon Graphics, 6 cores / 12 threads
- Memory: 22 GiB total
- Docker 29.10.1, Docker Compose 5.8.1
- App/worker image: PHP 8.3.37, Symfony 7.4.26
- Ollama 0.40.21, model `qwen2.5:7b`, digest
  `845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e`
- LLM endpoint: `http://host.docker.internal:11434/v1` (`172.17.0.1:11434` on the host)

## Prerequisite check: dataset and label review

> **Later note (2026-12-13):** the Phase 5 measurements below were taken while the sample was
> unreviewed. An **AI-only** check was added afterwards in
> `docs/evidence/label-review-ai.md` and `data/eval/REVIEW.md`. No dataset label changed, and the
> human agreement rate is still unmeasured. The AI check is weak and non-independent because the
> same agent family wrote the labels.

The Phase 5 instructions said the label review was complete and that a label change would change
the dataset hash. The workspace did not show that. The check was:

```text
$ sha256sum data/eval/tickets.jsonl
d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360  data/eval/tickets.jsonl

$ grep -c "^- \[x\]" data/eval/REVIEW.md
0

$ grep -c "^- \[ \]" data/eval/REVIEW.md
90

$ git log -1 --format=%h -- data/eval/REVIEW.md
f161d2f
```

The dataset hash is the same one recorded by the Phase 4 reports, and `data/eval/REVIEW.md` is
unchanged since `f161d2f`, with 0 of 90 tick boxes filled. No label changed, so no report was
superseded, nothing was archived, and the rules and 10-second LLM runs were not re-run for that
reason. The human agreement rate remains unmeasured; it is not claimed anywhere.

Dataset composition, re-counted from the file:

```text
rows: 120
sha256: d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360
language {'ar': 40, 'en': 40, 'fr': 40}
category {'account_access': 24, 'billing': 24, 'feature_request': 24, 'other': 24, 'technical_issue': 24}
priority {'high': 30, 'low': 30, 'medium': 30, 'urgent': 30}
cells: 60 min: 2 max: 2
unique ids: 120
```

The review sample contains 30 entries:

```text
$ grep -c '^## ' data/eval/REVIEW.md
30
```

## Configuration check

```text
$ docker compose exec -T app printenv PHP_CLI_SERVER_WORKERS
8

$ docker compose exec -T app php -r 'echo PHP_VERSION;'
8.3.37

$ docker compose exec -T app php bin/console --version
Symfony v7.4.26 (env: dev, debug: true)

$ docker compose exec -T db psql --version
psql (PostgreSQL) 16.16 (Debian 16.16-1.pgdg13+1)
```

Messenger values quoted in the docs:

```text
$ grep -nE "max_retries|delay:|multiplier|check_delayed_interval|redeliver_timeout|max_delay|failure_transport" config/packages/messenger.yaml
4:        failure_transport: failed
13:                    check_delayed_interval: 1000
18:                    redeliver_timeout: 60
21:                    max_retries: 3
22:                    delay: 1000
23:                    multiplier: 2
24:                    max_delay: 0
48:                        redeliver_timeout: 2
```

CI check:

```text
$ git remote -v
(no output)

$ gh run list --limit 5
failed to determine base repo: no git remotes found
```

## 1. LLM evaluation with a 30-second timeout

The prompt, the rules and the dataset were not changed. Only `LLM_TIMEOUT` changed.

```text
$ LLM_TIMEOUT=30 docker compose run --rm --no-deps \
    -v "$PWD/.git:/app/.git:ro" \
    -v "$PWD/docs/evidence:/app/docs/evidence" \
    app php bin/console app:eval --provider=llm \
    --output=docs/evidence/eval-llm-timeout-30s.md \
    --model-parameters=7.6B --model-quantization=Q4_K_M
```

Real command output:

```text
Evaluation: llm
===============

 ---------- ---------- ---------- -----------------
  Field      Accuracy   Macro-F1   Correct / total
 ---------- ---------- ---------- -----------------
  category   0.658      0.625      79 / 120
  priority   0.675      0.662      81 / 120
  language   1.000      1.000      120 / 120
 ---------- ---------- ---------- -----------------

 Tickets: 120, failed: 0, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 1028.2 s

 [OK] Report written to /app/docs/evidence/eval-llm-timeout-30s.md
```

The full report is `docs/evidence/eval-llm-timeout-30s.md`. It records timeout 30 s, commit
`f10ac18`, the same dataset hash, p50 8245.5 ms, p95 10822.7 ms, 0 provider errors, 45997 prompt
tokens and 4065 completion tokens. The 10-second runs are unchanged in `eval-llm-run-1.md` and
`eval-llm-run-2.md`; the three reports sit next to each other.

## 2. End-to-end run through the production path

Script: `scripts/e2e-real-llm.sh`. Raw output: `docs/evidence/e2e-real-llm.txt`. Worker log:
`docs/evidence/e2e-real-llm-worker.log`.

```text
$ ./scripts/e2e-real-llm.sh
```

The script rebuilt `app` and `worker`, started the stack with `LLM_TIMEOUT=30`, truncated
`classifications`, `tickets` and `messenger_messages`, and posted the 120 dataset tickets at 0.2 s
intervals with distinct `Idempotency-Key` values. It confirmed the endpoint was reachable from the
worker, then polled every 5 s until no ticket was `PENDING` and the `async` queue was empty.

Key output, quoted from `e2e-real-llm.txt`:

```text
Posted 120 tickets, non-202 responses: 0
Queue drained in 1038.9s (from the first POST until pending=0 and async=0).

   status   | tickets
------------+---------
 CLASSIFIED |     120
(1 row)

Total tickets: 120
Settled (CLASSIFIED + FALLBACK): 120
Pending: 0
FAILED: 0
Messenger async rows: 0
Messenger failed rows: 0

 method | classifications
--------+-----------------
 llm    |             120
(1 row)

 attempts | classifications
----------+-----------------
        1 |             120
(1 row)

     provider      |   model    | classifications
-------------------+------------+-----------------
 openai-compatible | qwen2.5:7b |             120
(1 row)

Received deliveries: 120
Handled acknowledgements: 120
Messenger retry warnings: 0
Messages removed after exhausting retries: 0

PASS: 120 posted, 120 present, 120 settled, no ticket lost.
```

Interpretation: all 120 tickets went through `POST /api/tickets`, the real model, validation and
the handler. None needed the rules fallback and none was retried. The 1038.9 s drain is a
single-CPU local-model figure, not a throughput benchmark.

## 3. k6 load test of the API

Script: `scripts/load.js`. Raw output: `docs/evidence/load-test.txt`.

The stack was started with `LLM_BASE_URL=` (empty). The worker's environment confirmed
`LLM_BASE_URL=''`, so every ticket took the permanent-error path to `RulesClassifier`. The run was:

```text
$ docker run --rm -i --network symfony_default \
    -e BASE_URL=http://app:8080 -e RATE=10 -e DURATION=30s \
    -e PRE_ALLOCATED_VUS=20 -e MAX_VUS=100 -e RUN_ID=load-20261212T220510Z \
    grafana/k6 run - < scripts/load.js
```

Measured summary:

```text
checks_total.......: 602     20.042371/s
checks_succeeded...: 100.00% 602 out of 602

✓ POST /api/tickets returns 202
✓ response contains an id

http_req_duration..............: avg=35.61ms min=33.94ms med=35.15ms p(50)=35.15ms p(90)=36.57ms p(95)=38.88ms p(99)=44.7ms  max=53.3ms
http_req_failed................: 0.00%  0 out of 301
http_reqs......................: 301    10.021185/s

iterations.....................: 301    10.021185/s
vus_max........................: 20     min=20       max=20

k6 exit status: 0
Post-load drain (k6 exit to pending=0 and async=0): 0.8s
Total measured window (first k6 start to drained): 33.4s
Pending: 0
Messenger async rows: 0

  status  | tickets
----------+---------
 FALLBACK |     301
(1 row)

 method | classifications
--------+-----------------
 rules  |             301
(1 row)
```

The 301 iterations are 10 per second over 30 seconds plus the first iteration at start-up, as
reported by k6. The queue drained 0.8 s after k6 exited; the whole measured window was 33.4 s.
These numbers apply to this host, this Compose stack, PHP's built-in server with eight workers and
the rules fallback. They are not a throughput claim about a different deployment or about the LLM.

## 4. OpenAPI check

`docs/openapi.yaml` describes `/health`, `POST /api/tickets`, `GET /api/tickets` and
`GET /api/tickets/{id}`, including `X-API-Key`, `Idempotency-Key`, status codes, the `Location`
header and the JSON error body.

Raw requests and responses: `docs/evidence/openapi-check.txt`. The check covered:

- `GET /health` → `200`
- `POST /api/tickets` without `X-API-Key` → `401` (`The X-API-Key header is required.`)
- `POST /api/tickets` with a wrong key → `401` (`Invalid API key.`)
- `POST /api/tickets` without `Idempotency-Key` → `400`
- invalid JSON → `400`; missing `body` → `422`
- new ticket → `202` with `Location`
- same key and payload → `200`; same key, different payload → `409`
- `GET /api/tickets/{id}` known UUID → `200`; unknown UUID → `404` JSON
- malformed UUID → framework `404` page (documented as such in the OpenAPI file)
- `GET /api/tickets` page → `200` with `{items, page, per_page, total}`
- invalid `status`, `page=0`, `per_page=101` → `400` with the exact messages

## 5. Final quality gates

Run after the README, architecture, OpenAPI and scripts were written. No PHP source changed in
Phase 5, so the suite is the Phase 4 suite with the same count.

```text
$ docker compose run --rm --no-deps app composer lint
PHP CS Fixer 3.95.33 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.3.37
Loaded config default from "/app/.php-cs-fixer.dist.php".
Running analysis on 11 cores with 10 files per process.
Using cache file ".php-cs-fixer.cache".
  0/87 [░░░░░░░░░░░░░░░░░░░░░░░░░░░░]   0%
  9/87 [▓▓░░░░░░░░░░░░░░░░░░░░░░░░░░]  10%
 18/87 [▓▓▓▓▓░░░░░░░░░░░░░░░░░░░░░░░]  20%
 35/87 [▓▓▓▓▓▓▓▓▓▓▓░░░░░░░░░░░░░░░░░]  40%
 53/87 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓░░░░░░░░░░░]  60%
 61/87 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓░░░░░░░░░]  70%
 70/87 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓░░░░░░]  80%
 87/87 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%

Found 0 of 87 files that can be fixed in 1.423 seconds, 186.00 MB memory used
EXIT:0
```

```text
$ docker compose run --rm --no-deps app composer analyse
Note: Using configuration file /app/phpstan.neon.

 [OK] No errors
EXIT:0
```

```text
$ docker compose run --rm app composer test
PHPUnit 12.5.48 by Sebastian Bergmann and contributors.
Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml

......................[error] Uncaught PHP Exception Symfony\Component\HttpKernel\Exception\NotFoundHttpException: "No route found for "GET http://localhost/api/tickets/not-a-uuid"" at RouterListener.php line 192
........................................... 65 / 77 ( 84%)
............                                                      77 / 77 (100%)

Time: 00:28.233, Memory: 52.50 MB

OK (77 tests, 396 assertions)
EXIT:0
```

The `[error]` line is the expected `404` logged by the malformed-ticket-id test.

## 6. Publication and CI

- 2026-12-13: pre-publication audit recorded in
  [`publish-audit.md`](publish-audit.md); no tracked `.env`, token or private key, and every commit
  uses the GitHub noreply author address.
- Branch renamed `master` to `main`; MIT `LICENSE` added.
- Repository published at <https://github.com/Achraf-Rejouan/ticket-triage-symfony> (public) with
  the PRD description and six topics.
- First GitHub Actions run, `49073824672`, passed in 58 s. Its only annotation was the Node.js 20
  deprecation of `actions/checkout@v4`.
- `actions/checkout` updated to v5 in commit `bf9986b`; run `49073945553` passed in 1m1s with no
  annotation. Raw `gh` output is in [`ci-first-run.md`](ci-first-run.md).
- The three quality gates were re-run locally on 2026-12-13 after the evidence sanitization:
  `Found 0 of 87 files that can be fixed`, PHPStan `[OK] No errors`, PHPUnit
  `OK (77 tests, 396 assertions)`.

## Number audit

The audit grepped `README.md`, `docs/architecture.md`, `docs/learning-notes.md`,
`docs/backlog.md`, `data/eval/README.md` and every commit message for decimals, percentages,
durations and counts. Each hit was classified as a measurement, a configuration/contract constant,
or an identifier (HTTP status, port, IP, version, commit hash). Identifiers and constants are not
performance claims; the ones quoted in prose are recorded in the configuration block above, in
`docs/openapi.yaml`, or in the file that defines them.

Measured figures and their evidence:

| Figure | Where it appears | Evidence |
|---|---|---|
| 120 rows; 40 ar / 40 en / 40 fr; 24 per category; 30 per priority; 2 per cell; sha256 `d52fa74a…` | README, architecture, dataset README, commits `f161d2f`, `bf1d392` | `docs/evidence/phase-5.md` re-count and `data/eval/tickets.jsonl` |
| 30 review entries; AI check category 26/30, priority 26/30, language 30/30 (not human) | README, `data/eval/REVIEW.md`, `label-review-ai.md` | `docs/evidence/label-review-ai.md` |
| 77 tests, 396 assertions; 0 of 87 files; PHPStan no errors | README, commits `e6871f3`, `bf1d392` | `docs/evidence/phase-5.md` final gates |
| 50 parallel POSTs; 49× `200`; 1× `202`; 1 id; 1 row | README, commit `b4dfdf4` | `docs/evidence/concurrency-check.txt` |
| Rules 0.450/0.476/54, 0.408/0.376/49, 1.000/1.000/120 | README | `docs/evidence/eval-rules.md` |
| 10 s run 1: 0.633/0.613/76, 0.642/0.635/77, 0.967/0.983/116, 4 errors, p50 7394.7 ms, p95 9709.7 ms, 906.9 s | README, learning notes, commit `bf1d392` | `docs/evidence/eval-llm-run-1.md` |
| 10 s run 2: same scores, p50 7397.8 ms, p95 9719.5 ms, 906.6 s | README, learning notes | `docs/evidence/eval-llm-run-2.md` |
| 30 s run: 0.658/0.625/79, 0.675/0.662/81, 1.000/1.000/120, 0 errors, p50 8245.5 ms, p95 10822.7 ms, 1028.2 s | README, learning notes | `docs/evidence/eval-llm-timeout-30s.md` |
| E2E: 120 posted, 120 `CLASSIFIED`, 0 `FALLBACK`, 0 `FAILED`, 0 retries, 0 lost, 1038.9 s, 0.2 s POST delay | README, architecture, learning notes | `docs/evidence/e2e-real-llm.txt` |
| Load: 301 POSTs, 10/s, 30 s, p50 35.15 ms, p95 38.88 ms, p99 44.70 ms, 0 % errors, 0.8 s drain, 33.4 s window | README, learning notes | `docs/evidence/load-test.txt` |
| 7.6B parameters; `Q4_K_M`; model digest `845dbda0…` | README, phase-5 header, `ollama-setup.md` | `docs/evidence/ollama-setup.md` and the evaluation reports |
| 10 s and 30 s request timeouts; four 10 s failures; HTTP 500 at 10 s | README, reports, phase-4 | `docs/evidence/eval-llm-run-1.md`, `eval-llm-run-2.md`, `eval-llm-timeout-30s.md`, `phase-4.md` |
| 1 s / 2 s / 4 s retry delays; 3 retries; 60 s redelivery; 1 s delayed check; 2 s test redelivery | README, architecture, learning notes, commits `81e477d`, `8430e48` | `docs/evidence/phase-5.md` configuration block (`config/packages/messenger.yaml`) |
| 8 PHP server workers; PHP 8.3.37; Symfony 7.4.26; PostgreSQL 16.16 | README, architecture, learning notes | `docs/evidence/phase-5.md` configuration block |
| Subject 255, body 20 000, idempotency key 255, summary 200 characters | README, architecture | `docs/openapi.yaml` and the code constants (`TicketContent`, `ClassificationResult`) |

**Untraceable numbers: none found.** The audit did find one wrong statement and corrected it: the
first draft said `gh` was not installed. `gh` is installed and authenticated; at the time of the
audit the checkout had no remote, so `gh run list` failed with "failed to determine base repo". The
repository was published afterwards, and the real CI output is in
[`ci-first-run.md`](ci-first-run.md).

## Not measured

- Human agreement with the synthetic labels. The 30-ticket check in
  `docs/evidence/label-review-ai.md` is AI-only and non-independent; no human reviewed it.
- Any second model, provider, quantization or GPU.
- Throughput and latency under production traffic, a real web server, or more than one worker
  container.
- The effect of Messenger retries on the four 10-second evaluation timeouts; the end-to-end run
  had no retries to observe.
