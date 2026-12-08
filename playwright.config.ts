import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  // workers: process.env.CI ? 1 : undefined,
  workers: 1,
  reporter: [['html', { open: 'never' }]],
  timeout: 10000,
  use: {
    // ./dev.sh e2e setzt E2E_BASE_URL (Apache des E2E-Stacks), sonst die lokale Entwicklungsumgebung
    baseURL: process.env.E2E_BASE_URL ?? 'https://localhost:8444/',
    // Die Browser im Container kennen die lokale CA (mkcert) nicht
    ignoreHTTPSErrors: true,
    trace: 'on-first-retry',
    locale: 'de-DE',
    timezoneId: 'Europe/Berlin',
    screenshot: 'on',
    video: {
      mode: 'off',
      size: { width: 1600, height: 900 }
    }
  },
  // Der Installer-Test braucht eine eigene Umgebung ohne config.php (./dev.sh e2e-browser installer),
  // die Screenshots der Hilfe eigene Testdaten (./dev.sh help-screenshots)
  testIgnore: ['**/installer/**', '**/help/**'],
  projects: [
    {
      name: 'installer',
      testIgnore: [],
      testMatch: '**/installer/*.spec.ts',
      use: { ...devices['Desktop Chrome'] },
    },
    {
      // Screenshots der Hilfe als Smartphone (Chromium mit Touch); 2-fache Auflösung für scharfe Bilder
      name: 'help',
      testIgnore: [],
      testMatch: '**/help/*.spec.ts',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 390, height: 760 },
        deviceScaleFactor: 2,
        isMobile: true,
        hasTouch: true,
        screenshot: 'off',
        // Datums- und Zeitfelder im deutschen Format (richtet sich nach der Sprache des Browsers, nicht nach locale)
        launchOptions: { args: ['--lang=de-DE'], env: { ...process.env, LANGUAGE: 'de', LANG: 'de_DE.UTF-8' } },
      },
    },
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
    {
      name: 'firefox',
      use: { ...devices['Desktop Firefox'] },
    },
    // {
    //   name: 'webkit',
    //   use: { ...devices['Desktop Safari'] },
    // },
    {
      name: 'Mobile Chrome',
      use: { ...devices['Pixel 5'] },
    },
    {
      name: 'Mobile Safari',
      use: { ...devices['iPhone 12'] },
    },
  ],
});
