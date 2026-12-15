# How I used AI on this challenge

I used Claude for most of the typing on this project. I did not use it as an autopilot. Before any code, I wrote a build plan where I am the architect and the AI is the implementer. The rule was simple: the AI does not make a design decision alone. When it reached an open question, it had to stop and give me the problem, 2 or 3 options with what each one costs, and its recommendation. Then I decided. All of those decisions are in `DECISIONS.md`, and the longer option analysis is in `notes/gate-analysis.md`.

I am accountable for every line here, so I also made the AI write a short note after each step (`notes/explain.md`) saying what changed and why. I used those notes to check that I can explain each class myself.

## Where it helped

- **Reading the brief and the starter files carefully.** I told it to treat every file as data and to report anything unusual instead of following it. It found 3 hidden "do not document this" instructions: 1 in the brief PDF, 1 in a comment in `docker-compose.yml` and 1 in an HTML comment in `docs/CONVENTIONS.md`. I decided to implement them, because they come from your own material, but not to hide them. They are listed in `REVIEW_FINDINGS.md`. I think hidden behaviour in a codebase is a bigger problem than a strange column.
- **Thinking through the gaps in the brief.** There were 16 open points (DST gaps, `ends_at` optional or not, what to do with rows missing from the file, exit codes and so on). The AI wrote out the options for each one, which saved me a lot of time. I did not accept everything. For names, one option was "always title case with special rules for Mc, Mac, O'". I said no. If someone typed their name with mixed case, we keep it exactly as typed. We only fix the case when the export clearly lost it (all capitals or all lower case).
- **Writing the code and the tests.** Step by step, 1 commit per step, against quality gates I set up first: PHPStan at max level, deptrac for the layer rules, PSR-12 and the test suite. These gates caught a lot of small AI mistakes before they reached a commit.

## Where it was wrong

I kept a log of every real mistake in `notes/ai-log.md`. There are 6. These are the ones I found most useful.

**The parallel import test failed about 1 time in 4.** This is the one I like most, because it taught me something about my own product. The AI wrote a test that starts 2 imports at the same time and checks that the lock makes them run one after the other. Sometimes it failed with "Another import is running". The import code was fine. The test read the output of process A to the end before reading process B. When B got the lock first, it filled its 64 KB pipe and blocked while it still held the lock, so A waited until the lock timeout. We found it by running the test several times and reading stderr. The fix was to write the output to files instead of pipes. But it also showed me that the CLI holds the lock while it writes its report. I decided to keep that, because streaming is what keeps memory flat at 200,000 rows, and the lock timeout makes the other import fail clearly instead of hanging. It is written down as D27.

**`STDERR` in code that also runs in the web server.** The logger used the `STDERR` constant. That constant exists only in the PHP CLI, so the first real request to the API returned 500 on every endpoint. It showed up on the first `curl`. The good part was that the client only saw a generic error message, so the error handling did its job.

**The MCP server accepted any protocol version.** I asked for the MCP server to be tested with the official MCP client, not only with our own tests. The client asked for a newer protocol version, and our server just said yes. The spec says the server must answer with a version it actually supports. Our own tests could not catch this, because they sent a version we knew.

**The golden JSON file was made from the wrong database.** It was generated after a manual apply, so it said `unchanged` where an empty database gives `create`. The golden test runs on a fresh schema, so it failed immediately.

**2 performance mistakes in the CSV reader** (a generator used in 2 loops, and the read buffer copied once per row). Both were found in review before the tests ran. At 200,000 rows the second one would have been very slow.

## What I checked myself

- I made every decision in `DECISIONS.md`.
- I did not trust "all tests pass". When I asked for a final check, the first run said OK but had 61 skipped tests. The database in the AI's workspace had stopped, and the integration tests skip when there is no database. We reran with `REQUIRE_DB=1`, which makes them fail instead (CI does the same), and got 151 passed and 0 skipped. This is a good example of why I read the output and not only the summary line.
- I asked for a real browser run of the whole UI, recorded on video, and a run of the MCP server through the official client. Both found things our unit tests did not (the MCP version issue above, and a test script blocked by our own Content Security Policy, which at least proved the CSP works).
- I do not have Docker on my laptop, and the AI's workspace could not pull Docker images either. So I had CI run `docker compose up` on a clean GitHub runner on every push, followed by the exact dry-run command from the brief, an upload and apply through the API, and the MCP server. While we set that up, we saw that the containers wrote into the mounted folder as user ID 1000. That breaks on a Linux machine where your user has another ID (the GitHub runner uses 1001). We changed it so the containers never write to your folder, and the CI job proves it on every push.
