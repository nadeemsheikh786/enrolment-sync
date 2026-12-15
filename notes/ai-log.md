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
