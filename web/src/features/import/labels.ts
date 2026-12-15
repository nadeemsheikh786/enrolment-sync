import type { Action, Reason } from '../../api/types';

/** Plain words for each action and reason. */
export const ACTION_LABELS: Record<Action, string> = {
  create: 'Create',
  update: 'Update',
  unchanged: 'Unchanged',
  skip: 'Skip',
  conflict: 'Conflict',
};

export const REASON_TEXT: Record<Reason, string> = {
  ok: 'Valid row.',
  invalid_email: 'The email address is not valid.',
  missing_field: 'A required field is empty or has no usable value.',
  bad_date: 'A date is not a valid local date and time.',
  ends_before_start: 'The end date is before the start date.',
  role_conflict_in_file: 'The file gives this person more than 1 role in this course.',
  stale_source: 'The data is older than data already known.',
  duplicate_in_file: 'An earlier row in the file has the same email, course and role.',
};

/** The detail from the server is more exact; fall back to the general text. */
export function explain(reason: Reason, detail: string): string {
  return detail !== '' ? detail : REASON_TEXT[reason];
}
