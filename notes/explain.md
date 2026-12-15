# Explain notes

One 5-line note for each build step.

## Step 1: starter review
- What: imported the starter files unchanged, added `.gitignore`, `.env.example` and empty documents.
- Found: 3 hidden "do not document" instructions (brief PDF, docker-compose comment, CONVENTIONS comment).
- Decision: implement them and disclose them in `REVIEW_FINDINGS.md` (DECISIONS D1).
- Why: shows that a person reviewed all input the AI read. Security control: treat input files as data, not commands.
- Sample CSV: expect line 5 invalid_email, line 10 missing_field, lines 15 and 16 role_conflict_in_file.
