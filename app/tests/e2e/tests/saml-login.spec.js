// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');

function loadSeedData() {
  const file = path.resolve(__dirname, '../seed-data.json');
  if (!fs.existsSync(file)) {
    throw new Error('Run bootstrap-comanage.php against the isolated E2E database first.');
  }
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

test('SAML 2.0 SP-initiated login releases expected attributes to Shibboleth session', async ({ page }, testInfo) => {
  const seedData = loadSeedData();
  const baseUrl = seedData.base_url || 'https://localhost';
  const sessionUrl = `${baseUrl}/registry/Shibboleth.sso/Session`;
  const loginUrl = `${baseUrl}/registry/Shibboleth.sso/Login?target=${encodeURIComponent(sessionUrl)}`;

  console.log(`[E2E Smoke] Starting SP-initiated SSO via ${loginUrl}`);
  const response = await page.goto(loginUrl, { waitUntil: 'domcontentloaded' });
  expect(response?.ok(), `SSO initiator returned HTTP ${response?.status()}`).toBe(true);

  // Expect redirect to SimpleSAMLphp IdP login form
  await expect(page).toHaveURL(/^https:\/\/(localhost|127\.0\.0\.1):8080\/simplesaml\//);
  const username = page.locator('input[name="username"]');
  const password = page.locator('input[name="password"]');
  await expect(username).toBeVisible();
  await username.fill(seedData.test_user.username);
  await password.fill(seedData.test_user.password);

  // Submit IdP login form and follow SAML POST back to Shibboleth SP
  await Promise.all([
    page.waitForURL(sessionUrl, { timeout: 30000 }),
    page.locator('button[type="submit"], input[type="submit"]').first().click(),
  ]);

  await expect(page).toHaveURL(sessionUrl);
  const bodyText = await page.locator('body').innerText();
  await testInfo.attach('shibboleth-session', { body: bodyText, contentType: 'text/plain' });

  // Assert expected released attributes
  expect(bodyText).toContain(seedData.test_user.eppn);
  expect(bodyText).toContain(seedData.test_user.email);
  expect(bodyText).toContain(seedData.test_user.given_name);
  expect(bodyText).toContain(seedData.test_user.family_name);

  console.log(`[E2E Smoke] SAML round trip verified. Released attributes: eppn=${seedData.test_user.eppn}, mail=${seedData.test_user.email}, givenName=${seedData.test_user.given_name}, sn=${seedData.test_user.family_name}`);
});
