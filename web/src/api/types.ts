// Types of the HTTP API. They mirror the PHP DTOs; changing one means changing both.

export const ACTIONS = ['create', 'update', 'unchanged', 'skip', 'conflict'] as const;
export type Action = (typeof ACTIONS)[number];

export const REASONS = [
  'ok',
  'invalid_email',
  'missing_field',
  'bad_date',
  'ends_before_start',
  'role_conflict_in_file',
  'stale_source',
  'duplicate_in_file',
] as const;
export type Reason = (typeof REASONS)[number];

export interface Summary {
  total: number;
  actions: Record<Action, number>;
  reasons: Record<Reason, number>;
  removals: number;
}

export interface Removal {
  email: string;
  course_code: string;
  role: string;
}

export interface PreviewResult {
  id: string;
  status: 'previewed';
  token: string;
  summary: Summary;
  removals: Removal[];
}

export interface ApplyResult {
  id: string;
  status: 'applied';
  summary: Summary;
  removals: Removal[];
}

export interface PreviewRow {
  line: number;
  action: Action;
  reason: Reason;
  detail: string;
  raw: Record<string, string>;
}

export interface RowPage {
  rows: PreviewRow[];
  total: number;
  page: number;
  per_page: number;
}

export interface RowQuery {
  action?: Action | undefined;
  reason?: Reason | undefined;
  page: number;
  perPage: number;
}

/** What the UI needs from the API. Components depend on this interface, not on fetch (dependency inversion). */
export interface ApiClient {
  preview(file: File): Promise<PreviewResult>;
  rows(id: string, query: RowQuery): Promise<RowPage>;
  apply(id: string, token: string): Promise<ApplyResult>;
  rejectsCsv(id: string): Promise<Blob>;
}
