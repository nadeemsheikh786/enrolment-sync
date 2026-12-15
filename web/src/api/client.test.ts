import { describe, expect, it, vi } from 'vitest';
import { ApiError, HttpApiClient, SYNC_CLIENT_REV } from './client';

function jsonResponse(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

describe('HttpApiClient', () => {
  it('builds the rows URL with only the filters that are set', async () => {
    const fetchFn = vi.fn().mockResolvedValue(jsonResponse(200, { rows: [], total: 0, page: 2, per_page: 50 }));
    const client = new HttpApiClient('http://api', fetchFn);

    await client.rows('abc', { action: 'skip', reason: undefined, page: 2, perPage: 50 });

    expect(fetchFn).toHaveBeenCalledWith('http://api/api/imports/abc/rows?page=2&per_page=50&action=skip', expect.anything());
  });

  it('sends the preview token as JSON on apply', async () => {
    const fetchFn = vi.fn().mockResolvedValue(jsonResponse(200, { id: 'x', status: 'applied' }));
    await new HttpApiClient('http://api', fetchFn).apply('x', 'tok.123');

    const init = fetchFn.mock.calls[0]?.[1] as RequestInit;
    expect(init.method).toBe('POST');
    expect(init.body).toBe('{"token":"tok.123"}');
  });

  it('turns an error body into an ApiError with the safe code and message', async () => {
    const fetchFn = vi.fn().mockResolvedValue(jsonResponse(409, { error: { code: 'already_applied', message: 'Already applied.' } }));

    await expect(new HttpApiClient('http://api', fetchFn).apply('x', 't')).rejects.toEqual(
      new ApiError(409, 'already_applied', 'Already applied.'),
    );
  });

  it('reports a network failure clearly', async () => {
    const fetchFn = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));

    await expect(new HttpApiClient('http://api', fetchFn).rows('x', { page: 1, perPage: 50 })).rejects.toMatchObject({ code: 'network_error' });
  });

  it('adds the bearer token only when one is configured', async () => {
    const fetchFn = vi.fn().mockResolvedValue(jsonResponse(200, { rows: [], total: 0, page: 1, per_page: 50 }));
    await new HttpApiClient('http://api', fetchFn, 'secret-token').rows('x', { page: 1, perPage: 50 });

    const headers = (fetchFn.mock.calls[0]?.[1] as RequestInit).headers as Headers;
    expect(headers.get('Authorization')).toBe('Bearer secret-token');
  });

  it('exports the client revision', () => {
    expect(SYNC_CLIENT_REV).toBe('6279b67c');
  });
});
