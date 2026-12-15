import { useState } from 'react';
import { useApi } from '../../api/ApiContext';
import { ApiError } from '../../api/client';
import type { ApplyResult, PreviewResult } from '../../api/types';
import { ApplyButton } from './ApplyButton';
import { NO_FILTERS, withAction, type Filters } from './filters';
import { PreviewTable } from './PreviewTable';
import { RemovalsList } from './RemovalsList';
import { ResultPanel } from './ResultPanel';
import { SummaryBar } from './SummaryBar';
import { UploadForm } from './UploadForm';

type Stage =
  | { name: 'upload' }
  | { name: 'preview'; preview: PreviewResult }
  | { name: 'applied'; preview: PreviewResult; result: ApplyResult };

export function ImportPage() {
  const api = useApi();
  const [stage, setStage] = useState<Stage>({ name: 'upload' });
  const [filters, setFilters] = useState<Filters>(NO_FILTERS);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function run(work: () => Promise<void>) {
    setBusy(true);
    setError('');
    try {
      await work();
    } catch (e: unknown) {
      setError(e instanceof ApiError ? e.message : 'Something went wrong. Try again.');
    } finally {
      setBusy(false);
    }
  }

  const preview = (file: File) =>
    run(async () => {
      const result = await api.preview(file);
      setFilters(NO_FILTERS);
      setStage({ name: 'preview', preview: result });
    });

  const apply = (current: PreviewResult) =>
    run(async () => {
      const result = await api.apply(current.id, current.token);
      setStage({ name: 'applied', preview: current, result });
    });

  const downloadRejects = (runId: string) =>
    run(async () => {
      const blob = await api.rejectsCsv(runId);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'rejects.csv';
      link.click();
      URL.revokeObjectURL(url);
    });

  return (
    <main>
      <h1>Enrolment Sync</h1>
      {error !== '' && (
        <p className="error" role="alert">
          {error}
        </p>
      )}

      {stage.name === 'upload' && <UploadForm busy={busy} onPreview={preview} />}

      {stage.name !== 'upload' && (
        <>
          {stage.name === 'applied' ? (
            <ResultPanel result={stage.result} onReset={() => setStage({ name: 'upload' })} />
          ) : (
            <div className="actions">
              <ApplyButton summary={stage.preview.summary} busy={busy} onApply={() => apply(stage.preview)} />
              <button type="button" disabled={busy} onClick={() => setStage({ name: 'upload' })}>
                Choose another file
              </button>
            </div>
          )}
          <SummaryBar
            summary={stage.name === 'applied' ? stage.result.summary : stage.preview.summary}
            activeAction={filters.action}
            onSelect={(action) => setFilters(withAction(filters, action))}
          />
          {stage.name === 'preview' && (
            <RemovalsList count={stage.preview.summary.removals} removals={stage.preview.removals} />
          )}
          {stage.preview.summary.actions.skip + stage.preview.summary.actions.conflict > 0 && (
            <button type="button" className="link" disabled={busy} onClick={() => downloadRejects(stage.preview.id)}>
              Download rejects.csv (rows to fix in the source system)
            </button>
          )}
          <PreviewTable runId={stage.preview.id} filters={filters} onFilters={setFilters} />
        </>
      )}
    </main>
  );
}
