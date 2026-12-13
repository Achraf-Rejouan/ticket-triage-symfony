# Phase 4 verification

- Date: 2026-12-12
- Measured code commit: e18838b (e18838b5f2c9a9fb8025d74d20d503da33fa86d1) for the LLM runs and
  the quality gates. The rules report and the timing probes were produced at f161d2f; the only
  code change before e18838b was adding the request-timeout row to the report provenance.
- Dataset: `data/eval/tickets.jsonl`, sha256
  `d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360`
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13
- Docker 29.10.1, Docker Compose 5.8.1
- Containers: PHP 8.3.37, Symfony v7.4.26, PostgreSQL 16.16
- Model: `qwen2.5:7b`, 7.6B parameters, `Q4_K_M`, digest
  `845dbda0ea48ed749caafd9e6037047aa19acfcfd82e704d7ca97d631a0b697e`, served by Ollama on
  `172.17.0.1:11434` and reached from Compose as `host.docker.internal:11434/v1`
- Request timeout: 10 seconds (`LLM_TIMEOUT=10`)
- ANSI color sequences were removed for readability; no other edits.
- The evidence commit follows the measured code commit and changes documentation only.

The reports in this directory are the primary evidence for the evaluation: each one records its
own date, commit, dataset hash, provider, model, endpoint and timeout. This file records the
wrapping commands and the quality gates for the same commit.

## Why the commands wrap the container

The app image excludes `.git` and `docs/`. The evaluation command reads the commit from `.git`
without calling git, and writes the report to `docs/evidence/`. The runs therefore mount both
read-only/read-write:

```bash
docker compose run --rm --no-deps \
  -v "$PWD/.git:/app/.git:ro" \
  -v "$PWD/docs/evidence:/app/docs/evidence" \
  app php bin/console app:eval --provider=...
```

The command recorded inside a report is the inner `bin/console app:eval ...` invocation, not the
Compose wrapper.

## Quality gates

```text
$ docker compose run --rm --no-deps app composer lint
Found 0 of 87 files that can be fixed in 0.971 seconds, 186.00 MB memory used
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

Time: 00:29.556, Memory: 52.50 MB

OK (77 tests, 396 assertions)
EXIT:0
```

The `[error]` line is the expected 404 logged by the malformed-ticket-id test. The new unit tests
cover hand-computed macro-F1 and per-class counts, the confusion matrix including the `failed`
column, nearest-rank percentiles, fence stripping, and the evaluation runner's one-re-prompt and
no-fallback behaviour.

## Rules baseline

```text
$ docker compose run --rm --no-deps ... app php bin/console app:eval --provider=rules

Evaluation: rules
=================

 ---------- ---------- ---------- -----------------
  Field      Accuracy   Macro-F1   Correct / total
 ---------- ---------- ---------- -----------------
  category   0.450      0.476      54 / 120
  priority   0.408      0.376      49 / 120
  language   1.000      1.000      120 / 120
 ---------- ---------- ---------- -----------------

 Tickets: 120, failed: 0, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 0.0 s
 [OK] Report written to /app/docs/evidence/eval-rules.md
```

Full report: `docs/evidence/eval-rules.md`.

## LLM timing probe

The first five tickets were run before the full runs to estimate the duration, as the phase plan
asks. The first probe hit the model's cold start: two of five requests exceeded the 10-second
timeout and counted as failures. The wall clock was 41.8 seconds.

The immediate warm probe had no failures and took 35.6 seconds for five tickets, so a 120-ticket
run was estimated at about 14 minutes, below the 60-minute threshold. Both full runs were then
executed.

```text
$ ... app php bin/console app:eval --provider=llm --limit=5 ...   # cold
Tickets: 5, failed: 2, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 41.8 s

$ ... app php bin/console app:eval --provider=llm --limit=5 ...   # warm
Tickets: 5, failed: 0, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 35.6 s
```

Reports: `docs/evidence/eval-llm-probe.md` and `docs/evidence/eval-llm-probe-warm.md`. They were
generated one commit before the timeout row was added to the report provenance; their run details
still show the provider-error counts and latencies.

## LLM full run 1

```text
$ docker compose run --rm --no-deps ... app php bin/console app:eval --provider=llm \
    --output=docs/evidence/eval-llm-run-1.md --model-parameters=7.6B --model-quantization=Q4_K_M

Evaluation: llm
===============

 ---------- ---------- ---------- -----------------
  Field      Accuracy   Macro-F1   Correct / total
 ---------- ---------- ---------- -----------------
  category   0.633      0.613      76 / 120
  priority   0.642      0.635      77 / 120
  language   0.967      0.983      116 / 120
 ---------- ---------- ---------- -----------------

 Tickets: 120, failed: 4, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 906.9 s
 [OK] Report written to /app/docs/evidence/eval-llm-run-1.md
```

The wrapper wall clock was 15m08.270s. Full report: `docs/evidence/eval-llm-run-1.md`.

## LLM full run 2

```text
$ ... app php bin/console app:eval --provider=llm \
    --output=docs/evidence/eval-llm-run-2.md --model-parameters=7.6B --model-quantization=Q4_K_M

Evaluation: llm
===============

 ---------- ---------- ---------- -----------------
  Field      Accuracy   Macro-F1   Correct / total
 ---------- ---------- ---------- -----------------
  category   0.633      0.613      76 / 120
  priority   0.642      0.635      77 / 120
  language   0.967      0.983      116 / 120
 ---------- ---------- ---------- -----------------

 Tickets: 120, failed: 4, invalid outputs: 0, re-prompts: 0, fence strips: 0, wall clock: 906.6 s
 [OK] Report written to /app/docs/evidence/eval-llm-run-2.md
```

The wrapper wall clock was 15m07.909s. Full report: `docs/evidence/eval-llm-run-2.md`.

## Variance between the two runs

| Measure | Run 1 | Run 2 | Difference |
|---|---|---|---|
| Category accuracy | 0.633 | 0.633 | 0 |
| Category macro-F1 | 0.613 | 0.613 | 0 |
| Priority accuracy | 0.642 | 0.642 | 0 |
| Priority macro-F1 | 0.635 | 0.635 | 0 |
| Language accuracy | 0.967 | 0.967 | 0 |
| Tickets with no answer | 4 | 4 | 0 |
| Latency p50 | 7394.7 ms | 7397.8 ms | +3.1 ms |
| Latency p95 | 9709.7 ms | 9719.5 ms | +9.8 ms |
| Prompt tokens | 44382 | 44382 | 0 |
| Completion tokens | 3880 | 3880 | 0 |

The aggregate scores did not vary: temperature is 0 and the prompt is fixed. Per-ticket outputs
were not stored, so the reports prove identical counts, not row-by-row equality. Four failures
also repeated; the run details show 0 invalid outputs and 4 provider errors. All 120 latency
values are in the reports' p50/p95 calculation; the raw per-ticket values are not printed.

## Provider-side confirmation of the four failures

Ollama's own log confirms that each provider error is a 10-second timeout, not a schema problem.
The two run windows (local time, UTC+1) contain exactly four `500` responses each, every one at
`10s`:

```text
# Run 1: 21:34:22 - 21:49:30 local
2026/12/12 - 21:40:29 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 21:44:05 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 21:47:37 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 21:49:07 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"

# Run 2: 21:49:35 - 22:04:42 local
2026/12/12 - 21:55:41 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 21:59:17 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 22:02:49 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
2026/12/12 - 22:04:19 | 500 | 10s | 172.19.0.5 | POST "/v1/chat/completions"
```

The neighbouring `srv stop: cancel task` lines show the model generation being cancelled when the
client timeout fires. Ollama logs `500` for that cancellation, which the adapter classifies as a
transient error. No invalid-output error occurred in either run.

## Not measured

- Human agreement with the labels. A later **AI-only** check (2026-12-13) is recorded in
  `docs/evidence/label-review-ai.md`, but it is weak and non-independent; no human reviewed the
  sample, so no human agreement rate is claimed.
- Production retry recovery for the four timed-out requests. The evaluation has no Messenger retry
  by design.
- Any other model, provider, GPU, quantization or prompt variant. The numbers describe
  `qwen2.5:7b Q4_K_M` on this CPU with the committed prompt.
