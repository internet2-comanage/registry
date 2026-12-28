// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { assertWcagCompliance } = require('../utils/accessibility');

function loadSeedData() {
  const file = path.resolve(__dirname, '../seed-data.json');
  if (!fs.existsSync(file)) {
    throw new Error('Run bootstrap-comanage.php against the isolated E2E database first.');
  }
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function fetchVerificationCode(petitionId) {
  return execFileSync('php', [
    path.resolve(__dirname, '../enrollmentflows/scripts/get-verification-code.php'),
    String(petitionId),
  ], { encoding: 'utf8', timeout: 15000 }).trim();
}

// Page reads used only for diagnostics must never hang on a busy page.
function withTimeout(promise, ms = 5000) {
  let timer;
  return Promise.race([
    promise.catch(() => null),
    new Promise((resolve) => { timer = setTimeout(() => resolve(null), ms); }),
  ]).finally(() => clearTimeout(timer));
}

function slug(viewName) {
  return viewName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

// Prints the title of every document the browser renders, so the CI log shows which views were visited.
function logVisitedViews(page, documents) {
  let count = 0;
  page.on('domcontentloaded', async () => {
    const index = ++count;
    const url = page.url();
    const title = ((await withTimeout(page.title(), 2000)) ?? '').trim() || '(no title)';
    const status = documents.filter((doc) => doc.url === url).pop()?.status ?? '?';
    console.log(`[E2E] View ${index}: "${title}" (HTTP ${status}) ${url}`);
  });
}

async function requireView(page, urlPattern, viewName) {
  try {
    await expect(page).toHaveURL(urlPattern);
  } catch (error) {
    const body = await page.locator('body').innerText();
    throw new Error(`${viewName} was not reached. URL: ${page.url()}\n${body.slice(0, 4000)}\n${error.message}`);
  }
  // Snapshot the view before anything else can consume the test budget.
  const html = await withTimeout(page.content());
  if (html !== null) {
    await test.info().attach(`view-${slug(viewName)}`, { body: html, contentType: 'text/html' });
  }
  await assertWcagCompliance(page, viewName);
}

// Waits for a named form control; on failure reports the controls the view actually rendered.
async function requireControl(page, name, viewName) {
  const control = page.locator(`[name="${name}"]`);
  try {
    await expect(control).toBeVisible();
  } catch (error) {
    const rendered = await withTimeout(page.evaluate(() => ({
      controls: [...document.querySelectorAll('input, select, textarea, button')]
        .map((el) => `${el.tagName.toLowerCase()}[name=${el.getAttribute('name')}][type=${el.getAttribute('type')}]`),
      text: document.body ? document.body.innerText.slice(0, 3000) : '',
    })));
    const detail = rendered === null
      ? 'The page did not respond to script evaluation (main thread busy or page closed).'
      : `Rendered controls:\n  ${rendered.controls.join('\n  ') || '(none)'}\nPage text:\n${rendered.text}`;
    throw new Error(`${viewName}: control [name="${name}"] not visible at ${page.url()}\n${detail}\n${error.message}`);
  }
  return control;
}

async function submitForm(page, form) {
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
    form.locator('button[type="submit"], input[type="submit"]').first().click(),
  ]);
}

test('completes SAML authentication and all seeded enrollment steps', async ({ page }, testInfo) => {
  const seedData = loadSeedData();
  const documents = [];
  page.on('response', (response) => {
    if (response.request().isNavigationRequest() && response.frame() === page.mainFrame()) {
      documents.push({ url: response.url(), status: response.status() });
    }
  });
  logVisitedViews(page, documents);

  let petitionId = null;

  try {
    await test.step('Start enrollment and authenticate at SimpleSAMLphp IdP', async () => {
      const response = await page.goto(seedData.full_start_url, { waitUntil: 'domcontentloaded' });
      expect(response?.ok(), `Enrollment navigation returned HTTP ${response?.status()} at ${page.url()}`).toBe(true);
      await requireView(page, /^https:\/\/(localhost|127\.0\.0\.1):8080\/simplesaml\//, 'SimpleSAMLphp login');
      const username = page.locator('input[name="username"]');
      await expect(username).toBeVisible();
      await username.fill(seedData.test_user.username);
      await page.locator('input[name="password"]').fill(seedData.test_user.password);
      await submitForm(page, page.locator('form').filter({ has: username }));
    });

    await test.step('Collect enrollment attributes (AttributeCollector)', async () => {
      // IdentifierCollector runs automatically; its result is checked by PHP below.
      await requireView(page, /\/core-enroller\/attribute-collectors\/dispatch\//, 'Attribute collector');
      petitionId = new URL(page.url()).searchParams.get('petition_id');
      expect(petitionId, 'Collector URL must identify the current petition').toMatch(/^\d+$/);
      const fields = seedData.attribute_fields;
      const email = await requireControl(page, fields.emailAddress, 'Attribute collector');
      await email.fill(seedData.test_user.email);
      const cou = await requireControl(page, fields.cou_id, 'Attribute collector');
      await cou.selectOption(String(seedData.cou_id));
      await submitForm(page, page.locator('form').filter({ has: email }));
    });

    await test.step('View email verification address list and select verify', async () => {
      await requireView(page, /\/core-enroller\/email-verifiers\/dispatch\//, 'Email verification address list');
      const addressRow = page.locator('#verifications-table tr').filter({ hasText: seedData.test_user.email });
      const verifyLink = addressRow.locator('a[href*="op=verify"]');
      await expect(verifyLink).toBeVisible();
      await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
        verifyLink.click(),
      ]);
    });

    await test.step('Enter and submit verification code', async () => {
      const codeInput = page.locator('input[name="code"]');
      await expect(codeInput).toBeVisible();
      const html = await withTimeout(page.content());
      if (html !== null) {
        await testInfo.attach('view-verification-code-entry', { body: html, contentType: 'text/html' });
      }
      await assertWcagCompliance(page, 'Verification code entry');
      const verificationCode = fetchVerificationCode(petitionId);
      expect(verificationCode).toMatch(/^[A-Za-z0-9]{8}$/);
      await codeInput.fill(verificationCode);
      await submitForm(page, page.locator('form').filter({ has: codeInput }));
    });

    await test.step('Confirm verified email address list and finish verification', async () => {
      const finish = page.locator('input[name="op"][value="finish"]');
      await expect(finish).toHaveCount(1);
      const html = await withTimeout(page.content());
      if (html !== null) {
        await testInfo.attach('view-verified-email-address-list', { body: html, contentType: 'text/html' });
      }
      await assertWcagCompliance(page, 'Verified email address list');
      await submitForm(page, page.locator('form').filter({ has: finish }));
    });

    await test.step('Process EnvSource redirect and reach petition completion view', async () => {
      // EnvSource and finalization are automatic redirects in this seeded flow.
      await requireView(page, new RegExp(`/registry/${seedData.co_id}/pages/petition-complete(?:[?#]|$)`), 'Enrollment completion');
      expect(documents.some(({ url }) => url.includes('/env-source/env-source-collectors/dispatch/')),
        'The browser must pass through EnvSource').toBe(true);
      expect(documents.filter(({ status }) => status >= 400), 'No enrollment document may return an HTTP error').toEqual([]);
    });

    await test.step('Optionally verify delivery in Mailpit', async () => {
      const mailpitHost = process.env.MAILPIT_API_HOST || 'localhost';
      try {
        const res = await fetch(`http://${mailpitHost}:8025/api/v1/messages`);
        if (res.ok) {
          const data = await res.json();
          await testInfo.attach('mailpit-messages', { body: JSON.stringify(data, null, 2), contentType: 'application/json' });
          const delivered = data.messages?.some((msg) =>
            msg.To?.some((to) => to.Address === seedData.test_user.email));
          if (delivered) {
            console.log(`[E2E] Verification email delivery confirmed in Mailpit for ${seedData.test_user.email}`);
          }
        }
      } catch {
        // Mailpit API optional outside CI/containerized service
      }
    });

    await test.step('Validate finalized enrollment state via backend check', async () => {
      const result = execFileSync('php', [
        path.resolve(__dirname, '../enrollmentflows/scripts/check-enrollment.php'),
        String(petitionId),
      ], { encoding: 'utf8', timeout: 15000 });
      await testInfo.attach('enrollment-state', { body: result, contentType: 'application/json' });
      console.log(`[E2E] Petition ${petitionId} finalized; all four steps and provisioned identity verified.`);
    });
  } finally {
    await testInfo.attach('document-responses', {
      body: JSON.stringify(documents, null, 2), contentType: 'application/json',
    });
    // After a test timeout the page is already closed; keep the original error visible.
    const lastPage = await withTimeout(page.content());
    if (lastPage !== null) {
      await testInfo.attach('last-page', { body: lastPage, contentType: 'text/html' });
    }
  }
});
