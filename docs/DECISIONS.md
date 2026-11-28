# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently relitigating a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: The clinical code is its own add-on (UAMS-Web/uams-statamic#1606)

**Decision.** This add-on, `uams-web/aether-clinical` (namespace `UAMSWeb\Aether\Clinical`), holds the clinical collections, the clinical provider layer and the Find a Doc blocks. It started from `UAMS-Web/statamic-addon-template` at `2b72202`, carries no synced files until the first sync. It is MIT licensed (`LICENSE`, `"license": "MIT"`), as the other add-ons are, ahead of UAMS legal's general decision in `UAMS-Web/uams-statamic#261`.

**Why.** The clinical code is a coherent unit that ships on its own cadence, apart from the host site's release train. Isolating it makes its tests, mutation runs and releases independent of the host, and lets other UAMS sites install it.

**Rejected.** Leaving the code in the host site: every clinical change would ride the host's release and gate. Folding it into an existing add-on: the clinical collections and blocks share nothing with that add-on's concerns, so the two would couple unrelated changes.

**Companion.** `UAMS-Web/uams-statamic#1606` and `UAMS-Web/uams-statamic#1608`.
