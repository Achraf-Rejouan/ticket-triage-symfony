# TicketTriage

TicketTriage classifies free-text support tickets (category, priority, language, summary) with
an LLM that is treated as an unreliable dependency: output is validated, retried and replaced by
a rules-based fallback when it fails. Classification is asynchronous, idempotent and measured
against a labelled evaluation set.

**Status: Phase 0 only.** The repository scaffold, the Docker stack, the quality gates and the
documentation skeleton exist. The API does not exist yet. See `docs/PRD.md` §11 for the plan.

## What exists today

- Symfony 7.4 LTS application skeleton, PHP 8.3 inside containers, `declare(strict_types=1)`
  enforced by PHP-CS-Fixer.
- Docker Compose stack with `app`, `worker` and `db` (PostgreSQL 16). The database has **no host
  port**; the app and worker reach it over the Compose network.
- Doctrine migrations, including the table used by the Messenger Doctrine transport.
- A Messenger worker consuming the `async` transport, and a `failed` transport configured.
- `composer lint`, `composer analyse`, `composer test` and the matching Makefile targets.
- GitHub Actions workflow running the three gates against a PostgreSQL 16 service. **It has not
  been executed on GitHub yet.**
- Documentation skeleton and ADR 0001.

## Quick start

```bash
cp .env.example .env          # host tooling only; the stack sets its own environment
docker compose up -d --build
docker compose ps
```

The API listens on <http://localhost:8080>. Until Phase 1 adds routes, every path returns a
Symfony 404: that is the expected behaviour of the scaffold.

Stop the stack with `docker compose down`. Use `docker compose down -v` to also drop the database
volume.

## Commands

| Command | Purpose |
|---|---|
| `docker compose up -d --build` / `make up` | start app, worker and database |
| `composer lint` / `make lint` | PHP-CS-Fixer in dry-run mode |
| `composer analyse` / `make analyse` | PHPStan level 6 |
| `composer test` / `make test` | PHPUnit |
| `make console` | `bin/console` inside the app container |
| `make migrate` | Doctrine migrations inside the app container |

`make eval`, `make concurrency` and `make load` are placeholders that refuse to run until their
phases (PRD §11) build them.

## Tests and the database

The database is not published on the host. Tests that need PostgreSQL will run inside the app
container (`docker compose exec app composer test`) or in CI against the `postgres` service.
The Phase 0 smoke test only boots the kernel, so `composer test` also works on the host.

## Known limits

- No API endpoints, authentication, LLM adapter, evaluation command or load test yet
  (Phases 1 to 5).
- The GitHub Actions workflow is committed but has not run on GitHub; CI is not proven green.
- The container runs PHP's built-in development server. It is a local development setup, not a
  production web server.
- The app image includes dev dependencies so tests can run inside the container.
- Host PHP is 8.5 while the containers pin PHP 8.3. Composer's `platform.php` is set to `8.3`, so
  `composer.lock` matches the container.
- No measured performance or accuracy figures exist yet. Anything not measured will be reported
  as "not measured".

## Documentation

- `docs/PRD.md`: requirements and delivery plan
- `docs/architecture.md`: current components and planned layers
- `docs/adr/`: architecture decision records
- `docs/learning-notes.md`: notes on the Symfony/Doctrine/Messenger constructs used
- `docs/backlog.md`: ideas that are deliberately out of scope
- `docs/evidence/`: raw command output backing every reported figure
