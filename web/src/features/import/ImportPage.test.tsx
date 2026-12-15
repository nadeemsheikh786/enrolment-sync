import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ApiContext } from '../../api/ApiContext';
import type { ApiClient, PreviewResult, Summary } from '../../api/types';
import { ImportPage } from './ImportPage';

const summary: Summary = {
  total: 3,
  actions: { create: 1, update: 0, unchanged: 0, skip: 1, conflict: 1 },
  reasons: { ok: 1, invalid_email: 1, missing_field: 0, bad_date: 0, ends_before_start: 0, role_conflict_in_file: 1, stale_source: 0, duplicate_in_file: 0 },
  removals: 2,
};
const preview: PreviewResult = {
  id: 'run-1',
  status: 'previewed',
  token: 'tok',
  summary,
  removals: [{ email: 'gone@x.com', course_code: 'CS101', role: 'student' }],
};

function fakeClient(): ApiClient {
  return {
    preview: vi.fn().mockResolvedValue(preview),
    rows: vi.fn().mockResolvedValue({
      rows: [{ line: 2, action: 'skip', reason: 'invalid_email', detail: '', raw: { email: '<img src=x onerror=alert(1)>', first_name: 'Ann' } }],
      total: 1,
      page: 1,
      per_page: 50,
    }),
    apply: vi.fn().mockResolvedValue({ id: 'run-1', status: 'applied', summary, removals: [] }),
    rejectsCsv: vi.fn(),
  };
}

afterEach(cleanup);

describe('ImportPage', () => {
  it('previews, shows removals first, then applies after confirmation', async () => {
    const client = fakeClient();
    render(
      <ApiContext.Provider value={client}>
        <ImportPage />
      </ApiContext.Provider>,
    );

    fireEvent.change(screen.getByLabelText(/Choose the SIS export/), { target: { files: [new File(['x'], 'a.csv')] } });
    fireEvent.click(screen.getByRole('button', { name: 'Preview changes' }));

    expect(await screen.findByText(/Apply deletes 2 enrolments/)).toBeTruthy();
    expect(await screen.findByText('The email address is not valid.')).toBeTruthy();
    // File values are shown as text, never as HTML.
    expect(screen.getByText('<img src=x onerror=alert(1)>')).toBeTruthy();

    fireEvent.click(screen.getByRole('button', { name: /Apply changes/ }));
    expect(screen.getByText(/create 1, update 0 and delete 2/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Confirm apply' }));

    await waitFor(() => expect(client.apply).toHaveBeenCalledWith('run-1', 'tok'));
    expect(await screen.findByText(/The database now matches the file/)).toBeTruthy();
  });

  it('clicking a summary count filters the table', async () => {
    const client = fakeClient();
    render(
      <ApiContext.Provider value={client}>
        <ImportPage />
      </ApiContext.Provider>,
    );
    fireEvent.change(screen.getByLabelText(/Choose the SIS export/), { target: { files: [new File(['x'], 'a.csv')] } });
    fireEvent.click(screen.getByRole('button', { name: 'Preview changes' }));
    await screen.findByText(/Apply deletes/);

    fireEvent.click(screen.getByRole('button', { name: /Conflict/ }));

    await waitFor(() =>
      expect(client.rows).toHaveBeenLastCalledWith('run-1', { action: 'conflict', reason: undefined, page: 1, perPage: 50 }),
    );
  });
});
