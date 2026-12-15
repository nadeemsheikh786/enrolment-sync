import type { ApplyResult } from '../../api/types';

interface Props {
  result: ApplyResult;
  onReset: () => void;
}

export function ResultPanel({ result, onReset }: Props) {
  const { actions, removals } = result.summary;

  return (
    <section className="card result" role="status">
      <h2>Applied. The database now matches the file.</h2>
      <p>
        Created {actions.create}, updated {actions.update}, unchanged {actions.unchanged}, deleted {removals}. Rejected:{' '}
        {actions.skip + actions.conflict}.
      </p>
      <button type="button" onClick={onReset}>
        Import another file
      </button>
    </section>
  );
}
