import type { Removal } from '../../api/types';

interface Props {
  count: number;
  removals: Removal[];
}

/** Stored enrolments that are not in the file. Apply deletes them (decision D14), so they come first. */
export function RemovalsList({ count, removals }: Props) {
  if (count === 0) return null;

  return (
    <section className="card removals" aria-labelledby="removals-title">
      <h2 id="removals-title">Apply deletes {count} enrolments that are not in the file</h2>
      <ul>
        {removals.map((r) => (
          <li key={`${r.email}|${r.course_code}`}>
            {r.email} · {r.course_code} · {r.role}
          </li>
        ))}
      </ul>
      {count > removals.length && <p className="hint">and {count - removals.length} more.</p>}
    </section>
  );
}
