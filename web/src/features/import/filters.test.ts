import { describe, expect, it } from 'vitest';
import { NO_FILTERS, pageCount, toQuery, withAction, withReason } from './filters';

describe('filters', () => {
  it('clicking an action filters by it and goes back to page 1', () => {
    expect(withAction({ ...NO_FILTERS, page: 4 }, 'skip')).toEqual({ action: 'skip', reason: '', page: 1 });
  });

  it('clicking the active action again clears it', () => {
    expect(withAction({ action: 'skip', reason: '', page: 2 }, 'skip').action).toBe('');
  });

  it('ignores an unknown reason', () => {
    expect(withReason(NO_FILTERS, 'drop table').reason).toBe('');
    expect(withReason(NO_FILTERS, 'bad_date').reason).toBe('bad_date');
  });

  it('empty filters become undefined in the query', () => {
    expect(toQuery({ action: '', reason: 'bad_date', page: 3 })).toEqual({ action: undefined, reason: 'bad_date', page: 3, perPage: 50 });
  });

  it('page count is at least 1', () => {
    expect(pageCount(0)).toBe(1);
    expect(pageCount(50)).toBe(1);
    expect(pageCount(51)).toBe(2);
  });
});
