// @ts-check
const AxeBuilder = require('@axe-core/playwright').default || require('@axe-core/playwright');

// With DEBUG=true CakePHP force-enables DebugKit, whose inject-iframe.js appends a
// toolbar <iframe src=".../debug-kit/toolbar/<id>"> to every page. axe injects itself
// into every frame it scans; that iframe may never yield an execution context, which
// leaves frame.evaluate() hanging until the test times out. It is developer tooling,
// not part of the enrollment UI, so it is never scanned.
const DEFAULT_EXCLUDES = ['iframe[src*="debug-kit/toolbar"]'];

// Accessibility is report-only: a scan must never consume the functional test budget.
const SCAN_TIMEOUT_MS = Number(process.env.E2E_A11Y_TIMEOUT_MS || 15000);

/**
 * Scans the current page view against WCAG 2.1 Level A & AA standards and prints violations as warnings.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} viewName - Descriptive label of the view being scanned
 * @param {Object} [options]
 * @param {string[]} [options.tags] - WCAG tags to evaluate against (defaults to WCAG 2.0 / 2.1 Level A and AA)
 * @param {string[]} [options.include] - DOM selectors to include in scan
 * @param {string[]} [options.exclude] - DOM selectors to exclude from scan
 * @param {string[]} [options.disableRules] - Specific rule IDs to disable
 * @returns {Promise<import('axe-core').AxeResults|null>}
 */
async function assertWcagCompliance(page, viewName, options = {}) {
  const tags = options.tags || ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
  const disableRules = options.disableRules || [];

  let builder = new AxeBuilder({ page }).withTags(tags);

  if (options.include && options.include.length > 0) {
    for (const selector of options.include) {
      builder = builder.include(selector);
    }
  }

  for (const selector of [...DEFAULT_EXCLUDES, ...(options.exclude || [])]) {
    builder = builder.exclude(selector);
  }

  if (disableRules && disableRules.length > 0) {
    builder = builder.disableRules(disableRules);
  }

  let timer;
  try {
    const results = await Promise.race([
      builder.analyze(),
      new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error(`scan exceeded ${SCAN_TIMEOUT_MS}ms`)), SCAN_TIMEOUT_MS);
      }),
    ]);

    if (results.violations && results.violations.length > 0) {
      console.warn(`\n[Accessibility Warning] ${results.violations.length} WCAG 2.1 violation(s) detected on view: "${viewName}"`);
      for (const violation of results.violations) {
        console.warn(`  - Rule: ${violation.id} [${violation.impact || 'unspecified'}]`);
        console.warn(`    Description: ${violation.description}`);
        console.warn(`    Help URL: ${violation.helpUrl}`);
        console.warn(`    Affected nodes: ${violation.nodes.length}`);
        violation.nodes.forEach((node) => {
          console.warn(`      * Target: ${node.target.join(' ')}`);
          if (node.failureSummary) {
            console.warn(`        Summary: ${node.failureSummary.replace(/\n\s*/g, ' ')}`);
          }
        });
      }
    } else {
      console.log(`[Accessibility] View "${viewName}" passed WCAG 2.1 checks (0 violations).`);
    }

    return results;
  } catch (error) {
    console.warn(`\n[Accessibility Warning] Could not execute Axe scan on view "${viewName}": ${error.message}`);
    return null;
  } finally {
    clearTimeout(timer);
  }
}

module.exports = {
  assertWcagCompliance,
  DEFAULT_EXCLUDES,
};
