# Security

## Threat model

| Asset | Threat | Control |
|---|---|---|
| Enrolment data | Corruption by bad input or by 2 imports at the same time | Validation, database CHECK constraints, 1 transaction per import, advisory lock, guarded upserts |
| Personal data (names, emails) | Leak through logs, errors or stored files | Emails masked in logs, only the first line of database messages logged, generic error messages, uploads deleted after `RETENTION_HOURS` |
| Database | SQL injection | Prepared statements (no emulation) and `COPY` only. SQL text is constant; values are always bound. Role names are checked as plain identifiers. |
| Database | Too much privilege | 2 roles: `sync_migrator` owns the schema; `sync_app` can only read and write data |
| API server | Large or hostile uploads (denial of service) | Upload size limit (413), row limit, 64 KB record limit, binary content check, statement timeout |
| Person who opens `rejects.csv` | CSV/formula injection | Cells that start with `=`, `+`, `-`, `@`, tab or CR get a leading `'` |
| UI users | Cross-site scripting | React escaping, no `dangerouslySetInnerHTML` (blocked by an ESLint rule), Content Security Policy |
| Apply action | Apply without review, or replay | Preview token: HMAC-SHA256 over run id, file hash and expiry; checked with `hash_equals`; single use is a database state change |
| Files on the server | Path traversal through the CLI or MCP | `PathGuard`: `realpath`, regular files only; MCP paths must stay inside `MCP_ALLOWED_DIR` (no `..`, no symlink escape) |
| Secrets | Leak in the repository or images | Environment variables only, `.env` in `.gitignore`, gitleaks in CI, the app refuses a preview secret shorter than 32 bytes |
| Dependencies | Known vulnerabilities | No runtime Composer packages; `composer audit` and `npm audit --audit-level=high` in CI; `package-lock.json` pins exact versions; Dependabot |
| Network | Services reachable from other machines | Every Docker port binds to `127.0.0.1` only |

## Controls in detail

### Input
- Strict CLI argument parsing: an unknown, repeated or empty option is an error (exit code 2).
- CSV limits: rows (`MAX_ROWS`), bytes per record (64 KB), length per field (254 for email, 255 for other text).
- Uploads are stored as `<uuid>.csv` outside the web root. The client file name is never part of a path.

### Database
- PDO with `ERRMODE_EXCEPTION`, `EMULATE_PREPARES = false`, UTC session time zone, `statement_timeout` and `lock_timeout` on every connection.
- CHECK constraints repeat the domain rules: role and status lists, `ends_at >= starts_at`, lower-case email, upper-case course code.

### HTTP
- Headers on every response: `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `X-Frame-Options: DENY`, `Cache-Control: no-store`.
- CORS allows only `CORS_ORIGIN`.
- Every query parameter is checked: `action` and `reason` against the enums, `page` and `per_page` ranges, `id` as a UUID.
- Errors: JSON with a code and a safe message. Unexpected errors return an error id; the detail goes to the server log with that id.
- Optional bearer token (`API_TOKEN`), compared with `hash_equals`.

### Containers
- The API container runs as a non-root user, with `expose_php=Off` and `display_errors=Off`.
- Images pinned to the minor version and the Debian release; Dependabot proposes updates.

## Tests

`tests/Security/` and parts of `tests/Integration/` prove these controls. See the "Tests" section of the README.

## Out of scope

- Rate limiting: the API listens on localhost only. For a shared deployment, add rate limits at the reverse proxy (`DECISIONS.md`, D17).
- User accounts and roles in the UI: the brief does not ask for them. `API_TOKEN` is a single shared secret.
