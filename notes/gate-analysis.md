# Gate analysis (draft for Nadi)

Status: proposal. Nadi decides each gate. After a decision, the entry moves to `DECISIONS.md` with `Decided by: Nadi`.

How to read each entry:

- **Problem:** what the brief does not say.
- **Evidence:** what the brief and the sample file do say.
- **Options:** each choice, with its advantages (+) and costs (-).
- **Recommendation and why.**
- **Interview line:** 1 or 2 sentences to say in the live session.
- **Live change:** what you change if a reviewer asks for the other option.

A general principle drives most of these choices. The brief says "the file is the source of truth" and "never overwrite stored data with older data". So when we are not sure, we prefer the option that **never writes wrong data silently**. It is better to reject a row with a clear reason than to guess and store a wrong value.

---

## G1. Invalid UTF-8 in the file

- **Problem:** "Files come from several exporting systems." Some old systems export Windows-1252 (for example, `é` as byte `0xE9`). The brief does not say what to do with bytes that are not valid UTF-8.
- **Evidence:** Names in the sample include Maori and Vietnamese names (Wiremu, Aroha, Minh, Linh). Real data will contain macrons and accents (`Māori`, `Nguyễn`).
- **Options:**
  1. **Detect per file: if the file is not valid UTF-8, convert the whole file from Windows-1252.**
     + Names from old Windows exports stay correct.
     - The detection is a heuristic. A file in another encoding (for example, Latin-2) converts wrongly but silently.
  2. **Detect per row: convert only the rows that are not valid UTF-8.**
     + Handles a file that mixes 2 encodings.
     - A mixed file is a sign of a broken export. Row-level conversion hides that problem.
  3. **Reject the file with a file-level error.**
     + Never stores a wrong character.
     - A whole import fails because of 1 accent. Operators will be angry, and the brief asks us to handle messy data.
  4. **Replace bad bytes with `U+FFFD` (the replacement character).**
     + Never fails.
     - Stores corrupted names, for example `Ren� Dupont`. This breaks "normalise display names".
- **Recommendation:** Option 2, per row, with a fixed fallback to Windows-1252. Each converted line is logged with its line number, so an operator can see it.
- **Why:** Option 2 is correct for a pure UTF-8 file, for a pure Windows-1252 file and for a mixed file. Windows-1252 is the most common non-UTF-8 export in practice (Excel on Windows). Every byte value maps to a character in Windows-1252, so the conversion never fails. The log line keeps the action visible. Also, we check UTF-8 validity per row anyway, because the file is streamed and we never see the whole file at once.
- **Interview line:** "We stream the file, so we validate encoding per row. Valid UTF-8 passes. Anything else is decoded as Windows-1252, the usual Excel export, and logged with its line number."
- **Live change:** Change 1 method in `EncodingDetector` to throw a file-level error instead.

## G2. Empty lines

- **Problem:** Is an empty line a data row? This decides the `line` numbers in the JSON output.
- **Evidence:** The brief says "line is the 1-based data row (header excluded)". It does not mention empty lines. Exports often end with 1 or more empty lines.
- **Options:**
  1. **Skip empty lines and do not count them.** `line` = the number of the data row.
     + Matches the brief's words "data row" exactly.
     + A trailing empty line does not create a fake error row.
     - The `line` number can differ from the line number in a text editor.
  2. **Skip empty lines but count them.** `line` = physical line minus 1.
     + `line` matches the editor line (minus the header).
     - An empty line is not a data row, so this contradicts the brief. Also, a quoted field with a new line inside it breaks this match anyway.
  3. **Report an empty line as `skip` / `missing_field`.**
     + Nothing is hidden.
     - Noise: every file that ends with a new line shows a fake error.
- **Recommendation:** Option 1. Also, `rejects.csv` and the UI show the data row number, which is the same number the CLI uses.
- **Why:** The brief defines `line` as the data row. Option 2 can never match the editor line in all cases, because a CSV field can contain a new line. So we use the definition the brief gives.
- **Interview line:** "Line means data row, as the brief says. A physical line number cannot be stable because quoted fields can contain new lines."
- **Live change:** 1 line in `StreamingCsvSource`: increment the counter before the empty check.

## G3. Name normalisation

- **Problem:** "Normalise display names before saving." The brief does not define "normalise".
- **Evidence:** The sample has `O'Brien`. Real data will have `McDonald`, `van der Berg`, `Mary-Jane`, `JOHN SMITH` and `john smith`.
- **Options:**
  1. **White space and Unicode only.** Trim, collapse inner spaces, Unicode NFC, remove control characters. Do not change case.
     + Never damages a correct name.
     - `JOHN SMITH` stays in capitals.
  2. **Option 1 + title case only when the whole name is upper case or lower case.** Keep mixed case as it is.
     + Fixes the common export problems (all capitals, all lower case).
     + Never damages a name that a person typed with care (`McDonald`, `van der Berg`, `DeShawn`).
     - An all-capitals `MCDONALD` becomes `Mcdonald`, not `McDonald`.
  3. **Always title case, with special rules (Mc, Mac, O', van, de).**
     + Looks "clean".
     - Wrong for many real names: `Macy` becomes `MacY`, `van der Berg` (Dutch) and `Van Der Berg` are both valid. A rule list is never complete, and it breaks names of real people.
- **Recommendation:** Option 2. Title case keeps capitals after `'` and `-` (`O'Brien`, `Mary-Jane`). We do not add `Mc` rules.
- **Why:** The rule is "change case only when the source has clearly lost case information". When a name has mixed case, a person typed it, and the person knows their own name better than our code. This is also a respect issue: names are part of identity.
- **Interview line:** "We only fix case when the export clearly lost it, all upper or all lower. Mixed case is a human choice and we keep it. A Mc/Mac rule list breaks real names."
- **Live change:** `NameNormaliser` is 1 class. Add a rule there, plus 1 test.

## G4. `course_code`

- **Problem:** The brief does not say if `cs101` and `CS101` are the same course.
- **Evidence:** All sample codes are upper case (`CS101`, `MATH200`).
- **Options:**
  1. **Trim and uppercase.**
     + `cs101` and `CS101` match the same course, so no duplicate enrolments.
     - If a real system uses case-sensitive codes, 2 courses merge. This is very unlikely.
  2. **Trim only.**
     + Keeps the data as given.
     - `cs101` and `CS101` become 2 enrolments, and `role_conflict_in_file` misses real conflicts.
- **Recommendation:** Option 1. Also collapse inner white space.
- **Why:** Course codes are identifiers. Moodle course short names are matched case-insensitively in practice, and a case mismatch is an export problem, not a real different course.
- **Interview line:** "Course code is part of the identity key, like email. We normalise both, so the conflict and duplicate checks see the same key."
- **Live change:** `CourseCodeNormaliser`, 1 line.

## G5. Date with a time zone offset or `Z`

- **Problem:** The brief says dates are local Pacific/Auckland time "no offset". What if a row has `2026-03-11T09:00:00Z` or `+13:00`?
- **Evidence:** "Files come from several exporting systems" and "the data is not clean".
- **Options:**
  1. **Reject as `bad_date`.**
     + Strictly follows the brief's format contract.
     + No guess: a wrong offset can move an enrolment by 1 day.
     - A row with a correct, explicit offset is rejected.
  2. **Accept and honour the offset.**
     + No information is lost: an explicit offset is more precise than local time.
     - The brief says "no offset". A system that writes `Z` but means local time (a common bug) gets a 13 hour error, silently.
  3. **Ignore the offset and treat the value as local time.**
     - The worst option: it is silently wrong whenever the offset is real.
- **Recommendation:** Option 1.
- **Why:** The input contract says "no offset". A value outside the contract is a sign that the exporting system is different or broken. A `skip` with `bad_date` is visible and easy to fix. A silent 13 hour shift is not visible. Note: honouring the offset is a good second option, and the change is small, so say this in the interview.
- **Interview line:** "The contract says local time with no offset, so an offset means the export is not what we expect. We reject it visibly instead of guessing. Honouring the offset is a 1 line change if the business wants it."
- **Live change:** `LocalDateTimeParser`: accept the offset formats and skip the time zone conversion for them.

## G6. Daylight saving time (DST)

- **Problem:** Pacific/Auckland has DST.
  - **Gap:** on the last Sunday of September, clocks go from 02:00 to 03:00. A time like `02:30` does not exist.
  - **Overlap:** on the first Sunday of April, clocks go from 03:00 back to 02:00. A time like `02:30` happens 2 times (first in NZDT, UTC+13, then in NZST, UTC+12).
- **Evidence:** The brief requires UTC storage. The sample has no DST edge times, but 200,000 real rows will.
- **Options for the gap:**
  1. **`bad_date`.**
     + The time does not exist, so the value is invalid. No guess.
     - A row is rejected for a 1 hour window a year.
  2. **Shift forward (PHP's default: `02:30` becomes `03:30`).**
     - A silent change of the value.
- **Options for the overlap:**
  1. **Earlier instant (the first `02:30`, NZDT).**
     + Deterministic. Matches PostgreSQL and most libraries.
     - 50% chance it is not what the source system meant.
  2. **Later instant.**
     - The same problem, and less common.
  3. **`bad_date`.**
     + No guess.
     - The time is valid, so rejecting it is too strict.
- **Recommendation:** Gap = `bad_date`. Overlap = earlier instant.
- **Why:** A gap time is not a real time, so it is invalid data. An overlap time is real but ambiguous, and the error is 1 hour at most, so a deterministic rule is better than a rejection. We must code the gap check by hand: PHP `DateTimeImmutable` shifts gap times silently. We detect this by a round trip: parse, format back to local time and compare with the input. Interview tip: this is a very good place to show depth.
- **Interview line:** "PHP silently moves a time in the DST gap forward. We detect it with a round trip check and reject it. An overlap time is real, so we take the earlier instant, like PostgreSQL."
- **Live change:** `LocalDateTimeParser`, 1 method.

## G7. Is `ends_at` optional?

- **Problem:** The brief lists `ends_at` as a column but does not say if it can be empty.
- **Evidence:** An enrolment without an end date is normal in learning systems (Moodle: "enrolment ends: never"). All sample rows have a value.
- **Options:**
  1. **Optional: empty means "no end date" (`NULL`).**
     + Matches how real enrolments work.
     - A row where the export lost the value is accepted with no end date.
  2. **Required: empty means `missing_field`.**
     + Strict.
     - Rejects valid open-ended enrolments.
- **Recommendation:** Option 1. All other columns are required.
- **Why:** An open-ended enrolment is a normal business case. The schema allows `NULL` for `ends_at` only.
- **Interview line:** "An enrolment with no end date is normal in Moodle. So `ends_at` is the only optional field, and the database repeats that rule."
- **Live change:** Add `ends_at` to the required list in `MissingFieldRule`.

## G8. `ends_at` equal to `starts_at`

- **Problem:** The reason is `ends_before_start`. Is "equal" before?
- **Options:**
  1. **Equal is valid.** Only `ends_at < starts_at` fails.
     + Matches the name of the reason code exactly.
     - A zero-length enrolment is accepted.
  2. **Equal is invalid.**
     - The reason name `ends_before_start` would be wrong for this case.
- **Recommendation:** Option 1. The database `CHECK (ends_at >= starts_at)` has the same rule.
- **Why:** We follow the literal name of the reason code. "Before" means strictly earlier.
- **Interview line:** "The code is `ends_before_start`, so equal is not before. The database CHECK has the same rule."
- **Live change:** `DateOrderRule`: change `<` to `<=`, and change the CHECK.

## G9. Invalid `role` or `status` value

- **Problem:** The brief has no reason code for `role = "lecturer"` or `status = "deleted"`. The list of reason codes is fixed.
- **Options:**
  1. **`missing_field`: the field has no valid value.**
     + Uses the fixed list. The JSON shape stays valid for the reviewers' parser.
     - The name is not exact. We must explain it in the text output, the UI and `rejects.csv`.
  2. **New reason code `invalid_value`.**
     + Clear.
     - Breaks the brief's fixed list. A reviewer's parser may reject an unknown code.
  3. **`bad_date`.**
     - Wrong meaning.
- **Recommendation:** Option 1. The text output, the UI and `rejects.csv` add a detail message, for example "role 'lecturer' is not one of student, teacher, assistant". The JSON output keeps the fixed shape.
- **Why:** The JSON contract is the most important external contract, because the reviewers test it automatically. Inside the fixed list, `missing_field` is the nearest meaning: "a required field has no usable value". The detail message removes the ambiguity for people.
- **Interview line:** "The reason code list is a fixed contract, so we do not add codes. We map it to `missing_field`, meaning 'no usable value', and give the exact detail in the human outputs."
- **Live change:** If they want `invalid_value`: 1 enum case, 1 rule class, 1 test. This is exactly live change 1 in the plan.

## G10. Over-long fields and lines

- **Problem:** Security limits (plan 5.2) need a result when a value is too long.
- **Options:**
  1. **Over-long email = `invalid_email`. Other over-long field = `missing_field` with a detail message. Over-long line (> 64 KB) = file-level error.**
     + Uses the fixed list. Email has a real maximum (RFC 5321: 254 characters in practice).
     - Same naming issue as G9.
  2. **Truncate the value.**
     - Silently stores wrong data.
  3. **File-level error for any over-long field.**
     - 1 bad row stops the whole import.
- **Recommendation:** Option 1. The line limit is a file error because a 64 KB line is not a real enrolment. It is a broken file or an attack, and the parser cannot safely continue.
- **Why:** Row problems are `skip` with a reason. File problems stop the import. This is the same rule everywhere.
- **Interview line:** "Row problems skip the row, file problems stop the file. A 64 KB line is a broken file or an attack, so it stops the import."

## G11. Role conflict and duplicate on the same rows

- **Problem:** A row can be a duplicate (same email, course, role) and also part of a role conflict (same email, course, other role). Which code wins?
- **Evidence:** The brief: "Every such row is a conflict." It does not say "except duplicates".
- **Options:**
  1. **Role conflict first. Every row in a role conflict group is `conflict`, including duplicates.**
     + Follows "every such row" literally.
     + Safe: the database does not change for this person and course until the source is fixed.
     - A duplicate row is not reported as a duplicate.
  2. **Duplicate first, then role conflict on the remaining rows.**
     + Each row gets its "first" problem.
     - Some rows in the group would not be `conflict`, which contradicts "every such row".
- **Recommendation:** Option 1.
- **Why:** A role conflict means the source system does not know the person's role. Any write for that person and course is a guess. So the whole group stops, and the order is "worst problem first".
- **Interview line:** "A role conflict means the source does not know the role, so no row for that person and course is safe. Every row in the group is a conflict, as the brief says."
- **Live change:** The order of checks is configured in 1 place.

## G12. Same `source_updated_at`, different data

- **Problem:** The file row and the stored row have the same timestamp, but other values are different.
- **Evidence:** "Never overwrite stored data with **older** data." Equal is not older. "The file is the source of truth."
- **Options:**
  1. **`update`.**
     + Follows the literal rule: equal is not older.
     + The file is the source of truth.
     - 2 different versions with the same timestamp. The last import wins.
  2. **`skip` / `stale_source`.**
     - Equal is not stale. Wrong reason code.
  3. **`conflict`.**
     - `role_conflict_in_file` is the only conflict reason, and it is about the file, not the database.
- **Recommendation:** Option 1. The guarded upsert uses `>=` for this reason.
- **Why:** The brief's rule is about "older". When the timestamp is the same, the file wins because it is the source of truth.
- **Interview line:** "Only older data is blocked. With an equal timestamp, the file is the source of truth, so it wins. The upsert guard uses >= for that reason."

## G13. Enrolments that are not in the file

- **Problem:** "After an import, the database must match the file." If an enrolment is in the database but not in the file, does it stay?
- **Evidence:** The action list has no `delete`. But "must match the file" is impossible without removals.
- **Options:**
  1. **Full snapshot: delete absent enrolments on apply. Show them as `removals` in the text output, the UI and the API. Keep the JSON `rows` shape exactly.**
     + The only option that makes "the database must match the file" true.
     + The fixed JSON shape is unchanged. Removals are not rows of the file, so they do not belong in `rows`.
     - Danger: a partial file (for example, 1 faculty only) deletes everything else.
  2. **Never delete.**
     + Safe.
     - Breaks the rule "the database must match the file".
  3. **Set absent enrolments to `suspended`.**
     + Reversible.
     - Changes data the file did not mention. Not a match either.
- **Recommendation:** Option 1, with 2 safety controls:
  - The preview shows the removal count first, in red, before apply.
  - A file with 0 valid rows never deletes anything (an empty or broken file must not wipe the database).
  - Removals of rows with a newer stored `source_updated_at` than the file is not checkable (absent rows have no file timestamp), so we document this limit.
  - People are never deleted (only enrolments), because `people` can have other uses. This is documented.
- **Why:** This is the only reading that matches the main rule. The risk is real, so the preview makes it impossible to miss.
- **Interview line:** "Match the file means removals. Delete is not in the action list because the action list is about file rows. We report removals separately, never on an empty file, and the preview shows them first."
- **Live change:** If they say "never delete", the use case skips 1 step. The step is 1 class.

## G14. CLI exit codes

- **Problem:** What exit code does a run with rejected rows return?
- **Options:**
  1. **`0` = all rows good, `1` = processed but some rows are `skip` or `conflict`, `2` = bad arguments or file, `3` = database error. Same rule for dry run and apply.**
     + A script can tell "clean" from "needs fixing" without parsing the output.
     - Some tools treat any non-zero code as failure.
  2. **`0` whenever the file was processed.**
     + Simple.
     - A CI job cannot detect bad rows without parsing JSON.
- **Recommendation:** Option 1.
- **Why:** This is the usual Unix convention for tools like linters: `1` means "the tool worked and found problems", `2` means "the tool could not work". The sample file returns `1`, because it has 4 rejected rows. The JSON is printed in all cases.
- **Interview line:** "Exit code 1 means the run worked but found bad rows, like a linter. 2 is your input, 3 is our database."

## G15. Database port

- **Problem:** The starter publishes `5432:5432`. That opens the database on all network interfaces of the host.
- **Options:**
  1. **Bind to `127.0.0.1:5432` only.**
     + The developer can still use `psql` on the host. Other machines cannot connect.
     - The rule "extend, do not replace" needs a small change to 1 starter line. We document it.
  2. **Do not publish the port.**
     + Most secure.
     - Reviewers cannot inspect the database with their own tools.
  3. **Keep `5432:5432`.**
     - On a laptop on public Wi-Fi, the database with default passwords is open to the network.
- **Recommendation:** Option 1, with the port configurable (`DB_HOST_PORT`, default 5432), because a reviewer may already run PostgreSQL on 5432.
- **Why:** Security by default, and reviewers keep access.
- **Interview line:** "Docker publishes on all interfaces by default and bypasses some host firewalls. We bind to localhost, so the dev experience stays the same and the network exposure goes."

## G16. API token and rate limit

- **Problem:** The UI needs the API. Auth is not in the brief.
- **Options for the token:**
  1. **Off by default, on when `API_TOKEN` is set.**
     + Reviewers run `docker compose up` with no extra step.
     - A default install has no auth.
  2. **On by default.**
     + Secure by default.
     - The UI needs the token too. That adds a setup step, and the brief says `docker compose up` must start everything.
- **Options for the rate limit:**
  1. **Document as out of scope.**
     + No extra moving parts. The API is for a local tool.
     - No protection against upload floods.
  2. **Database counter per IP.**
     + Works with PHP's process model.
     - More code to explain, for a risk the brief does not mention.
- **Recommendation:** Token off by default, with a startup log warning when it is off. The API container only listens on `127.0.0.1`, like the database. Rate limit: out of scope, with upload size and row limits as the DoS control.
- **Why:** The real control is "not reachable from the network". The token is a second layer for a real deployment. We say this clearly in `SECURITY.md`.
- **Interview line:** "Local tool, so we bind to localhost and keep the token optional. For production, set API_TOKEN and put a reverse proxy with rate limits in front. That is in SECURITY.md."
