# Backlog

Ideas that are deliberately **outside** the PRD scope. They are recorded here instead of being
implemented. Nothing in this file is built.

- Rate limiting per API key (outside the PRD).
- A read-only web dashboard for support leads (PRD excludes frontends).
- A dead-letter inspection UI; for now failed messages are inspected with
  `messenger:failed:show` or SQL.
- Re-classify `FALLBACK` tickets with the LLM when the provider recovers. The PRD only requires
  the fallback; a scheduled re-classification job is extra scope.
- Provider failover between two LLM vendors (the PRD has one OpenAI-compatible adapter and a
  rules fallback).
- Prometheus metrics endpoint (the PRD asks for structured logs, not a metrics stack).
- A production web server image (nginx + php-fpm) instead of PHP's built-in server.
- OpenAPI client generation for integrators.
- Multi-tenancy, user accounts and email ingestion (explicit PRD non-goals).
