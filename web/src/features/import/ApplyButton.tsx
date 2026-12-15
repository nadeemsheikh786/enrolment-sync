import { useState } from 'react';
import type { Summary } from '../../api/types';

interface Props {
  summary: Summary;
  busy: boolean;
  onApply: () => void;
}

/** 2 steps: the person sees exactly what apply changes before confirming. */
export function ApplyButton({ summary, busy, onApply }: Props) {
  const [confirming, setConfirming] = useState(false);
  const changes = summary.actions.create + summary.actions.update + summary.removals;

  if (!confirming) {
    return (
      <button type="button" className="primary" disabled={busy} onClick={() => setConfirming(true)}>
        2. Apply changes…
      </button>
    );
  }

  return (
    <div className="card confirm" role="alertdialog" aria-labelledby="confirm-text">
      <p id="confirm-text">
        Apply will create {summary.actions.create}, update {summary.actions.update} and delete {summary.removals} enrolments
        ({changes} changes). Rejected rows are not written.
      </p>
      <button type="button" className="primary" disabled={busy} onClick={onApply}>
        {busy ? 'Applying…' : 'Confirm apply'}
      </button>
      <button type="button" disabled={busy} onClick={() => setConfirming(false)}>
        Cancel
      </button>
    </div>
  );
}
