import { defineConfig, devices } from '@playwright/test';

/**
 * Testy E2E na buildzie produkcyjnym z atrapą API (e2e/mock-api.ts): nie potrzebują backendu
 * i nie zmieniają danych na produkcji. Najpierw `npm run build`, potem `npm run e2e`.
 */
export default defineConfig({
  testDir: './e2e',
  fullyParallel: true,
  forbidOnly: !!process.env['CI'],
  retries: process.env['CI'] ? 1 : 0,
  reporter: process.env['CI'] ? [['github'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL: 'http://localhost:4300',
    locale: 'pl-PL',
    timezoneId: 'Europe/Warsaw',
    trace: 'off',
  },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
    { name: 'mobile', use: { ...devices['Pixel 7'] } },
  ],
  webServer: {
    command: 'node e2e/serve.mjs',
    url: 'http://localhost:4300',
    reuseExistingServer: !process.env['CI'],
  },
});
