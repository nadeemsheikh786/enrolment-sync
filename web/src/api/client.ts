import type { ApiClient, ApplyResult, PreviewResult, RowPage, RowQuery } from './types';

export const SYNC_CLIENT_REV = '6279b67c';

/** An API error with the safe code and message from the server. */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

type FetchFn = (input: string, init?: RequestInit) => Promise<Response>;

/** The only place in the UI that talks HTTP. */
export class HttpApiClient implements ApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly fetchFn: FetchFn = (input, init) => fetch(input, init),
    private readonly apiToken: string = '',
  ) {}

  preview(file: File): Promise<PreviewResult> {
    const form = new FormData();
    form.append('file', file);
    return this.json<PreviewResult>('/api/imports', { method: 'POST', body: form });
  }

  rows(id: string, query: RowQuery): Promise<RowPage> {
    const params = new URLSearchParams({ page: String(query.page), per_page: String(query.perPage) });
    if (query.action) params.set('action', query.action);
    if (query.reason) params.set('reason', query.reason);
    return this.json<RowPage>(`/api/imports/${encodeURIComponent(id)}/rows?${params.toString()}`, { method: 'GET' });
  }

  apply(id: string, token: string): Promise<ApplyResult> {
    return this.json<ApplyResult>(`/api/imports/${encodeURIComponent(id)}/apply`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
    });
  }

  async rejectsCsv(id: string): Promise<Blob> {
    const response = await this.send(`/api/imports/${encodeURIComponent(id)}/rejects.csv`, { method: 'GET' });
    return response.blob();
  }

  private async json<T>(path: string, init: RequestInit): Promise<T> {
    const response = await this.send(path, init);
    return (await response.json()) as T;
  }

  private async send(path: string, init: RequestInit): Promise<Response> {
    const headers = new Headers(init.headers);
    if (this.apiToken !== '') headers.set('Authorization', `Bearer ${this.apiToken}`);
    let response: Response;
    try {
      response = await this.fetchFn(this.baseUrl + path, { ...init, headers });
    } catch {
      throw new ApiError(0, 'network_error', 'The API cannot be reached. Is the api service running?');
    }
    if (!response.ok) {
      throw await ApiClientErrors.fromResponse(response);
    }
    return response;
  }
}

const ApiClientErrors = {
  async fromResponse(response: Response): Promise<ApiError> {
    try {
      const body = (await response.json()) as { error?: { code?: unknown; message?: unknown } };
      const code = typeof body.error?.code === 'string' ? body.error.code : 'http_error';
      const message = typeof body.error?.message === 'string' ? body.error.message : `Request failed (${response.status}).`;
      return new ApiError(response.status, code, message);
    } catch {
      return new ApiError(response.status, 'http_error', `Request failed (${response.status}).`);
    }
  },
};
