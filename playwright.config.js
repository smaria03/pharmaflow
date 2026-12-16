// @ts-check
// End-to-end tests. Start the app first: php -S localhost:8000 -t public
// The MedAsset stub (A3, F1/F3) is started here; config.local.php must point medasset.base_url at :8090.
const { defineConfig, devices } = require('@playwright/test');

module.exports = defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,          // tests share one database
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  // MedAsset stub for F1/F3 (tests/stub/medasset.php). Several workers, so a slow answer never blocks the next.
  webServer: {
    command: 'php -S 127.0.0.1:8090 tests/stub/medasset.php',
    env: { PHP_CLI_SERVER_WORKERS: '4' },
    url: 'http://127.0.0.1:8090/api/v1/equipment?department=ICU',
    ignoreHTTPSErrors: true,
    reuseExistingServer: true,
  },
  use: {
    baseURL: 'http://localhost:8000',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'desktop',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1280, height: 800 } },
    },
    {
      name: 'phone-360',
      use: {
        ...devices['Desktop Chrome'],
        viewport: { width: 360, height: 740 },
        isMobile: true,
        hasTouch: true,
        deviceScaleFactor: 2,
      },
    },
    // Safari's engine: native form controls render differently there (UX review #31)
    {
      name: 'webkit-desktop',
      use: { ...devices['Desktop Safari'], viewport: { width: 1280, height: 800 } },
    },
    {
      name: 'webkit-phone-360',
      use: {
        ...devices['Desktop Safari'],
        viewport: { width: 360, height: 740 },
        isMobile: true,
        hasTouch: true,
        deviceScaleFactor: 2,
      },
    },
  ],
});
