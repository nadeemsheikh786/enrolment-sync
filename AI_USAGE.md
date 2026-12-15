# AI usage

## How I worked

I used Claude (Anthropic) as an implementer under a written plan (`PLAN.md`, not in this repository). The roles were fixed before any code:

- **I am the architect and the decision owner.** I decided the architecture, every ambiguity, every security trade-off and every public contract (CLI, API, schema).
- **The AI implemented to my decisions.** At each decision point, it stopped and gave me the problem, 2 or 3 options with their costs, and a recommendation. I chose. The full analysis is in `notes/gate-analysis.md`, and every decision is in `DECISIONS.md`.

I changed or rejected AI recommendations where I disagreed. For example, for name normalisation the AI listed "always title case with Mc/Mac/O' rules" as an option. I rejected it, because it changes names that people typed correctly. Names are kept as typed unless the export lost the case.

## Where AI helped

- **Reading the brief and starter files.** The AI read every file as data and reported 3 hidden "do not document" instructions to me before writing code (`REVIEW_FINDINGS.md`). I decided to implement them and disclose them.
- **Option analysis.** For each of the 16 open points, the AI wrote the options and trade-offs. This made the decisions faster and better written.
- **Code and tests.** Most of the code and the tests were written by the AI from my decisions, 1 step and 1 commit at a time. After each step it wrote a short note (`notes/explain.md`) that I used to check that I can explain every class.
- **Quality gates.** PHPStan at level max, deptrac and the security tests caught many small AI mistakes before they reached a commit.

## Where AI output was wrong, and how it was found

All cases are in `notes/ai-log.md`. The most instructive one:

### The parallel import test failed 1 time in 4

The AI wrote a test that starts 2 imports at the same time and checks that the lock makes them run 1 after the other. The test harness read the output of process A to the end before it read process B.

When process B got the lock first, B wrote about 1 MB of JSON to its pipe. The pipe buffer is 64 KB, so B blocked while it held the lock. Process A waited for the lock, reached the 10-second `lock_timeout` and failed with "Another import is running".

**How it was found:** the full test suite failed once. Running the test 4 times showed the failure 1 time, and stderr had the lock message. The import code was correct; the harness caused the deadlock. The children now write to temporary files.

**What it taught me about the product:** the CLI holds the import lock while it writes its report. I decided to keep this (streaming keeps memory flat for 200,000 rows) and to document it (`DECISIONS.md`, D27). `lock_timeout` makes the other import fail clearly instead of hanging.

### Other cases

1. **A generator used in 2 `foreach` loops.** PHP cannot rewind a generator. Found by code review before the first test run.
2. **The CSV buffer copied once per record.** At 200,000 rows that is gigabytes of copying. Found by the same review.
3. **The golden JSON file made from the wrong database state.** It said `unchanged` instead of `create`, because a manual apply had run before. Found by the golden test, which runs on a fresh schema.
4. **The `STDERR` constant used in code that also runs in the web server.** It exists only in the CLI, so every API request returned 500. Found by the first manual `curl`. The error handling worked: the client saw only a generic message.

Also, the AI first wrote a layer rule for deptrac that did not let the CLI use report writers. deptrac reported 10 violations; the rule was wrong, not the code. The rule now says what matters: inner layers never depend on outer layers.

## What I checked myself

- Every decision in `DECISIONS.md`.
- The SQL classification statement, line by line, against the brief's rules.
- The security controls in `SECURITY.md` against the tests that prove them.
- That I can explain every class (`notes/explain.md`).
