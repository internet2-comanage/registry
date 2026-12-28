// @ts-check
const { defineConfig, devices } = require('@playwright/test');

/**
 * Playwright E2E Configuration for COmanage Registry SAML Testing.
 * Supports cross-origin SAML SSO redirects and self-signed certificates.
 */
module.exports = defineConfig({
  testDir: './tests',
  // Seven views, each with a report-only axe scan capped by E2E_A11Y_TIMEOUT_MS, under DEBUG=true.
  timeout: 180000,
  expect: {
    timeout: 15000,
  },
  fullyParallel: false,
  workers: 1,
  // Retrying a finalized identity against the same database would test duplicate enrollment.
  retries: 0,
  reporter: [
    ['list'],
    ['html', { open: 'never', outputFolder: 'playwright-report' }],
  ],
  use: {
    baseURL: process.env.COMANAGE_BASE_URL || 'https://localhost',
    ignoreHTTPSErrors: true,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },
  projects: [
    {
      name: 'smoke',
      testMatch: /saml-login\.spec\.js/,
      use: {
        ...devices['Desktop Chrome'],
        launchOptions: {
          args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--ignore-certificate-errors',
            '--allow-insecure-localhost',
          ],
        },
      },
    },
    {
      name: 'flow',
      dependencies: ['smoke'],
      testMatch: /saml-enrollment\.spec\.js/,
      use: {
        ...devices['Desktop Chrome'],
        launchOptions: {
          args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--ignore-certificate-errors',
            '--allow-insecure-localhost',
          ],
        },
      },
    },
  ],
});
