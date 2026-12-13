# Evaluation dataset

`tickets.jsonl` contains **120 synthetic support tickets**. None of it comes from a real customer,
a real inbox or a production database. The tickets were written by the coding assistant (an LLM,
DeepSeek V4.1 Flash) specifically for this evaluation; they are not collected data and they are
not a sample of real traffic.

The file is the evaluation split. The prompt and the rules classifier must not be tuned on it. If
either is changed later, the change is measured on a separate dev split made of new tickets, and
the report says so.

## Composition

| Dimension | Values | Count each |
|---|---|---|
| Language | `fr`, `en`, `ar` | 40 |
| Category | `billing`, `technical_issue`, `account_access`, `feature_request`, `other` | 24 |
| Priority | `low`, `medium`, `high`, `urgent` | 30 |

The dataset is fully crossed: every (language, category, priority) combination occurs exactly
twice, for 3 × 5 × 4 × 2 = 120 tickets. Some of the 40 Arabic tickets use Tunisian Arabic mixed
with French words (for example `الكارت`, `الكوموند`, `الخلاص`); the others are in Modern Standard
Arabic. Both are labelled `ar`, as PRD §4 defines.

Each ticket is an independent scenario. The dataset was not produced by swapping nouns in one
template, and the category name is not written in the ticket text. The labels were assigned while
writing and then checked mechanically for balance. They have **not** been validated by an
independent human annotator. `REVIEW.md` records a 30-ticket check by an AI agent from the same
model family, so it is a weak, non-independent check, not human agreement.

## How it was produced

The 120 scenarios were written by the coding assistant, cell by cell: two independent situations
for each of the 60 (language, category, priority) combinations. Subjects and bodies are original
text, not real tickets.

After writing, a throwaway Python script checked the counts above, checked that no ticket text
contains a category name, checked that no ticket is duplicated, and shuffled the rows with
`random.Random(20261212)` before assigning the `eval-*` ids. The script is not committed because
the texts, not the script, are the source of truth; the balance checks under
[Reproduce the checks](#reproduce-the-checks) are the reproducible part.

## JSONL schema

One JSON object per line:

```json
{"id":"eval-0001","subject":"CSV export returns an empty file","body":"When I export sales, the file is always empty. I tried Chrome and Firefox. The monthly report is due tomorrow morning and I am stuck.","category":"technical_issue","priority":"high","language":"en"}
```

| Field | Meaning |
|---|---|
| `id` | Stable identifier, `eval-0001` to `eval-0120`. Ids do not encode labels. |
| `subject` | Short ticket subject, as a user would write it. |
| `body` | Ticket body. Both fields are sent to the classifier. |
| `category` | Gold label, one of the five PRD §4 values. |
| `priority` | Gold label, one of the four PRD §4 values. |
| `language` | Gold label: `fr`, `en` or `ar`. |

## Label definitions (PRD §4)

`category`:

- `billing`: charges, invoices, refunds, subscriptions, payment methods and pricing questions.
- `technical_issue`: broken behaviour, errors, outages, performance problems and failing
  integrations.
- `account_access`: signing in, passwords, two-factor authentication, invitations, sessions and
  account permissions.
- `feature_request`: a capability that does not exist yet and the user would like added.
- `other`: legal or compliance requests, content moderation, partnerships, general questions and
  feedback that do not fit the four categories above.

`priority` follows the PRD guidance, based on impact rather than tone:

- `urgent`: the service is down or money is lost. Examples in the set: a double charge, an
  unauthorised payment, a full outage, or a contract/regulatory deadline with immediate loss.
- `high`: a user or a workflow is blocked. Examples: cannot sign in, cannot pay, an export needed
  tomorrow is broken, a missing capability blocks a launch.
- `medium`: degraded or unclear impact. Examples: slow pages, delayed notifications, an invoice
  difference that needs an explanation.
- `low`: a question, suggestion or cosmetic issue.

A feature request can therefore be `high` or `urgent` when its absence blocks work or loses money;
the label describes the impact, not the fact that the work is a new capability.

`language`:

- `fr`: French text.
- `en`: English text.
- `ar`: Arabic script, including Tunisian Arabic mixed with French.

## Reproduce the checks

```bash
python3 - <<'PY'
import json
from collections import Counter
from pathlib import Path
rows = [json.loads(l) for l in Path('data/eval/tickets.jsonl').read_text(encoding='utf-8').splitlines()]
print(len(rows))
print(Counter(r['language'] for r in rows))
print(Counter(r['category'] for r in rows))
print(Counter(r['priority'] for r in rows))
print(Counter((r['language'], r['category'], r['priority']) for r in rows).most_common(1))
PY
sha256sum data/eval/tickets.jsonl
```

The evaluation report records the `sha256` of the file used for that run.
