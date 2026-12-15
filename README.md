# Enrolment Sync

Enrolment Sync loads student information system (SIS) enrolment exports (CSV) into PostgreSQL. It has 1 import core and 4 ways to use it: a CLI, an HTTP API, a React web UI and an MCP server for AI agents.

Flow: **Upload -> Parse -> Validate -> Diff preview -> Apply**

Every row gets an action (`create`, `update`, `unchanged`, `skip`, `conflict`) and a reason code. The preview shows exactly what will change and why, before anything is written.

| Document | Content |
|---|---|
| `DECISIONS.md` | Every ambiguity in the brief and how it was resolved |
| `AI_USAGE.md` | Where AI tools helped, and where their output was wrong |
| `SECURITY.md` | Threat model and security controls |
| `REVIEW_FINDINGS.md` | Hidden instructions found in the brief and starter files |
| `notes/gate-analysis.md` | Full option analysis for each design decision |

---

## Quick start (Docker)

You need Docker with Compose v2. Nothing else.

```sh
cp .env.example .env     # optional: change the passwords
docker compose up
```

`docker compose up` starts 3 services. They listen on `127.0.0.1` only.

| Service | URL | What it does |
|---|---|---|
| `db` | `localhost:5432` | PostgreSQL 16. Creates the 2 application roles on the first start. |
| `api` | http://localhost:8080 | Creates the schema, then serves the HTTP API. |
| `web` | http://localhost:5173 | Builds and serves the React UI. |

Open http://localhost:5173, choose `sample/enrolments_sample.csv`, review the preview, and apply.

### CLI in Docker

```sh
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv
docker compose run --rm api php bin/sync create-schema
docker compose run --rm api php bin/sync purge
```

The first `run` builds the api image. The container entrypoint prepares the autoloader, so the CLI works before or after `docker compose up`.

---

## CLI

```text
php bin/sync import --file <csv> [--dry-run] [--format=json|text]
php bin/sync create-schema
php bin/sync purge
```

- `--dry-run` classifies every row and writes nothing. It works on an empty database and also when the schema does not exist yet.
- `--format=json` prints exactly `{"rows":[{"line":1,"action":"create","reason":"ok"}]}`. Nothing else goes to stdout; logs go to stderr as JSON lines.
- `--format=text` (default) prints the counts, the removals, and every row that changes or needs a fix, with the reason in plain words.
- `purge` deletes saved preview runs and uploaded files older than `RETENTION_HOURS`.

Exit codes:

| Code | Meaning |
|---|---|
| 0 | Done. Every row is valid. |
| 1 | Done. Some rows are `skip` or `conflict` (the sample file gives 1). |
| 2 | Bad arguments, bad file (unreadable, malformed CSV, missing columns) or bad configuration. |
| 3 | Database error, or another import holds the lock. Nothing was changed. |

The sample file on an empty database gives: line 5 `skip/invalid_email`, line 10 `skip/missing_field`, lines 15 and 16 `conflict/role_conflict_in_file` (the same email in 2 letter cases, with 2 roles in 1 course), and all other lines `create/ok`. The exact output is in `tests/Fixtures/enrolments_sample.golden.json`.

---

## Web UI

1. Choose a CSV file and click **Preview changes**. Nothing is written.
2. Review the preview:
   - The counts per action. Click a count to filter the table.
   - **Removals** in red: stored enrolments that are not in the file. Apply deletes them.
   - The table, with a filter for the reason code. An `update` row shows the changed fields, for example `status: active -> suspended`.
   - **Download rejects.csv**: the rows to fix in the source system, with the problem in plain words.
3. Click **Apply changes**. A confirmation shows the exact numbers. Click **Confirm apply**.

Apply needs the single-use token from the preview. The server plans the import again inside a locked transaction, so a change in the database since the preview cannot cause wrong writes.

## HTTP API

| Method and path | Purpose |
|---|---|
| `POST /api/imports` | Upload (multipart field `file`). Returns `id`, `summary`, `removals` and `token`. |
| `GET /api/imports/{id}` | Run status and summary. |
| `GET /api/imports/{id}/rows?action=&reason=&page=&per_page=` | Classified rows, filtered and paged. |
| `POST /api/imports/{id}/apply` | Body `{"token": "..."}`. Applies the reviewed file. |
| `GET /api/imports/{id}/rejects.csv` | Rows to fix, as a CSV download. |
| `GET /api/health` | Database status. |

Errors are JSON: `{"error": {"code": "token_expired", "message": "..."}}`. They never contain a stack trace, SQL or a file path.

## MCP server (optional extra)

`bin/mcp-server` exposes the import core to AI agents over stdio, with 2 tools:

- `preview_import(file_path)` returns the summary, a removals sample and a token.
- `apply_import(file_path, token)` refuses to run without a token that `preview_import` issued for the same, unchanged file. A token works only once.

Files must be inside `MCP_ALLOWED_DIR` (`storage/mcp` in Docker). Example client configuration:

```json
{
  "mcpServers": {
    "enrolment-sync": {
      "command": "docker",
      "args": ["compose", "run", "--rm", "-T", "api", "php", "bin/mcp-server"]
    }
  }
}
```

---

## Rules (summary)

- **Normalise:** trim, collapse spaces, Unicode NFC, remove control characters. Email lowercase. Course code uppercase. Names: title case only when the whole name is upper or lower case; mixed case is kept as typed (`McDonald`, `van der Berg`).
- **Dates:** local Pacific/Auckland time, no offset, stored in UTC. A time in the daylight saving gap is `bad_date`. A time in the overlap takes the earlier instant. `ends_at` is optional.
- **Validation order:** `missing_field`, `invalid_email`, `bad_date`, `ends_before_start`. A row that fails takes no part in later checks.
- **In-file checks:** every row of an (email, course) group with more than 1 role is a `conflict`. Then, for the same (email, course, role), the first row wins; a later row is `stale_source` if older, otherwise `duplicate_in_file`.
- **Database checks:** `create` if new; `skip/stale_source` if the stored data is newer; `unchanged` if data and timestamp are the same; otherwise `update`.
- **Removals:** on apply, stored enrolments that are not in the file are deleted, so the database matches the file. A file with no valid row deletes nothing.

Every rule and its reason is in `DECISIONS.md`.

---

## Architecture

Ports and adapters. Dependencies point inwards only, and deptrac checks this in CI.

```text
  Interface (driving adapters)          Infrastructure (driven adapters)
  bin/sync        -> Cli\SyncApplication    Csv\StreamingCsvSource
  public/index.php -> Http\HttpKernel       Postgres\PgImportSession (COPY, SQL, cursor)
  bin/mcp-server  -> Mcp\McpServer          Report\Json/Text/RejectsCsv writers
            |                               Security\HmacPreviewTokenIssuer, PathGuard
            v                                          ^
  Application: ImportPipeline (the 1 import core)      | implements
               PreviewImport, ApplyImport, ReviewImport,|
               ApplyReviewedImport, CreateSchema, Purge |
               Ports: RowSource, ImportDatabase, ImportSession, OutcomeSink,
                      ImportRunStore, UploadStore, PreviewTokenIssuer, Clock, ImportLog
            |
            v
  Domain: Email, RawRow, EnrolmentRecord, Role, Status, Action, ReasonCode,
          RowNormaliser, LocalDateTimeParser, ValidationRule x4, RuleChain, RecordFactory
```

- **Domain** depends on nothing: no PDO, no HTTP.
- **Application** depends only on Domain and its own ports.
- **Composition roots** (`bin/sync`, `public/index.php`, `bin/mcp-server`, using `src/Config/Services.php`) wire the concrete classes by hand. No DI container: the object graph is visible in 1 file.

### How 200,000 rows fit in 128 MB

1. A generator reads 1 record at a time. The CSV splitter keeps a read offset, so it never copies the whole buffer.
2. Rows go to a `TEMP` table with `COPY`, in batches of 5,000.
3. 1 SQL statement classifies all rows with window functions (`row_number`, `first_value`) and joins to the stored data.
4. Results come back through a server-side cursor, and the JSON writer streams them.

A dry run is the same transaction, ended with `ROLLBACK`.

### SOLID in this code

| Principle | Where |
|---|---|
| Single responsibility | Each class has 1 job: `StreamingCsvSource` reads, `NameNormaliser` normalises names, `EmailRule` validates email, `JsonReportWriter` writes JSON, use cases only orchestrate. |
| Open/closed | A new reason code is a new `ValidationRule` in `RuleChain::standard()`. A new output format is a new `OutcomeSink`. Existing classes do not change. |
| Liskov substitution | `PgImportDatabase` and the in-memory test adapter pass the same contract test suite (`ImportDatabaseContract`, 13 scenarios). |
| Interface segregation | Small ports. The UI read side (`ImportRunStore`) is separate from the import unit of work (`ImportSession`). |
| Dependency inversion | Use cases know only ports. The UI components know only the `ApiClient` interface; an ESLint rule forbids `fetch` outside `api/client.ts`. |

### Concurrency and safety

- 1 transaction per import. Any failure rolls back everything (tested by forcing a failure half way).
- `pg_advisory_xact_lock`: only 1 import writes at a time. `lock_timeout` makes a blocked import fail with "Another import is running" (exit code 3), not hang.
- Guarded upserts: `ON CONFLICT ... DO UPDATE ... WHERE EXCLUDED.source_updated_at >= stored.source_updated_at`. Older data never overwrites newer data, even without the lock.
- Apply plans again inside the lock. It never trusts an old preview.

---

## Tests

| Suite | What it proves |
|---|---|
| `tests/Unit` | Value objects, normalisers, DST gap and overlap, every validation rule and their order, the CSV reader (BOM, `;` tab `\|`, CRLF and CR, quotes with commas and new lines, Windows-1252, column order, missing header, unclosed quote, limits). |
| `tests/Integration` | The contract suite on PostgreSQL and in-memory; golden JSON for the sample file; dry run with no schema; dry run checksum before and after; idempotency; stale protection; removals; 2 parallel imports; blocked import; rollback; the real CLI binary with every bad argument; the HTTP API; the MCP server. |
| `tests/Security` | Formula injection, path traversal and symlink escape, upload limits, binary files, every bad token case, safe error bodies, API token, weak secret, masked logs. |
| `web/src/**/*.test.ts(x)` | Filter logic, the API client, and the page flow (preview, removals, confirm, apply). |
| `make perf` | 200,000 rows with `memory_limit=128M`. |

Run all quality gates with 1 command:

```sh
composer install
make check        # PHP-CS-Fixer (PSR-12), PHPStan level max, deptrac, PHPUnit, frontend type check, lint and tests
make perf         # 200,000 rows
```

Integration tests need PostgreSQL. In Docker:

```sh
docker compose run --rm api sh -c "composer install && vendor/bin/phpunit"
```

Outside Docker, set `DB_HOST`, `DB_APP_USER`, `DB_APP_PASSWORD`, `DB_MIGRATOR_USER`, `DB_MIGRATOR_PASSWORD` and `TEST_DB_NAME`. Without a database, integration tests are skipped; with `REQUIRE_DB=1` (as in CI) they fail instead.

### Performance (development machine, PHP 8.3, PostgreSQL 16, 2 CPU cores)

| Run (200,000 rows, about 3% problem rows) | Time | PHP peak memory |
|---|---|---|
| Dry run | 13.6 s | 8 MB |
| Apply, empty database | 17.9 s | 8 MB |
| Apply again (all unchanged) | 15.3 s | 8 MB |

Make the file with `php scripts/generate-large-csv.php var/large.csv 200000`.

---

## Configuration

All settings come from environment variables. `bin/sync` and `bin/mcp-server` also read `.env` when you run them outside Docker. A missing or invalid value stops the program with a clear message.

| Variable | Default | Purpose |
|---|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME` | none, 5432, none | Database connection. |
| `DB_APP_USER`, `DB_APP_PASSWORD` | none | App role: reads and writes data, cannot change the schema. |
| `DB_MIGRATOR_USER`, `DB_MIGRATOR_PASSWORD` | none | Owner of the schema. Used only by `create-schema`. |
| `DB_LOCK_TIMEOUT_MS`, `DB_STATEMENT_TIMEOUT_MS` | 10000, 300000 | How long to wait for the import lock; maximum time of 1 statement. |
| `UPLOAD_DIR` | none | Where uploads are kept (outside the web root). |
| `MAX_UPLOAD_MB`, `MAX_ROWS` | 50, 500000 | Upload and row limits. |
| `RETENTION_HOURS` | 24 | How long uploads and preview runs are kept. |
| `PREVIEW_TOKEN_SECRET` | none | At least 32 bytes. Required by the API and MCP server. Docker makes a random one if it is empty. |
| `PREVIEW_TOKEN_TTL_MIN` | 15 | Preview token lifetime. |
| `API_TOKEN` | empty (off) | When set (16+ characters), every API call except health needs `Authorization: Bearer <token>`. |
| `CORS_ORIGIN` | `http://localhost:5173` | The only origin allowed to call the API from a browser. |
| `MCP_ALLOWED_DIR` | none | The only folder the MCP server reads files from. |
| `VITE_API_URL` | `http://localhost:8080` | API address for the UI. |
| `LOG_LEVEL` | `info` | `info`, `warning` or `error`. |
| `DB_HOST_PORT`, `API_HOST_PORT`, `WEB_HOST_PORT` | 5432, 8080, 5173 | Host ports in Docker (all on 127.0.0.1). |

---

## Known limits

- The PHP built-in server is fine for a local review tool. For production, run `public/index.php` with php-fpm behind nginx, set `API_TOKEN`, and add rate limits at the proxy.
- The CLI holds the import lock while it writes its report. A very slow reader of stdout delays other imports (`DECISIONS.md`, D27).
- Removals are reported as a count and a sample of up to 1,000 in the preview. Apply deletes all of them.
- On a Linux host, the api container runs as UID 1000 and writes `vendor/` and `storage/` in the bind-mounted folder. If your user has another UID and the api container cannot write there, run `sudo chown -R 1000 vendor storage` once.
