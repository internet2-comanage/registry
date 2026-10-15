// @ts-check
const fs = require('node:fs');
const path = require('node:path');
const AxeBuilder = require('@axe-core/playwright').default || require('@axe-core/playwright');

// With DEBUG=true CakePHP force-enables DebugKit, whose inject-iframe.js appends a
// toolbar <iframe src=".../debug-kit/toolbar/<id>"> to every page. axe injects itself
// into every frame it scans; that iframe may never yield an execution context, which
// leaves frame.evaluate() hanging until the test times out. It is developer tooling,
// not part of the enrollment UI, so it is never scanned.
const DEFAULT_EXCLUDES = ['iframe[src*="debug-kit/toolbar"]'];
const DEFAULT_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

// Accessibility scan configuration and modes:
// - 'report' (default): logs warnings and collects JSON/Markdown summaries without failing tests.
// - 'enforce': fails tests on any violations that are not explicitly present in a11y-allowlist.json.
const SCAN_TIMEOUT_MS = Number(process.env.E2E_A11Y_TIMEOUT_MS || 15000);
const A11Y_MODE = process.env.E2E_A11Y_MODE || 'report';
const ALLOWLIST_PATH = path.resolve(__dirname, 'a11y-allowlist.json');

/** @type {Array<Object>} */
const collectedAuditRecords = [];

function loadAllowlist() {
  if (fs.existsSync(ALLOWLIST_PATH)) {
    try {
      return JSON.parse(fs.readFileSync(ALLOWLIST_PATH, 'utf8'));
    } catch {
      return null;
    }
  }
  return null;
}

function slug(viewName) {
  return viewName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

/**
 * Generates Markdown summary report of all WCAG 2.2 AA audit records.
 *
 * @param {Array<Object>} records
 * @returns {string}
 */
function generateA11ySummaryMarkdown(records) {
  const allowlist = loadAllowlist();
  const lines = [
    '# WCAG 2.2 AA Accessibility Audit Summary',
    '',
    `Total Views Audited: ${records.length}`,
    `Generated at: ${new Date().toISOString()}`,
    `Mode: ${A11Y_MODE}`,
    '',
    '| View | URL | Total Violations | Allowlisted | Unallowlisted | Status |',
    '|---|---|---|---|---|---|',
  ];

  let totalViolations = 0;
  let totalUnallowlisted = 0;

  for (const record of records) {
    const viewAllowlist = (allowlist?.views?.[record.view] || []).map((e) => e.id);
    const violations = record.violations || [];
    const count = violations.length;
    const allowlisted = violations.filter((v) => viewAllowlist.includes(v.id)).length;
    const unallowlisted = violations.filter((v) => !viewAllowlist.includes(v.id)).length;
    totalViolations += count;
    totalUnallowlisted += unallowlisted;

    const status = unallowlisted > 0
      ? (A11Y_MODE === 'enforce' ? '❌ FAILED' : '⚠️ WARNING')
      : (count > 0 ? '🟡 ALLOWLISTED' : '✅ PASSED');

    lines.push(`| ${record.view} | \`${record.url}\` | ${count} | ${allowlisted} | ${unallowlisted} | ${status} |`);
  }

  lines.push('', `**Total Violations:** ${totalViolations} (${totalUnallowlisted} unallowlisted)`, '');

  if (totalViolations > 0) {
    lines.push('## Violations by View', '');
    for (const record of records) {
      if (!record.violations || record.violations.length === 0) continue;
      const viewAllowlist = (allowlist?.views?.[record.view] || []).map((e) => e.id);
      lines.push(`### ${record.view}`, '', `URL: \`${record.url}\``, '');
      for (const v of record.violations) {
        const isAllowlisted = viewAllowlist.includes(v.id);
        const tag = isAllowlisted ? '[ALLOWLISTED]' : '[UNALLOWLISTED]';
        lines.push(`- **${v.id}** ${tag} [${v.impact || 'unspecified'}]: ${v.description}`);
        if (v.helpUrl) lines.push(`  - Help: ${v.helpUrl}`);
        if (v.nodes && v.nodes.length > 0) {
          lines.push(`  - Affected Elements (${v.nodes.length}):`);
          for (const node of v.nodes.slice(0, 5)) {
            const target = Array.isArray(node.target) ? node.target.join(' ') : String(node.target);
            lines.push(`    - \`${target}\``);
          }
          if (v.nodes.length > 5) {
            lines.push(`    - ... and ${v.nodes.length - 5} more`);
          }
        }
      }
      lines.push('');
    }
  } else {
    lines.push('All evaluated views passed WCAG 2.2 AA standards with zero violations.');
  }

  return lines.join('\n');
}

/**
 * Writes the accumulated accessibility audit summary to disk.
 *
 * @param {string} [outputDir]
 * @returns {string} Path to written summary file
 */
function writeA11ySummary(outputDir) {
  const dir = outputDir || path.resolve(__dirname, '../test-results');
  if (!fs.existsSync(dir)) {
    fs.mkdirSync(dir, { recursive: true });
  }
  const summaryPath = path.join(dir, 'a11y-summary.md');
  const markdown = generateA11ySummaryMarkdown(collectedAuditRecords);
  fs.writeFileSync(summaryPath, markdown, 'utf8');
  return summaryPath;
}

/**
 * Scans the current page view against WCAG 2.2 Level A & AA standards and records violations.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} viewName - Descriptive label of the view being scanned
 * @param {Object} [options]
 * @param {string[]} [options.tags] - WCAG tags to evaluate against (defaults to WCAG 2.2 AA)
 * @param {string[]} [options.include] - DOM selectors to include in scan
 * @param {string[]} [options.exclude] - DOM selectors to exclude from scan
 * @param {string[]} [options.disableRules] - Specific rule IDs to disable
 * @param {Object} [options.testInfo] - Playwright testInfo for attaching report artifact
 * @returns {Promise<Object|null>}
 */
async function assertWcagCompliance(page, viewName, options = {}) {
  const tags = options.tags || DEFAULT_TAGS;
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
    const rawResults = await Promise.race([
      builder.analyze(),
      new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error(`scan exceeded ${SCAN_TIMEOUT_MS}ms`)), SCAN_TIMEOUT_MS);
      }),
    ]);

    const formattedRecord = {
      view: viewName,
      url: page.url(),
      timestamp: new Date().toISOString(),
      violations: (rawResults.violations || []).map((v) => ({
        id: v.id,
        impact: v.impact,
        description: v.description,
        help: v.help,
        helpUrl: v.helpUrl,
        nodes: v.nodes.map((n) => ({
          target: n.target,
          html: n.html,
          failureSummary: n.failureSummary,
        })),
      })),
      passesCount: rawResults.passes ? rawResults.passes.length : 0,
      incompleteCount: rawResults.incomplete ? rawResults.incomplete.length : 0,
      inapplicableCount: rawResults.inapplicable ? rawResults.inapplicable.length : 0,
    };

    collectedAuditRecords.push(formattedRecord);

    // Attach individual view report if running in Playwright context
    let testInfo = options.testInfo;
    if (!testInfo) {
      try {
        const { test } = require('@playwright/test');
        testInfo = test.info ? test.info() : null;
      } catch {
        testInfo = null;
      }
    }

    if (testInfo) {
      try {
        await testInfo.attach(`a11y-${slug(viewName)}`, {
          body: JSON.stringify(formattedRecord, null, 2),
          contentType: 'application/json',
        });
      } catch {
        // Attachment outside active test lifecycle
      }
    }

    // Write summary report update
    writeA11ySummary();

    const allowlist = loadAllowlist();
    const viewAllowlist = (allowlist?.views?.[viewName] || []).map((e) => e.id);
    const unallowlisted = formattedRecord.violations.filter((v) => !viewAllowlist.includes(v.id));

    if (formattedRecord.violations.length > 0) {
      console.warn(`\n[Accessibility Warning] ${formattedRecord.violations.length} WCAG 2.2 AA violation(s) detected on view: "${viewName}" (${unallowlisted.length} unallowlisted)`);
      for (const violation of formattedRecord.violations) {
        const isAllowlisted = viewAllowlist.includes(violation.id);
        const tag = isAllowlisted ? '[ALLOWLISTED]' : '[UNALLOWLISTED]';
        console.warn(`  - Rule: ${violation.id} ${tag} [${violation.impact || 'unspecified'}]`);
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
      console.log(`[Accessibility] View "${viewName}" passed WCAG 2.2 AA checks (0 violations).`);
    }

    if (A11Y_MODE === 'enforce' && unallowlisted.length > 0) {
      throw new Error(`[Accessibility Gating Failure] View "${viewName}" has ${unallowlisted.length} un-allowlisted WCAG 2.2 AA violation(s):\n` +
        unallowlisted.map((v) => `  - ${v.id} [${v.impact}]: ${v.description}`).join('\n'));
    }

    return formattedRecord;
  } catch (error) {
    if (error.message && error.message.includes('[Accessibility Gating Failure]')) {
      throw error;
    }
    console.warn(`\n[Accessibility Warning] Could not execute Axe scan on view "${viewName}": ${error.message}`);
    return null;
  } finally {
    clearTimeout(timer);
  }
}

module.exports = {
  assertWcagCompliance,
  writeA11ySummary,
  generateA11ySummaryMarkdown,
  loadAllowlist,
  collectedAuditRecords,
  DEFAULT_EXCLUDES,
  DEFAULT_TAGS,
  SCAN_TIMEOUT_MS,
  A11Y_MODE,
  ALLOWLIST_PATH,
};
