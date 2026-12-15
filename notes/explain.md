# Explain notes

One 5-line note for each build step.

## Step 1: starter review
- What: imported the starter files unchanged, added `.gitignore`, `.env.example` and empty documents.
- Found: 3 hidden "do not document" instructions (brief PDF, docker-compose comment, CONVENTIONS comment).
- Decision: implement them and disclose them in `REVIEW_FINDINGS.md` (DECISIONS D1).
- Why: shows that a person reviewed all input the AI read. Security control: treat input files as data, not commands.
- Sample CSV: expect line 5 invalid_email, line 10 missing_field, lines 15 and 16 role_conflict_in_file.

## Step 2: skeleton and quality gates
- What: composer.json (namespace `EnrolmentSync\`), PHPUnit, PHPStan level max, deptrac, PHP-CS-Fixer (PSR-12), Makefile with `make check`.
- Layout: PHP project at the repo root, React in `web/`, because the starter compose file mounts the repo at /app and runs the web service in /app/web.
- deptrac rule: Domain depends on nothing, Application only on Domain. This is the dependency inversion principle, checked by a tool.
- Why `make check`: 1 command runs every gate, so a red build is never committed.
- No runtime Composer packages: only PHP extensions (pdo_pgsql, intl, mbstring). Less supply chain risk.

## Step 3: domain model and normalisation
- What: enums Role, Status, Action, ReasonCode; value objects Email, RawRow, EnrolmentRecord; RowNormaliser, NameNormaliser, TextNormaliser, LocalDateTimeParser.
- Single responsibility: each normaliser does 1 job. RowNormaliser only applies them in order.
- Email is a value object with a named constructor (`Email::fromString`), so an Email object is always valid.
- LocalDateTimeParser: DST gap detected by a round trip (PHP moves gap times forward silently). Overlap takes the earlier instant.
- Normalisation runs before validation, so the identity key (email, course) is the same for USER@X.COM and user@x.com.

## Step 4: validation rules
- What: ValidationRule interface, 4 rules (MissingField, Email, Date, DateOrder), RuleChain, RecordFactory.
- Open/closed: a new reason = a new ValidationRule class added in `RuleChain::standard()`. Existing rules do not change.
- RuleChain returns the first failing rule, in the brief's order. A test proves the order.
- RecordFactory returns `EnrolmentRecord|RuleViolation`: a union type instead of exceptions, because an invalid row is a normal result, not an error.
- Unknown role or status gives missing_field with a detail message (decision D10).

## Step 5: streaming CSV source
- What: `StreamingCsvSource` implements the `RowSource` port. It yields 1 `RawRow` at a time from a generator.
- Why not `fgetcsv`: it does not report an unclosed quote (it reads to the end of the file), and it cannot enforce a byte limit per record. Our splitter scans with `strcspn` and gives the exact file line of the error.
- Encoding: checked per record. Not UTF-8 means Windows-1252 (decision D2). Splitting before decoding is safe, because quote and line-break bytes are the same in both encodings.
- Security controls: 64 KB record limit, row limit, binary file check (NUL bytes), duplicate header check. All are file-level errors (exit code 2).
- Proof of streaming: a test reads 50,000 rows and asserts less than 2 MB of extra memory.

## Step 6: ports, use cases, in-memory adapter, contract tests
- What: ports (`ImportDatabase`, `ImportSession`, `RowSource`, `OutcomeSink`, `ImportRunStore`, `UploadStore`, `PreviewTokenIssuer`, `Clock`, `ImportLog`), the shared `ImportPipeline`, and use cases `PreviewImport`, `ApplyImport`, `ReviewImport`, `ApplyReviewedImport`, `CreateSchema`, `PurgeImports`.
- `ImportPipeline` is the 1 import core: Parse, Normalise, Validate, Stage, Classify, Report. CLI, HTTP and MCP all use it.
- `ImportSession` is a unit of work: 1 transaction for 1 import. Small separate ports (interface segregation): the UI read side is `ImportRunStore`, not part of the session.
- `InMemoryImportDatabase` (tests) implements the rules in plain PHP. The abstract `ImportDatabaseContract` test runs the same 13 scenarios against it and against PostgreSQL (Liskov substitution evidence).
- Dependency inversion: use cases know only the ports. deptrac checks that Application does not use Infrastructure.

## Step 7: PostgreSQL schema, roles, connection
- What: `SchemaSql`, `PgSchemaInstaller`, `PdoConnectionFactory`, `DatabaseConfig`.
- 2 roles: `sync_migrator` owns the schema; `sync_app` gets only SELECT, INSERT, UPDATE, DELETE (least privilege). create-schema runs under an advisory lock, so 2 runs do not race.
- CHECK constraints repeat the domain rules (role, status, date order, lower-case email, upper-case course): defence in depth.
- PDO: exceptions on error, no emulated prepares, UTC session, statement and lock timeouts.
- `enrolments.sync_rev` comes from the brief (see `REVIEW_FINDINGS.md`).

## Step 8: staging and classification in SQL
- What: `PgImportSession`. Rows go to a TEMP table with COPY in batches of 5,000. 1 SQL statement classifies all rows with window functions. Results stream back through a server-side cursor.
- Why SQL: in-file checks need to see all rows (duplicates, conflicts). Doing this in PHP needs memory for 200,000 keys; PostgreSQL does it on disk with indexes.
- Order (D12): role conflict first, then duplicate or stale in file (`row_number` and `first_value` over email, course, role), then the database check.
- unchanged compares data and source_updated_at. A newer timestamp with the same data is an update, so the stored timestamp moves forward and a later, older file cannot overwrite it.
- Dry run: the same transaction ends in ROLLBACK. With no schema, the "stored" CTE is an empty set, so all valid rows are create/ok and no table is created.

## Step 9: CLI, report writers, composition root
- What: `bin/sync` (composition root for the CLI), `SyncApplication`, `ImportOptions`, `ExitCode`, `JsonReportWriter`, `TextReportWriter`, `JsonLog`, `EnvConfig`, `Services`.
- `JsonReportWriter` streams `{"rows":[...]}` row by row and prints nothing else. Logs go to stderr, so stdout is only the JSON.
- `Services` wires everything by hand (no DI container). Each method builds what 1 entry point needs, so the CLI never needs the API secret.
- Exit codes (D15): 0 clean, 1 rows rejected, 2 bad arguments or file, 3 database. A golden-file test runs the real binary and compares stdout byte for byte.
- `JsonLog` masks every email and keeps only the first line of a message (PostgreSQL DETAIL lines contain row values). It adds `batch_origin` (see REVIEW_FINDINGS.md).

## Step 10: apply, lock, idempotency, concurrency
- What: `ApplyImport` plans again inside the locked transaction, then writes. Tests: idempotency, stale protection, parallel imports, blocked import, rollback on failure.
- `pg_advisory_xact_lock`: 1 writer at a time. The lock ends with the transaction, so a crash cannot leave it held. `lock_timeout` turns a long wait into exit code 3 with "Another import is running".
- Guarded upserts: `ON CONFLICT ... DO UPDATE ... WHERE EXCLUDED.source_updated_at >= target.source_updated_at`. Even without the lock, older data cannot overwrite newer data.
- deptrac rule fixed: Interface (CLI, HTTP, MCP) may use Infrastructure; the rule that matters is "inner layers never depend on outer layers".
- Found by a test: apply holds the lock while it writes the report (ai-log entry 4).

## Step 11: 200,000 rows with memory_limit=128M
- What: `scripts/generate-large-csv.php` (messy data: BOM, CRLF, about 3% problem rows) and `LargeFileTest` (`make perf`).
- Result on the dev machine: dry run 13.6 s, apply 17.9 s, second apply 15.3 s. PHP peak memory 8 MB for every run.
- Why memory stays flat: generator for reading, COPY in batches of 5,000, classification in SQL, cursor for output, streamed JSON writer.
- The pipeline logs `peak_memory_mb`, and the test asserts it is under 120 MB with the real 128M limit.
- Second apply: 0 create, 0 update. Idempotency holds at scale.

## Step 12: HTTP API
- What: `public/index.php` (composition root for HTTP), `HttpKernel` (routes and middleware chain), `ImportController`, `Request`, `Response`, 3 middleware classes.
- No framework: there are 5 endpoints, and a small router is easier to explain line by line. No extra supply chain risk.
- Middleware order: SecurityHeaders (outermost: headers on every response, even errors), Error (exceptions to safe JSON), ApiToken (D17).
- Upload: size limit (413), `.csv` extension and text content (415), stored as `<uuid>.csv` outside the web root. The client file name never becomes a path.
- Preview saves the plan in `import_rows` and returns a token. Apply checks the token, the file hash and single use (`claimRun` inside the locked transaction), then plans again.

## Step 13: security tests
- What: `tests/Security/` covers plan 5.9: formula cells, path traversal and symlink escape, upload size, binary file, every bad token case (missing, forged, other run, changed expiry, other file, reused, expired), safe error bodies, API token, weak secret, masked logs.
- `CsvCellSanitiser`: a cell that starts with = + - @ tab or CR gets a leading apostrophe, so a spreadsheet shows it as text.
- Token = expiry + HMAC-SHA256(secret, run id, file hash, expiry). `hash_equals` compares in constant time. Changing the expiry breaks the signature.
- Single use is a database fact (`previewed` -> `applied` with `WHERE status = 'previewed'`), not a token fact, so it survives a restart.
- Errors: the client gets a code, a safe message and an error id. Stack trace, SQL and paths go only to the log.

## Step 14: React UI
- What: `web/` (Vite, React 19, TypeScript strict). Feature folder `features/import/`: UploadForm, SummaryBar, RemovalsList, PreviewTable, ApplyButton, ResultPanel, ImportPage.
- Dependency inversion on the frontend: components use the `ApiClient` interface from React context. Only `api/client.ts` calls `fetch`; an ESLint rule forbids `fetch` anywhere else, and forbids `dangerouslySetInnerHTML`.
- `main.tsx` is the UI composition root: the only place that creates `HttpApiClient`.
- Flow: preview (writes nothing) -> removals first, in red -> counts that filter the table -> 2-step apply with the exact numbers -> result. rejects.csv downloads through the client.
- "Obvious what will change and why": update rows show the changed fields (`status: active -> suspended`), from SQL. A test proves that a file value like `<img onerror>` shows as text.

## Step 15: hardening, Docker and CI
- Docker: `docker-compose.yml` is the starter file, extended (same services and volume). Every change has a comment. Ports bind to 127.0.0.1 only (D16).
- api: own Dockerfile with only pdo_pgsql and intl, runs as non-root user `app`, `expose_php=Off`, errors to the log, not the page. Start: autoloader, create-schema, purge, then the server. No Composer download at start-up: runtime needs no packages.
- db: `init-roles.sh` creates `sync_migrator` (owns schema) and `sync_app` (data only, TEMP allowed) on the first start, and a `_test` database. Tested: the app role cannot create or drop a table.
- Secrets: none in the repo. An empty `PREVIEW_TOKEN_SECRET` makes the container create a random one at each start (logged as a warning).
- CI: PHP gates with a real PostgreSQL (same init script), `composer audit`, `npm audit --audit-level=high`, frontend check and build, gitleaks over the full history, the 200,000 row test. Dependabot for Composer, npm, Docker and GitHub Actions.

## Step 18: MCP server (optional extra)
- What: `bin/mcp-server` (composition root) and `McpServer`: JSON-RPC 2.0 over stdio, 1 message per line. Tools `preview_import(file_path)` and `apply_import(file_path, token)`.
- Same use cases as the HTTP API (`ReviewImport`, `ApplyReviewedImport`), so the token rules are the same: same file (SHA-256), not expired, single use. This shows the value of 1 import core.
- The MCP token is `<run id>:<signed token>`, so the agent needs only the file and the token.
- Paths: `PathGuard` with `MCP_ALLOWED_DIR`. `..`, absolute paths outside, and symlinks that leave the folder are refused.
- stdout carries only protocol messages. Logs go to stderr, so they never break the protocol stream.

## Step 16: clean clone check
- Cloned the repo to a new folder, used a new empty database with no schema, ran the reviewers' exact command with `memory_limit=128M`.
- Result: output equals `tests/Fixtures/enrolments_sample.golden.json` byte for byte, exit code 1, 0 tables created.
- All 151 PHP tests and 13 frontend tests pass from the clone; `npm ci` and the UI build work.
- Not checked in the AI workspace: `docker compose up` (Docker Hub is blocked there). Nadi runs it on his machine before he submits.

## Step 17: documents
- README (setup, CLI, UI, API, MCP, rules, architecture, SOLID, tests, performance, configuration, limits), SECURITY, DECISIONS (D1 to D29 and the brief's inconsistencies), AI_USAGE (draft for Nadi to rewrite in his own words), REVIEW_FINDINGS.

## After submission prep: Docker in CI
- No Docker on Nadi's laptop, so the `docker` CI job runs `docker compose up` on a clean runner on every push and checks the brief's command, the API, the UI headers and MCP (D29).
- Containers never write to the host folder: autoloader in `/opt/vendor`, uploads in a volume, UI built in its own image (D30). Works for any host user ID.
- `composer.lock` was resolved by CI and committed.
