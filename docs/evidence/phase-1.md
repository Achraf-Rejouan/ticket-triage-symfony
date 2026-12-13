# Phase 1 verification

- Date: 2026-12-11T22:21:45+01:00
- Git commit: 8973f02 (8973f02cc8bfa433012741c82a6c3d3ee8a59773)
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13, Composer 2.11.4
- Docker 29.10.1, Docker Compose 5.8.1
- Containers: PHP 8.3.37, Symfony v7.4.26, postgres (PostgreSQL) 16.16 (Debian 16.16-1.pgdg13+1)
- ANSI color sequences were removed for readability. The absolute project path was
  replaced with `<project>` for publication; no measured value changed.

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
  0/34 [░░░░░░░░░░░░░░░░░░░░░░░░░░░░]   0%
 34/34 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%


Found 0 of 34 files that can be fixed in 0.241 seconds, 20.00 MB memory used
```
Exit code: 0

## composer analyse

```text
$ composer analyse
Note: Using configuration file <project>/phpstan.neon.

 [OK] No errors                                                                 

```
Exit code: 0

## Tests

The database is not published on the host, so the suite runs in the app container.

```text
$ docker compose run --rm app composer test
 Container symfony-db-1 Running 
 Container symfony-db-1 Waiting 
 Container symfony-db-1 Healthy 
 Container symfony-app-run-b8ed128f6ce2 Creating 
 Container symfony-app-run-b8ed128f6ce2 Created 
PHPUnit 12.5.48 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.3.37
Configuration: /app/phpunit.dist.xml

............[error] Uncaught PHP Exception Symfony\Component\HttpKernel\Exception\NotFoundHttpException: "No route found for "GET http://localhost/api/tickets/not-a-uuid"" at RouterListener.php line 192
.........                                             21 / 21 (100%)

Time: 00:01.684, Memory: 50.50 MB

OK (21 tests, 61 assertions)
```
Exit code: 0

The `[error]` line is Symfony logging the 404 produced by the malformed-ticket-id test; the
test asserts that 404 and passes.

## Stack state

```text
$ docker compose ps
NAME               IMAGE            COMMAND                  SERVICE   CREATED          STATUS                    PORTS
symfony-app-1      symfony-app      "docker-php-entrypoi…"   app       3 minutes ago    Up 2 minutes (healthy)    0.0.0.0:8080->8080/tcp, [::]:8080->8080/tcp
symfony-db-1       postgres:16      "docker-entrypoint.s…"   db        34 minutes ago   Up 34 minutes (healthy)   5432/tcp
symfony-worker-1   symfony-worker   "docker-php-entrypoi…"   worker    2 minutes ago    Up 2 minutes              8080/tcp
```

## Not run

- The GitHub Actions workflow has not been executed on GitHub.
- No classification, evaluation or load-test figure exists in Phase 1.
