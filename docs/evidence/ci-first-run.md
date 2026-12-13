# GitHub Actions: first runs

- Date: 2026-12-13
- Repository: <https://github.com/Achraf-Rejouan/ticket-triage-symfony>
- Workflow: `.github/workflows/ci.yml`, job `quality`
- Runner: GitHub-hosted `ubuntu-latest`, PHP 8.3, PostgreSQL 16 service container
- No GitHub token is printed below; `gh` reads it from the keyring.

## Run 1: first push, success

Commit `4463df9` (`docs: record the pre-publication audit`), branch `main`.

```text
$ gh run view 49073824672
✓ main CI · 49073824672
Triggered via push about 2 minutes ago

JOBS
✓ Lint, static analysis and tests in 58s (ID 150953200455)

ANNOTATIONS
! Node.js 20 is deprecated. The following actions target Node.js 20 but are being forced to run on Node.js 24: actions/checkout@v4. For more information see: https://github.blog/changelog/2025-09-19-deprecation-of-node-20-on-github-actions-runners/
Lint, static analysis and tests: .github#2

View this run on GitHub: https://github.com/Achraf-Rejouan/ticket-triage-symfony/actions/runs/49073824672
```

The job passed lint, static analysis and tests. The only annotation was the Node.js 20
deprecation of `actions/checkout@v4`, not a test failure.

## Run 2: checkout action updated, success

Commit `bf9986b` (`ci: update checkout to v5`), branch `main`.

```text
$ gh run view 49073945553
✓ main CI · 49073945553
Triggered via push about 1 minute ago

JOBS
✓ Lint, static analysis and tests in 1m1s (ID 150953581547)

View this run on GitHub: https://github.com/Achraf-Rejouan/ticket-triage-symfony/actions/runs/49073945553
```

No annotation. This is the run quoted as the CI result in the README and `docs/evidence/phase-5.md`.

## Run list

```text
$ gh run list --limit 5
completed	success	ci: update checkout to v5	CI	main	push	49073945553	1m5s	2026-12-13T05:54:30Z
completed	success	docs: record the pre-publication audit	CI	main	push	49073824672	1m2s	2026-12-13T05:52:59Z
```

## Repository metadata

```text
$ gh repo view Achraf-Rejouan/ticket-triage-symfony --json name,visibility,defaultBranchRef,description,repositoryTopics,url
{"defaultBranchRef":{"name":"main"},"description":"Symfony API that classifies support tickets with an LLM: async processing, retries, rules fallback, idempotency, measured evaluation","name":"ticket-triage-symfony","repositoryTopics":[{"name":"docker"},{"name":"llm"},{"name":"messenger"},{"name":"php"},{"name":"postgresql"},{"name":"symfony"}],"url":"https://github.com/Achraf-Rejouan/ticket-triage-symfony","visibility":"PUBLIC"}
```
