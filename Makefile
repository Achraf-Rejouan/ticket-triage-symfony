COMPOSE ?= docker compose
CONSOLE = $(COMPOSE) exec app php bin/console

.PHONY: help up down logs lint analyse test console migrate eval concurrency load

help:
	@echo "make up           Build and start app, worker and db (docker compose up -d --build)"
	@echo "make down         Stop the stack"
	@echo "make logs         Follow the stack logs"
	@echo "make lint         PHP-CS-Fixer in dry-run mode (composer lint)"
	@echo "make analyse      PHPStan (composer analyse)"
	@echo "make test         PHPUnit against the real PostgreSQL test database"
	@echo "make console      Open a bin/console prompt inside the app container"
	@echo "make migrate      Run Doctrine migrations inside the app container"
	@echo "make concurrency  Fire 50 parallel requests with one Idempotency-Key"
	@echo "make eval         Not available yet (PRD Phase 4)"
	@echo "make load         Not available yet (PRD Phase 5)"

up:
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

logs:
	$(COMPOSE) logs -f

lint:
	composer lint

analyse:
	composer analyse

# The database is not published on a host port, so the suite runs in the
# container. The test bootstrap creates and migrates the app_test database.
test:
	$(COMPOSE) run --rm app composer test

console:
	$(CONSOLE)

migrate:
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

eval:
	@echo "make eval is not available yet: bin/console app:eval arrives in PRD Phase 4."
	@exit 1

concurrency:
	./scripts/concurrency-check.sh

load:
	@echo "make load is not available yet: scripts/load.js arrives in PRD Phase 5."
	@exit 1
