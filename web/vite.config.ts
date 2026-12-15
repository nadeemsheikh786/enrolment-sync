/// <reference types="vitest/config" />
import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_');
  const apiUrl = env.VITE_API_URL || 'http://localhost:8080';
  // Content Security Policy for the served UI: only our own scripts and styles, API calls only to the API.
  const csp = [
    "default-src 'self'",
    `connect-src 'self' ${apiUrl}`,
    "img-src 'self' data:",
    "style-src 'self'",
    "script-src 'self'",
    "frame-ancestors 'none'",
    "base-uri 'none'",
    "form-action 'none'",
  ].join('; ');
  const headers = {
    'Content-Security-Policy': csp,
    'X-Content-Type-Options': 'nosniff',
    'Referrer-Policy': 'no-referrer',
    'X-Frame-Options': 'DENY',
  };

  return {
    plugins: [react()],
    preview: { host: '0.0.0.0', port: 5173, strictPort: true, headers },
    server: { host: '0.0.0.0', port: 5173, strictPort: true },
    test: { environment: 'jsdom', globals: false },
  };
});
