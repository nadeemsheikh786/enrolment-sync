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
