# Decisions

Format for each entry: Problem / Options / Decision / Why / Decided by.

## D1. Hidden "do not document" instructions in the brief and starter files

- **Problem:** The brief PDF and 2 starter files contain 3 instructions marked "do not document". DECISIONS.md must list every inconsistency.
- **Options:** (a) Ignore them and document them. (b) Implement them silently. (c) Implement them and document them. (d) Ask the hiring team.
- **Decision:** (c). Implement all 3 and list them in `REVIEW_FINDINGS.md`. No email to the hiring team.
- **Why:** They come from the hiring team's own material, so we follow them. Hidden behaviour conflicts with the honesty requirement, so we disclose it.
- **Decided by:** Nadi

The full analysis of each gate (all options and their costs) is in `notes/gate-analysis.md`. Each entry below gives the short version.

## D2. Invalid UTF-8 (G1)
- **Problem:** Files come from several systems. Some rows may not be valid UTF-8.
- **Options:** Convert the whole file; convert per row; reject the file; replace bad bytes with U+FFFD.
- **Decision:** Check each row. A row that is not valid UTF-8 is decoded as Windows-1252, and the line number is logged.
- **Why:** We stream the file, so a per-row check is natural. It handles pure UTF-8, pure Windows-1252 and mixed files. Windows-1252 is the usual Excel export, and every byte maps to a character, so the conversion never fails.
- **Decided by:** Nadi

## D3. Empty lines (G2)
- **Problem:** The brief defines `line` as the 1-based data row. It does not mention empty lines.
- **Options:** Skip and do not count; skip and count; report as `missing_field`.
- **Decision:** Skip empty lines. Do not count them.
- **Why:** An empty line is not a data row. A physical line number cannot be stable anyway, because a quoted field can contain a new line.
- **Decided by:** Nadi

## D4. Name normalisation (G3)
- **Problem:** "Normalise display names" has no definition.
- **Options:** White space only; white space plus title case only when the name is all upper or all lower case; always title case with Mc/Mac/O' rules.
- **Decision:** Trim, collapse inner spaces, Unicode NFC, remove control characters. Change case only when the whole name is upper case or lower case. Keep mixed case exactly as typed.
- **Why:** Mixed case means a person typed the name with care (`McDonald`, `van der Berg`, `DeShawn`). A rule list for prefixes is never complete and damages real names.
- **Decided by:** Nadi

## D5. Course code (G4)
- **Problem:** Are `cs101` and `CS101` the same course?
- **Options:** Trim and uppercase; trim only.
- **Decision:** Trim, collapse inner spaces, uppercase.
- **Why:** The course code is part of the identity key. If case is not normalised, the conflict and duplicate checks miss real matches.
- **Decided by:** Nadi

## D6. Dates with an offset or `Z` (G5)
- **Problem:** The brief says local time with no offset. Some rows may still have one.
- **Options:** Reject as `bad_date`; honour the offset; ignore the offset.
- **Decision:** Reject as `bad_date`.
- **Why:** A value outside the contract shows that the export is not what we expect. A visible rejection is better than a silent shift of up to 13 hours.
- **Decided by:** Nadi

## D7. Daylight saving time (G6)
- **Problem:** Pacific/Auckland local times can fall in a DST gap (does not exist) or a DST overlap (exists 2 times).
- **Options:** Gap: `bad_date` or shift forward. Overlap: earlier instant, later instant or `bad_date`.
- **Decision:** Gap: `bad_date`. Overlap: the earlier instant.
- **Why:** A gap time is not a real time. PHP moves it forward silently, so we detect it with a round-trip check. An overlap time is real, and the earlier instant matches PostgreSQL behaviour.
- **Decided by:** Nadi

## D8. `ends_at` is optional (G7)
- **Decision:** An empty `ends_at` means "no end date" (`NULL`). All other columns are required.
- **Why:** An open-ended enrolment is normal in a learning system.
- **Decided by:** Nadi

## D9. `ends_at` equal to `starts_at` (G8)
- **Decision:** Valid. Only `ends_at < starts_at` is `ends_before_start`. The database CHECK has the same rule.
- **Why:** The reason code says "before". Equal is not before.
- **Decided by:** Nadi

## D10. Invalid `role` or `status` value (G9)
- **Problem:** No reason code exists for an unknown role or status, and the reason list is fixed.
- **Options:** `missing_field`; a new code `invalid_value`; `bad_date`.
- **Decision:** `missing_field` ("the field has no usable value"). The text output, UI and `rejects.csv` show a detail message with the exact problem.
- **Why:** The JSON contract is checked automatically, so we do not add codes. The detail message removes the ambiguity for people.
- **Decided by:** Nadi

## D11. Over-long fields and lines (G10)
- **Decision:** Email over 254 characters: `invalid_email`. Other field over 255 characters: `missing_field` with a detail message. A line over 64 KB: file-level error (exit code 2).
- **Why:** Row problems skip the row. File problems stop the file. A 64 KB line is a broken file or an attack.
- **Decided by:** Nadi

## D12. Role conflict and duplicate on the same rows (G11)
- **Decision:** The role conflict check runs first. Every row in a role conflict group is `conflict`, including rows that are also duplicates.
- **Why:** The brief says "every such row is a conflict". If the source does not know the role, no write for that person and course is safe.
- **Decided by:** Nadi

## D13. Equal `source_updated_at`, different data (G12)
- **Decision:** `update`. The guarded upsert uses `>=`.
- **Why:** The brief blocks only older data. With an equal timestamp, the file is the source of truth.
- **Decided by:** Nadi

## D14. Enrolments absent from the file (G13)
- **Problem:** "The database must match the file", but the action list has no `delete`.
- **Options:** Delete absent enrolments on apply; never delete; suspend absent enrolments.
- **Decision:** Delete absent enrolments on apply only. Report them as `removals` in the text output, UI and API. The JSON `rows` shape is unchanged. Safety controls: a file with 0 valid rows deletes nothing; people records are never deleted, only enrolments.
- **Why:** This is the only reading where the database matches the file. Removals are not rows of the file, so they are not in `rows`.
- **Decided by:** Nadi

## D15. CLI exit codes (G14)
- **Decision:** `0` all rows good, `1` processed but some rows are `skip` or `conflict`, `2` bad arguments or file, `3` database error. Same for dry run and apply. The sample file returns `1`.
- **Why:** The usual convention for tools that check data (like linters). A script can see "needs fixing" without parsing the output.
- **Decided by:** Nadi

## D16. Database port (G15)
- **Decision:** Publish the port on `127.0.0.1` only. The host port is configurable (`DB_HOST_PORT`, default 5432).
- **Why:** Docker publishes on all interfaces by default. Localhost keeps reviewer access and removes network exposure.
- **Decided by:** Nadi

## D17. API token and rate limit (G16)
- **Decision:** The API token is off by default and on when `API_TOKEN` is set. A warning is logged when it is off. The API listens on `127.0.0.1` only. Rate limiting is out of scope; upload size and row limits are the DoS controls.
- **Why:** `docker compose up` must work with no extra step. The real control is "not reachable from the network".
- **Decided by:** Nadi

---

## Inconsistencies in the brief

These are places where the brief contradicts itself or leaves a gap. Each one links to the decision that resolves it.

1. **"The database must match the file", but there is no `delete` action.** Resolved by D14.
2. **The reason list has no code for an invalid `role` or `status`.** Resolved by D10.
3. **"ISO-8601" and "no offset".** ISO-8601 allows offsets; the brief forbids them. Resolved by D6.
4. **`ok` is defined as "the row is valid and is created"**, but `update` and `unchanged` rows are also valid, and they need a reason too. We use `ok` for every valid row that the database checks accept (create, update, unchanged).
5. **`stale_source` is defined only for rows in the same file**, but the rules also forbid overwriting stored data with older data. We use `stale_source` for both cases, and the detail text says which one ("Older than an earlier row in the file" or "Older than the stored enrolment").
6. **Duplicate where the later row is newer.** The brief says "the first occurrence wins", even though the later row has newer data. We follow the brief literally (D20).
7. **Hidden instructions** in the brief and the starter files. Resolved by D1 and listed in `REVIEW_FINDINGS.md`.

---

## Decisions made during implementation

These came up while building, inside the gate decisions above. Each one was reviewed and approved before submission.

## D18. Repository layout
- **Problem:** The plan put the PHP code in `backend/` and React in `frontend/`. The starter compose file mounts the repo at `/app` and runs the web service in `/app/web`.
- **Decision:** PHP project at the repository root (`bin/sync`, `src/`, `tests/`), React in `web/`.
- **Why:** Reviewers can run `php bin/sync import --file sample/enrolments_sample.csv` exactly as the brief writes it, and the starter compose file works with few changes.
- **Decided by:** Nadi

## D19. Person name when rows for 1 person disagree
- **Problem:** 1 person (email) can appear in many rows (many courses) with different names.
- **Decision:** The row with the newest `source_updated_at` sets the name (ties: the later line). The guard "never overwrite with older data" also applies to `people`. People records are never deleted, only enrolments.
- **Why:** The same "newest data wins" rule as for enrolments. A person can exist in other systems, so deleting a person is out of scope.
- **Decided by:** Nadi

## D20. Duplicate rows where the later row is newer
- **Decision:** First row wins, as the brief says. The later row is `duplicate_in_file`, even if it is newer. Only a later row that is older is `stale_source`.
- **Why:** The brief is explicit. Changing it is a 1-line change in the classification SQL (plan, live change 3).
- **Decided by:** Nadi

## D21. What "unchanged" means
- **Decision:** A row is `unchanged` only when the data **and** `source_updated_at` are the same as stored. Same data with a newer timestamp is an `update`.
- **Why:** If the stored timestamp did not move forward, a later file with older data could overwrite this data. A test proves this case.
- **Decided by:** Nadi

## D22. Removals and rejected rows
- **Decision:** A row that fails validation still counts as "in the file" for removals, if its email and course are present. So a broken row for an existing enrolment does not delete that enrolment.
- **Why:** The file mentions the enrolment; only the row is broken. Deleting good stored data because of a typo in the file is worse than keeping it.
- **Decided by:** Nadi

## D23. Rows with only empty fields
- **Decision:** A row like `,,,,,,,,` is treated as an empty line (D3): skipped and not counted.
- **Why:** Spreadsheet exports often add such rows at the end. They are not data.
- **Decided by:** Nadi

## D24. Values shown in the UI and `rejects.csv`
- **Decision:** The UI and `rejects.csv` show the values after normalisation (trimmed, NFC, email lowercase), not the raw bytes.
- **Why:** The values are clean and readable, and the row number identifies the source row.
- **Decided by:** Nadi

## D25. No web framework for the API
- **Decision:** A small router and 3 middleware classes in `src/Interface/Http`. The container serves it with the PHP built-in server and 4 workers.
- **Why:** 5 endpoints. Every line is easy to explain, and there is no extra supply chain risk. For production, run `public/index.php` with php-fpm behind nginx.
- **Decided by:** Nadi

## D26. Dry run and the import lock
- **Decision:** A dry run does not take the import lock. Apply takes it and plans again inside the lock.
- **Why:** A dry run writes nothing, so it cannot corrupt data. Apply never trusts an old preview. A test proves that a dry run works while an apply holds the lock.
- **Decided by:** Nadi

## D27. Apply holds the lock while it writes the report
- **Problem:** Found by a test (`notes/ai-log.md`, entry 4). The CLI streams the report inside the transaction, so a slow reader of stdout keeps the lock longer.
- **Decision:** Keep it. `lock_timeout` makes another import fail with a clear message, not hang.
- **Why:** Streaming keeps memory flat for 200,000 rows. Writing the report after commit would need a copy of all results.
- **Decided by:** Nadi

## D28. Preview token secret in Docker
- **Decision:** If `PREVIEW_TOKEN_SECRET` is empty, the api container entrypoint makes a random 32-byte secret for each process. Tokens become invalid when the process ends (a restart of the API, or the end of an MCP session).
- **Why:** `docker compose up` must work with no manual step, and no secret is in the repository.
- **Decided by:** Nadi

## D29. composer.lock and Docker checks
- **Problem:** The AI workspace could not reach Packagist or Docker Hub, and I do not have Docker on my laptop. So neither `composer.lock` nor `docker compose up` could be produced or checked locally.
- **Decision:** GitHub Actions does both. `composer.lock` was resolved by CI on PHP 8.4 and committed; CI now installs from it. A `docker` job runs `docker compose up` on a clean runner on every push, then the brief's dry-run command (compared byte for byte with the golden file), an upload and apply through the API, a CLI re-import, and the MCP tool list.
- **Why:** A check that runs on every push is stronger than 1 manual run, and reviewers can see it.
- **Decided by:** Nadi

## D30. Containers never write to the host folder
- **Problem:** The first Docker setup ran as user ID 1000 and wrote `vendor/`, `node_modules` and uploads into the bind-mounted repository. On a Linux host where the user has another ID (the GitHub runner uses 1001), that fails.
- **Decision:** The api keeps its autoloader in the image (`COMPOSER_VENDOR_DIR=/opt/vendor`) and uploads in a Docker volume. The web UI is built inside its own image. The containers still run as non-root users.
- **Why:** `docker compose up` must work on any reviewer machine with no manual step. Uploads in a volume are also outside the code folder, which is safer.
- **Decided by:** Nadi
