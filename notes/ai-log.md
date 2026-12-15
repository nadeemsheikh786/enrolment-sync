# AI log

Real cases where AI output was wrong, and how each case was found.

## 1. Generator iterated 2 times (step 5, CSV source)
- **What the AI wrote:** `StreamingCsvSource::rows()` read the header with a `foreach` over the record generator, then used a second `foreach` on the same generator for the data rows.
- **Why it is wrong:** PHP cannot rewind a generator that has already advanced. The second `foreach` throws "Cannot rewind a generator that was already run".
- **How it was found:** a review of the code before the first test run, then confirmed by the CSV tests.
- **Fix:** step the generator by hand with `valid()`, `current()` and `next()`.

## 2. Buffer copied once per record (step 5, CSV source)
- **What the AI wrote:** after each record, `$buffer = substr($buffer, $pos)`.
- **Why it is wrong:** each record copies up to 64 KB. For 200,000 rows that is gigabytes of memory copies, so the import becomes very slow.
- **How it was found:** the same review, thinking about the 200,000 row requirement.
- **Fix:** keep a read offset and compact the buffer only after a full chunk is consumed.

## 3. Golden file made from the wrong database state (step 9, CLI)
- **What the AI did:** it created `tests/Fixtures/enrolments_sample.golden.json` by running the dry run on the local database, right after a manual apply of the sample file. The golden file had `unchanged` for 32 rows.
- **Why it is wrong:** the brief says the reviewers run the dry run against an empty database, where those rows are `create`. The golden file must describe that case.
- **How it was found:** the golden test runs on a fresh schema, so it failed at once.
- **Fix:** truncate the data and make the golden file again. The test also checks that the dry run with no schema gives the same output.

## 4. Test harness deadlock in the parallel import test (step 10)
- **What the AI wrote:** `CliRunner` started 2 `bin/sync` processes with pipes for stdout, then read process A to the end before it read process B.
- **Why it is wrong:** when B got the import lock first, B wrote about 1 MB of JSON, filled its 64 KB pipe buffer and blocked while it held the lock. A waited for the lock, reached `lock_timeout` (10 s) and failed with "Another import is running". The test failed about 1 time in 4.
- **How it was found:** the full test suite failed once; repeating the test 4 times showed the failure 1 time, with the lock message in stderr.
- **Fix:** the children write to temporary files, not pipes.
- **What it taught about the product:** apply holds the lock while it writes the report. A very slow reader of stdout keeps the lock longer. This is acceptable for a CLI, and `lock_timeout` makes the other import fail clearly instead of hanging. It is documented in the README.

## 5. STDERR constant used in code that also runs in the web server (step 12, HTTP API)
- **What the AI wrote:** `JsonLog` used the `STDERR` constant as its default stream.
- **Why it is wrong:** PHP defines `STDIN`, `STDOUT` and `STDERR` only in the CLI. Under the web server, `new JsonLog()` failed with "Undefined constant", so every API request returned 500.
- **How it was found:** the first manual `curl` call to `/api/health` returned the generic configuration error. The server log had the real message. (This also showed that the error handling works: no internal detail reached the client.)
- **Fix:** open `php://stderr`, which works in every PHP runtime.

## 6. MCP server echoed any protocol version (step 18)
- **What the AI wrote:** `initialize` answered with whatever `protocolVersion` the client sent.
- **Why it is wrong:** in MCP version negotiation, the server must answer with a version that it supports. Echoing an unknown version claims support that the server does not have.
- **How it was found:** a test with the official MCP Python SDK (version 2.3) as the client. The SDK asked for `2025-11-25`, and the server said yes without knowing that version.
- **Fix:** a list of supported versions. The server keeps the client's version if it is in the list, otherwise it answers with its newest. A test covers both cases.

## 7. Abandoned package in require-dev (CI on GitHub)
- **What the AI chose:** `qossmic/deptrac-shim` for deptrac, because Packagist was blocked in its workspace and that repository was the only deptrac build it could download.
- **Why it is wrong:** the package is abandoned (replacement: `deptrac/deptrac`). `composer audit` fails on abandoned packages, so the first CI run on GitHub stopped before the tests.
- **How it was found:** the first GitHub Actions run failed at `composer audit` with "Found 1 abandoned package".
- **Fix:** use `deptrac/deptrac` ^3.0, the maintained package.
