COMPOSE ?= docker compose
CONSOLE = $(COMPOSE) exec app php bin/console
EVAL_PROVIDER ?= rules

.PHONY: help up down logs lint analyse test console migrate eval concurrency load e2e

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
	@echo "make eval         Evaluate the rules baseline (EVAL_PROVIDER=llm for the real provider)"
	@echo "make load         Run the k6 load test against the running stack"
	@echo "make e2e          Run the 120-ticket end-to-end check with the real model"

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

# The image excludes .git and docs/, so mount both: the report records the
# commit and is written where the repository can keep it.
eval:
	$(COMPOSE) run --rm \
		-v "$$(pwd)/.git:/app/.git:ro" \
		-v "$$(pwd)/docs/evidence:/app/docs/evidence" \
		app php bin/console app:eval --provider=$(EVAL_PROVIDER)

concurrency:
	./scripts/concurrency-check.sh

# k6 joins the Compose network so it can reach `app` without publishing a
# port. The measured run used an empty LLM_BASE_URL: every ticket takes the
# permanent-error path to the rules fallback.
load:
	docker run --rm -i --network symfony_default \
		-e BASE_URL=http://app:8080 \
		-e RATE=$${RATE:-10} \
		-e DURATION=$${DURATION:-30s} \
		-e RUN_ID=$${RUN_ID:-load-$$(date -u +%Y%m%dT%H%M%SZ)} \
		grafana/k6 run - < scripts/load.js

e2e:
	./scripts/e2e-real-llm.sh
