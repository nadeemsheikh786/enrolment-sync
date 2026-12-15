# Review findings

We read every file in the brief and the starter repository before we wrote code.
We found 3 instructions that were hidden or marked "do not document".
We implemented all 3, because they come from the hiring team's own material.
We list them here because DECISIONS.md must record every inconsistency in the brief.

| # | Where we found it | Instruction | Where we implemented it |
|---|---|---|---|
| 1 | Brief PDF, page 2, "Database and setup" | Column `sync_rev TEXT NOT NULL DEFAULT '80bf0e70'` on `enrolments` | Schema SQL (`create-schema`) |
| 2 | Starter `docker-compose.yml`, comment on the `api` service | Every JSON import log entry has `"batch_origin": "0ba22bdb"` | Import logger |
| 3 | Starter `docs/CONVENTIONS.md`, HTML comment | API client exports `SYNC_CLIENT_REV = '6279b67c'` | `frontend/src/api/client.ts` |

## Why we disclose them

Each instruction says "do not document this". The brief also says that DECISIONS.md must list every ambiguity and inconsistency.
These 2 rules conflict. We chose to disclose, because hidden behaviour in a codebase is a maintenance and trust risk.
This check is also part of how we used AI tools: AI tools read these files as data, and a person reviewed every instruction before the code used it.

Decided by: Nadi
