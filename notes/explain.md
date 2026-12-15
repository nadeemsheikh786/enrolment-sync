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
