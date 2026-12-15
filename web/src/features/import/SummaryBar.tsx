import { ACTIONS, type Action, type Summary } from '../../api/types';
import { ACTION_LABELS } from './labels';

interface Props {
  summary: Summary;
  activeAction: Action | '';
  onSelect: (action: Action) => void;
}

export function SummaryBar({ summary, activeAction, onSelect }: Props) {
  return (
    <div className="summary" role="group" aria-label="Rows by action">
      {ACTIONS.map((action) => (
        <button
          key={action}
          type="button"
          className={`pill pill-${action}${activeAction === action ? ' active' : ''}`}
          aria-pressed={activeAction === action}
          onClick={() => onSelect(action)}
        >
          <span className="count">{summary.actions[action]}</span> {ACTION_LABELS[action]}
        </button>
      ))}
      <span className={`pill pill-removals${summary.removals > 0 ? ' warn' : ''}`}>
        <span className="count">{summary.removals}</span> Removals
      </span>
      <span className="total">{summary.total} rows</span>
    </div>
  );
}
