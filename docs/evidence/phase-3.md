# Phase 3 verification

- Date: 2026-12-12T13:00:00Z
- Measured code commit: 065a16c (065a16ca182b7e8f32e6c614b4bfe133085ed158)
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13, Composer 2.11.4
- Docker 29.10.1, Docker Compose 5.8.1
- Containers: PHP 8.3.37, Symfony v7.4.26, PostgreSQL 16.16
- ANSI color sequences were removed for readability. The absolute project path was
  replaced with `<project>` for publication; no measured value changed.
- The evidence commit follows the measured code commit and changes documentation only.

## composer lint

```text
$ composer lint
You are running PHP CS Fixer on PHP 8.5.13, but the minimum PHP version supported by your project in composer.json is PHP 8.2. Executing PHP CS Fixer on newer PHP versions may introduce syntax or features not yet available in PHP 8.2, which could cause issues under that version. It is recommended to run PHP CS Fixer on PHP 8.2, to fit your project specifics.
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.33 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "<project>/.php-cs-fixer.dist.php".
Running analysis on 11 cores with 10 files per process.
Using cache file ".php-cs-fixer.cache".
  0/67 [░░░░░░░░░░░░░░░░░░░░░░░░░░░░]   0%
 67/67 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%


Found 0 of 67 files that can be fixed in 0.345 seconds, 20.00 MB memory used
EXIT:0
```

## composer analyse

```text
$ composer analyse
Note: Using configuration file <project>/phpstan.neon.

 [OK] No errors                                                                 

EXIT:0
```

## Full test suite

The database is not published on the host, so the suite runs in the app container. It uses the
real PostgreSQL database, the real Doctrine Messenger transport and a real Messenger `Worker`.
Only the external LLM is replaced, by `FakeLlmClient`; no result in this run is model performance.

```text
$ docker compose run --rm app composer test
 Container symfony-db-1 Running 
 Container symfony-db-1 Waiting 
 Container symfony-db-1 Healthy 
 Container symfony-app-run-b3c6a1fdabd6 Creating 
 Container symfony-app-run-b3c6a1fdabd6 Created 
PHPUnit 12.5.48 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml

......................[error] Uncaught PHP Exception Symfony\Component\HttpKernel\Exception\NotFoundHttpException: "No route found for "GET http://localhost/api/tickets/not-a-uuid"" at RouterListener.php line 192
..................................          56 / 56 (100%)

Time: 00:29.560, Memory: 52.50 MB

OK (56 tests, 311 assertions)
EXIT:0
```

The `[error]` line is Symfony logging the 404 produced by the malformed-ticket-id test; the test
asserts that 404 and passes.

## New failure-mode tests, run one class at a time

These runs use the same commit and image as the full-suite run. They are included because a
class-level result is easier to read than one line in the full progress output.

```text
$ docker compose run --rm app bin/phpunit --filter 'DatabaseUnavailableTest'
Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml
.                                                                   1 / 1 (100%)
Time: 00:00.787, Memory: 46.50 MB
OK (1 test, 14 assertions)
EXIT:0
$ docker compose run --rm app bin/phpunit --filter 'HostileInputTest'
Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml
.                                                                   1 / 1 (100%)
Time: 00:00.819, Memory: 48.50 MB
OK (1 test, 15 assertions)
EXIT:0
$ docker compose run --rm app bin/phpunit --filter 'LlmOutageTest'
Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml
.                                                                   1 / 1 (100%)
Time: 00:10.660, Memory: 48.50 MB
OK (1 test, 32 assertions)
EXIT:0
$ docker compose run --rm app bin/phpunit --filter 'WorkerRedeliveryTest'
Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml
.                                                                   1 / 1 (100%)
Time: 00:04.572, Memory: 48.50 MB
OK (1 test, 16 assertions)
EXIT:0
```

## Test isolation check

`ApiTestCase::setUp()` runs `TRUNCATE TABLE classifications, tickets, messenger_messages CASCADE`
before every test. To check that this really isolates a class-level run, I truncated the three
tables, inserted one leftover ticket by hand, ran `LlmOutageTest` alone, and counted the rows
afterwards.

```text
$ docker compose exec -T db psql -U app -d app_test -c "TRUNCATE ...; INSERT INTO tickets ..."
TRUNCATE TABLE
INSERT 0 1

$ docker compose exec -T db psql -U app -d app_test -c "SELECT COUNT(*) FROM tickets;"
 count 
-------
     1
(1 row)


$ docker compose run --rm app bin/phpunit --filter 'LlmOutageTest'

Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml

.                                                                   1 / 1 (100%)

Time: 00:11.697, Memory: 48.50 MB

OK (1 test, 32 assertions)

$ docker compose exec -T db psql -U app -d app_test -c "SELECT COUNT(*) FROM tickets;"
 count 
-------
     3
(1 row)
```

The leftover row was truncated and the test still asserted exactly three tickets, so the count
assertions are not passing by accident. The full suite takes about 30 seconds because the
killed-worker test waits for the test-only two-second redelivery timeout and total outage spends
about 11 seconds in retry backoff.

### Note on one intermediate failure

During development, the first isolated `LlmOutageTest` run failed with
`No ticket may be lost. Failed asserting that 4 is identical to 3.` The fourth row was a
`hostile-body` ticket from the preceding manual `HostileInputTest` run. The same two commands were
run again in the same order and passed, and the isolation check above shows that `setUp()`
truncates a manually inserted leftover row. The exact cause of that one occurrence was not
reproduced; no assertion was changed to get the suite green, and the recorded full-suite run is
the one shown above.

## Not run

- No real LLM provider (hosted or Ollama) was called, so there is no model accuracy, model latency
  or token measurement. `FakeLlmClient` output is not model performance.
- The GitHub Actions workflow has not been executed on GitHub. The workflow runs
  `composer lint`, `composer analyse` and `composer test`, and now provides the Messenger and LLM
  variables plus a `.env` copied from `.env.example`; being configured is not the same as being
  proven green in CI.
- The evaluation command (`app:eval`) arrives in Phase 4 and the k6 load test in Phase 5.
