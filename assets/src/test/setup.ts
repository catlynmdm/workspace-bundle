import '@testing-library/jest-dom/vitest';
import { afterEach } from 'vitest';
import { cleanup } from '@testing-library/react';

// the server renders this into the page shell; modules read it when imported
const shell = document.createElement('script');
shell.id = 'catlyn-workspace-bootstrap';
shell.type = 'application/json';
shell.textContent = JSON.stringify({
  title: 'Test',
  basePath: '/app',
  apiBase: '/app/api/v1',
  language: 'en',
  passwordPolicy: { min_length: 10, uppercase: true, lowercase: true, digit: true, symbol: false },
  preferences: {},
  adminUrl: '/admin',
  csrfToken: 'test-token',
  locales: ['en', 'de'],
  uiLanguages: ['en', 'de'],
  user: { id: 1, name: 'admin', displayName: 'Admin', email: null, language: 'en', admin: true, permissions: {} },
});
document.head.appendChild(shell);

afterEach(() => cleanup());
