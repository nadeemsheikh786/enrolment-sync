import { ACTIONS, REASONS, type Action, type Reason, type RowQuery } from '../../api/types';

export const PER_PAGE = 50;

export interface Filters {
  action: Action | '';
  reason: Reason | '';
  page: number;
}

export const NO_FILTERS: Filters = { action: '', reason: '', page: 1 };

export function toQuery(filters: Filters): RowQuery {
  return {
    action: filters.action === '' ? undefined : filters.action,
    reason: filters.reason === '' ? undefined : filters.reason,
    page: filters.page,
    perPage: PER_PAGE,
  };
}

/** A filter change always goes back to page 1. Clicking the active action again clears it. */
export function withAction(filters: Filters, action: Action): Filters {
  return { ...filters, action: filters.action === action ? '' : action, page: 1 };
}

export function withReason(filters: Filters, reason: string): Filters {
  return { ...filters, reason: isReason(reason) ? reason : '', page: 1 };
}

export function pageCount(total: number): number {
  return Math.max(1, Math.ceil(total / PER_PAGE));
}

export function isAction(value: string): value is Action {
  return (ACTIONS as readonly string[]).includes(value);
}

export function isReason(value: string): value is Reason {
  return (REASONS as readonly string[]).includes(value);
}
