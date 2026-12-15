import { useEffect, useState } from 'react';
import { useApi } from '../../api/ApiContext';
import { ApiError } from '../../api/client';
import { REASONS, type RowPage } from '../../api/types';
import { ACTION_LABELS, explain } from './labels';
import { pageCount, toQuery, withReason, type Filters } from './filters';

interface Props {
  runId: string;
  filters: Filters;
  onFilters: (filters: Filters) => void;
}

export function PreviewTable({ runId, filters, onFilters }: Props) {
  const api = useApi();
  const [page, setPage] = useState<RowPage | null>(null);
  const [error, setError] = useState('');

  useEffect(() => {
    let current = true;
    api
      .rows(runId, toQuery(filters))
      .then((result) => {
        if (current) {
          setPage(result);
          setError('');
        }
      })
      .catch((e: unknown) => {
        if (current) setError(e instanceof ApiError ? e.message : 'The rows cannot be loaded.');
      });
    return () => {
      current = false;
    };
  }, [api, runId, filters]);

  const pages = pageCount(page?.total ?? 0);

  return (
    <section className="card">
      <div className="filters">
        <label htmlFor="reason">Reason</label>
        <select id="reason" value={filters.reason} onChange={(e) => onFilters(withReason(filters, e.target.value))}>
          <option value="">All reasons</option>
          {REASONS.map((reason) => (
            <option key={reason} value={reason}>
              {reason}
            </option>
          ))}
        </select>
        {filters.action !== '' && (
          <button type="button" className="link" onClick={() => onFilters({ ...filters, action: '', page: 1 })}>
            Clear “{ACTION_LABELS[filters.action]}” filter
          </button>
        )}
      </div>
      {error !== '' && <p className="error" role="alert">{error}</p>}
      <table>
        <thead>
          <tr>
            <th scope="col">Line</th>
            <th scope="col">Action</th>
            <th scope="col">Why</th>
            <th scope="col">Email</th>
            <th scope="col">Name</th>
            <th scope="col">Course</th>
            <th scope="col">Role</th>
          </tr>
        </thead>
        <tbody>
          {page?.rows.map((row) => (
            <tr key={row.line} className={`row-${row.action}`}>
              <td>{row.line}</td>
              <td>
                <span className={`tag tag-${row.action}`}>{ACTION_LABELS[row.action]}</span>
              </td>
              <td>
                <code>{row.reason}</code> {row.reason === 'ok' ? row.detail : explain(row.reason, row.detail)}
              </td>
              <td>{row.raw.email}</td>
              <td>
                {row.raw.first_name} {row.raw.last_name}
              </td>
              <td>{row.raw.course_code}</td>
              <td>{row.raw.role}</td>
            </tr>
          ))}
          {page !== null && page.rows.length === 0 && (
            <tr>
              <td colSpan={7}>No rows match these filters.</td>
            </tr>
          )}
        </tbody>
      </table>
      <nav className="pager" aria-label="Pages">
        <button type="button" disabled={filters.page <= 1} onClick={() => onFilters({ ...filters, page: filters.page - 1 })}>
          Previous
        </button>
        <span>
          Page {filters.page} of {pages} ({page?.total ?? 0} rows)
        </span>
        <button type="button" disabled={filters.page >= pages} onClick={() => onFilters({ ...filters, page: filters.page + 1 })}>
          Next
        </button>
      </nav>
    </section>
  );
}
