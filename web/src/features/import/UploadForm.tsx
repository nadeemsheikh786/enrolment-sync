import { useState, type FormEvent } from 'react';

interface Props {
  busy: boolean;
  onPreview: (file: File) => void;
}

export function UploadForm({ busy, onPreview }: Props) {
  const [file, setFile] = useState<File | null>(null);

  function submit(event: FormEvent) {
    event.preventDefault();
    if (file !== null) onPreview(file);
  }

  return (
    <form className="card upload" onSubmit={submit}>
      <label htmlFor="file">1. Choose the SIS export (.csv)</label>
      <input
        id="file"
        type="file"
        accept=".csv,text/csv"
        onChange={(event) => setFile(event.target.files?.[0] ?? null)}
        disabled={busy}
      />
      <button type="submit" disabled={busy || file === null}>
        {busy ? 'Checking…' : 'Preview changes'}
      </button>
      <p className="hint">Preview writes nothing. You review the changes, then apply them.</p>
    </form>
  );
}
