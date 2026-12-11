# Phase 0 verification

- Date: 2026-12-11T21:53:11+01:00
- Git commit: 3a93959 (3a93959e410406edbcee16125396acd08a41e735)
- Host: Arch Linux, kernel 7.3.8-arch1-1, PHP 8.5.13, Composer 2.11.4
- Docker 29.10.1, Docker Compose 5.8.1
- Containers: PHP 8.3.37, Symfony v7.4.26, postgres (PostgreSQL) 16.16 (Debian 16.16-1.pgdg13+1)
- ANSI color sequences were removed for readability; no other edits.

## composer lint

```text
$ composer lint
You are running PHP CS Fixer on PHP 8.5.13, but the minimum PHP version supported by your project in composer.json is PHP 8.2. Executing PHP CS Fixer on newer PHP versions may introduce syntax or features not yet available in PHP 8.2, which could cause issues under that version. It is recommended to run PHP CS Fixer on PHP 8.2, to fit your project specifics.
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.33 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "/home/achraf_rejouan/Downloads/Projects/symfony/.php-cs-fixer.dist.php".
Running analysis on 11 cores with 10 files per process.
Using cache file ".php-cs-fixer.cache".
 0/6 [░░░░░░░░░░░░░░░░░░░░░░░░░░░░]   0%
 6/6 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%


Found 0 of 6 files that can be fixed in 0.001 seconds, 18.00 MB memory used
```
Exit code: 0

## composer analyse

```text
$ composer analyse
Note: Using configuration file /home/achraf_rejouan/Downloads/Projects/symfony/phpstan.neon.

 [OK] No errors                                                                 

```
Exit code: 0

## composer test

```text
$ composer test
PHPUnit 12.5.48 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.5.13
Configuration: /home/achraf_rejouan/Downloads/Projects/symfony/phpunit.dist.xml

.                                                                   1 / 1 (100%)

Time: 00:00.039, Memory: 20.00 MB

OK (1 test, 1 assertion)
```
Exit code: 0

## Stack state

```text
$ docker compose ps
NAME               IMAGE            COMMAND                  SERVICE   CREATED         STATUS                   PORTS
symfony-app-1      symfony-app      "docker-php-entrypoi…"   app       4 minutes ago   Up 4 minutes (healthy)   0.0.0.0:8080->8080/tcp, [::]:8080->8080/tcp
symfony-db-1       postgres:16      "docker-entrypoint.s…"   db        5 minutes ago   Up 5 minutes (healthy)   5432/tcp
symfony-worker-1   symfony-worker   "docker-php-entrypoi…"   worker    4 minutes ago   Up 4 minutes             8080/tcp
```

```text
$ docker compose exec -T app php bin/console doctrine:migrations:status
+----------------------------------------------------------------------------------------------------------------------+
| Configuration                                                                                                        |
+----------------------+----------------------+------------------------------------------------------------------------+
| Storage              | Type                 | Doctrine\Migrations\Metadata\Storage\TableMetadataStorageConfiguration |
|                      | Table Name           | doctrine_migration_versions                                            |
|                      | Column Name          | version                                                                |
|----------------------------------------------------------------------------------------------------------------------|
| Database             | Driver               | Symfony\Bridge\Doctrine\Middleware\IdleConnection\Driver               |
|                      | Name                 | app                                                                    |
|----------------------------------------------------------------------------------------------------------------------|
| Versions             | Previous             | 0                                                                      |
|                      | Current              | DoctrineMigrations\Version20261211220000                               |
|                      | Next                 | Already at latest version                                              |
|                      | Latest               | DoctrineMigrations\Version20261211220000                               |
|----------------------------------------------------------------------------------------------------------------------|
| Migrations           | Executed             | 1                                                                      |
|                      | Executed Unavailable | 0                                                                      |
|                      | Available            | 1                                                                      |
|                      | New                  | 0                                                                      |
|----------------------------------------------------------------------------------------------------------------------|
| Migration Namespaces | DoctrineMigrations   | /app/migrations                                                        |
+----------------------+----------------------+------------------------------------------------------------------------+
```

## HTTP and host ports

```text
$ curl -s -o /dev/null -w %{http_code} http://localhost:8080/
HTTP 404
```

The scaffold has no routes yet, so 404 is expected.

```text
$ ss -ltnp | grep -E ":(5432|8080)"
LISTEN 0      4096         0.0.0.0:8080       0.0.0.0:*   
LISTEN 0      4096            [::]:8080          [::]:*   
```

Only 8080 is published. PostgreSQL is reachable only on the Compose network.

## Not run

- The GitHub Actions workflow has not been executed on GitHub.
- No evaluation, load test or accuracy figure exists in Phase 0.
