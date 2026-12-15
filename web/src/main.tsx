import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { ApiContext } from './api/ApiContext';
import { HttpApiClient } from './api/client';
import { ImportPage } from './features/import/ImportPage';
import './styles.css';

// Composition root for the UI: the only place that chooses the concrete API client.
const client = new HttpApiClient(import.meta.env.VITE_API_URL ?? 'http://localhost:8080');
const root = document.getElementById('root');

if (root !== null) {
  createRoot(root).render(
    <StrictMode>
      <ApiContext.Provider value={client}>
        <ImportPage />
      </ApiContext.Provider>
    </StrictMode>,
  );
}
