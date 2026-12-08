import { defineConfig } from '@playwright/test';

// Smoke tests against a running Catlyn with the demo data; nothing is started here.
export default defineConfig({
  testDir: 'e2e',
  timeout: 60_000,
  // a request after a config write (class, layout, select options) rebuilds the dev
  // container first, and the single-process test server queues everything behind it
  expect: { timeout: 15_000 },
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: process.env.PIM_BASE_URL ?? 'http://127.0.0.1:8090',
    // the installed Chrome; `npx playwright install chromium` and PW_CHANNEL= for the bundled one
    channel: process.env.PW_CHANNEL === undefined ? 'chrome' : process.env.PW_CHANNEL || undefined,
    trace: 'retain-on-failure',
    viewport: { width: 1440, height: 900 },
  },
});
