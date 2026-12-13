# AI label review of the 30-ticket sample

- Date (UTC): 2026-12-13
- Git commit at review time: `e864ccd` (`e864ccd43422e6ab03ecb273783ac8f9cce81be1`)
- Reviewer: **AI agent (opencode, DeepSeek V4.1 Flash Free)**
- **AI-reviewed sample, not human-reviewed.**
- The same agent family wrote the dataset labels (DeepSeek V4.1 Flash), so this is a weak, non-independent check.
- Dataset: `data/eval/tickets.jsonl`, sha256 `d52fa74ac74a8a71e3d1523e3cd2617f358968c19471d61fb30a3fd86fc40360`
- Dataset changed: **no**. No label in `tickets.jsonl` was edited.

## Method

The 30 sample texts were extracted into a temporary file with the labels removed, then the
agent assigned `category`, `priority` and `language` from the PRD section 4 definitions and
the definitions in `data/eval/README.md`. The answers were written to a separate file before
the comparison. Two sample labels had been visible in earlier conversation context
(`eval-0035`, `eval-0039`); both answers were still decided from the text. The main limitation
is the shared model family, not those two rows.

## Agreement

| Field | Agreement | Rate |
|---|---|---|
| category | 26 / 30 | 0.867 |
| priority | 26 / 30 | 0.867 |
| language | 30 / 30 | 1.000 |

These are AI-versus-dataset agreement rates. They are **not human agreement** and must not
be reported as such.

## Comparison output

```text
agreement totals:
category: 26/30 = 0.867
priority: 26/30 = 0.867
language: 30/30 = 1.000
disagreements: 8
3 eval-0037
  category: agent=feature_request dataset=account_access
4 eval-0013
  priority: agent=high dataset=medium
9 eval-0083
  category: agent=account_access dataset=other
15 eval-0101
  category: agent=other dataset=technical_issue
18 eval-0017
  priority: agent=high dataset=medium
23 eval-0095
  priority: agent=low dataset=medium
25 eval-0049
  category: agent=other dataset=technical_issue
29 eval-0066
  priority: agent=urgent dataset=high
```

## All 30 answers (agent / dataset)

| # | id | category | priority | language |
|---|---|---|---|---|
| 1 | `eval-0035` | `billing` / `billing` | `low` / `low` | `en` / `en` |
| 2 | `eval-0039` | `billing` / `billing` | `medium` / `medium` | `fr` / `fr` |
| 3 | `eval-0037` | `feature_request` / `account_access` **≠** | `low` / `low` | `fr` / `fr` |
| 4 | `eval-0013` | `account_access` / `account_access` | `high` / `medium` **≠** | `ar` / `ar` |
| 5 | `eval-0116` | `other` / `other` | `high` / `high` | `ar` / `ar` |
| 6 | `eval-0114` | `account_access` / `account_access` | `medium` / `medium` | `fr` / `fr` |
| 7 | `eval-0021` | `feature_request` / `feature_request` | `urgent` / `urgent` | `en` / `en` |
| 8 | `eval-0089` | `feature_request` / `feature_request` | `low` / `low` | `ar` / `ar` |
| 9 | `eval-0083` | `account_access` / `other` **≠** | `urgent` / `urgent` | `en` / `en` |
| 10 | `eval-0063` | `billing` / `billing` | `high` / `high` | `ar` / `ar` |
| 11 | `eval-0082` | `technical_issue` / `technical_issue` | `medium` / `medium` | `ar` / `ar` |
| 12 | `eval-0070` | `feature_request` / `feature_request` | `urgent` / `urgent` | `ar` / `ar` |
| 13 | `eval-0079` | `account_access` / `account_access` | `low` / `low` | `fr` / `fr` |
| 14 | `eval-0112` | `billing` / `billing` | `high` / `high` | `ar` / `ar` |
| 15 | `eval-0101` | `other` / `technical_issue` **≠** | `low` / `low` | `ar` / `ar` |
| 16 | `eval-0002` | `billing` / `billing` | `urgent` / `urgent` | `en` / `en` |
| 17 | `eval-0011` | `other` / `other` | `high` / `high` | `en` / `en` |
| 18 | `eval-0017` | `account_access` / `account_access` | `high` / `medium` **≠** | `fr` / `fr` |
| 19 | `eval-0047` | `account_access` / `account_access` | `high` / `high` | `en` / `en` |
| 20 | `eval-0096` | `technical_issue` / `technical_issue` | `urgent` / `urgent` | `en` / `en` |
| 21 | `eval-0060` | `technical_issue` / `technical_issue` | `medium` / `medium` | `ar` / `ar` |
| 22 | `eval-0030` | `feature_request` / `feature_request` | `high` / `high` | `en` / `en` |
| 23 | `eval-0095` | `other` / `other` | `low` / `medium` **≠** | `fr` / `fr` |
| 24 | `eval-0064` | `technical_issue` / `technical_issue` | `low` / `low` | `en` / `en` |
| 25 | `eval-0049` | `other` / `technical_issue` **≠** | `low` / `low` | `fr` / `fr` |
| 26 | `eval-0038` | `other` / `other` | `low` / `low` | `ar` / `ar` |
| 27 | `eval-0075` | `account_access` / `account_access` | `low` / `low` | `ar` / `ar` |
| 28 | `eval-0117` | `technical_issue` / `technical_issue` | `medium` / `medium` | `fr` / `fr` |
| 29 | `eval-0066` | `other` / `other` | `urgent` / `high` **≠** | `ar` / `ar` |
| 30 | `eval-0056` | `billing` / `billing` | `urgent` / `urgent` | `en` / `en` |

The disagreement ids and reasons are recorded in `data/eval/REVIEW.md`. No label was
changed; if the owner approves a correction, the old evaluation reports move to
`docs/evidence/archive/` and the evaluations are re-run on the new hash.
