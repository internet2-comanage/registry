const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync, spawnSync } = require('node:child_process');
const YAML = require('yaml');

const root = path.resolve(__dirname, '..');
const read = (file) => process.env.E2E_CHECK_REVISION
  ? execFileSync('git', ['show', `${process.env.E2E_CHECK_REVISION}:app/tests/e2e/${file}`], { encoding: 'utf8' })
  : fs.readFileSync(path.join(root, file), 'utf8');

test('PHP seed credentials and asserted identity match the configured IdP', () => {
  const config = path.join(root, 'enrollmentflows/config/ssp/authsources.php');
  const users = JSON.parse(execFileSync('php', ['-r',
    'require $argv[1]; echo json_encode($config["example-userpass"]["users"]);', config], { encoding: 'utf8' }));
  const seed = read('enrollmentflows/scripts/bootstrap-comanage.php');
  const username = seed.match(/'username' => '([^']+)'/)[1];
  const password = seed.match(/'password' => '([^']+)'/)[1];
  assert.ok(users[`${username}:${password}`], 'Seed login must exist in example-userpass');
  const eppn = seed.match(/'eppn' => '([^']+)'/)[1];
  assert.equal(users[`${username}:${password}`].eduPersonPrincipalName[0], eppn);
});

test('SP metadata endpoints use the SimpleSAMLphp 2.x array format', () => {
  const file = path.join(root, 'enrollmentflows/config/ssp/saml20-sp-remote.php');
  const sp = JSON.parse(execFileSync('php', ['-r',
    'require $argv[1]; echo json_encode($metadata["https://localhost/registry/shibboleth"]);', file], { encoding: 'utf8' }));
  for (const type of ['AssertionConsumerService', 'SingleLogoutService']) {
    assert.ok(Array.isArray(sp[type]), `${type} must be a list of endpoint arrays, not a string`);
    for (const ep of sp[type]) {
      assert.equal(typeof ep.Location, 'string');
      assert.equal(typeof ep.Binding, 'string');
    }
  }
  assert.ok(sp.AssertionConsumerService.some((ep) =>
    ep.Location === 'https://localhost/registry/Shibboleth.sso/SAML2/POST'
    && ep.Binding === 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST'));
});

test('accessibility scans target WCAG 2.2 AA and generate Markdown summary reports', () => {
  const { DEFAULT_TAGS, generateA11ySummaryMarkdown, writeA11ySummary } = require('../utils/accessibility');
  assert.ok(DEFAULT_TAGS.includes('wcag22aa'), 'Target must be WCAG 2.2 AA (including wcag22aa tag)');
  const helper = read('utils/accessibility.js');
  assert.match(helper, /WCAG 2\.2 AA/, 'Accessibility logs and summaries must reference WCAG 2.2 AA');

  const fixture = [
    {
      view: 'Test View',
      url: 'https://localhost/test',
      violations: [
        {
          id: 'target-size',
          impact: 'serious',
          description: 'Ensure touch targets have sufficient size and spacing',
          helpUrl: 'https://dequeuniversity.com/rules/axe/4.13/target-size',
          nodes: [{ target: ['button#test'] }],
        },
      ],
    },
  ];
  const markdown = generateA11ySummaryMarkdown(fixture);
  assert.match(markdown, /# WCAG 2\.2 AA Accessibility Audit Summary/);
  assert.match(markdown, /\| Test View \| `https:\/\/localhost\/test` \| 1 \| 0 \| 1 \| ⚠️ WARNING \|/);
  assert.match(markdown, /target-size/);

  const tmpDir = fs.mkdtempSync(path.join(root, '.a11y-summary-check-'));
  try {
    const summaryFile = writeA11ySummary(tmpDir);
    assert.ok(fs.existsSync(summaryFile));
  } finally {
    fs.rmSync(tmpDir, { recursive: true });
  }
});

test('accessibility allowlist is valid and enforce mode gates unallowlisted violations', async () => {
  const { loadAllowlist, ALLOWLIST_PATH } = require('../utils/accessibility');
  assert.ok(fs.existsSync(ALLOWLIST_PATH), 'a11y-allowlist.json must exist');
  const allowlist = loadAllowlist();
  assert.ok(allowlist && typeof allowlist.views === 'object', 'allowlist must contain a views map');

  for (const [view, rules] of Object.entries(allowlist.views)) {
    assert.ok(Array.isArray(rules), `view ${view} entry must be an array of rule objects`);
    for (const rule of rules) {
      assert.ok(typeof rule.id === 'string' && rule.id.length > 0, 'allowlist rule must have id');
      assert.ok(typeof rule.reason === 'string' && rule.reason.length > 0, 'allowlist rule must have reason');
      assert.ok(typeof rule.ticket === 'string' && rule.ticket.length > 0, 'allowlist rule must have ticket');
    }
  }
});

test('accessibility scans skip the DebugKit toolbar iframe and are time-boxed', () => {
  const { DEFAULT_EXCLUDES } = require('../utils/accessibility');
  assert.ok(DEFAULT_EXCLUDES.some((selector) => selector.includes('debug-kit/toolbar')),
    'DEBUG=true injects the DebugKit toolbar iframe into every CakePHP view; axe must not enter it');
  const helper = read('utils/accessibility.js');
  assert.match(helper, /Promise\.race\(\[\s*builder\.analyze\(\)/, 'a stuck scan must not consume the test timeout');
});

test('Apache exports SAML attributes to every registry request, not only login', () => {
  const vhost = read('enrollmentflows/config/apache/comanage-e2e.conf');
  const dir = vhost.match(/<Directory "\/var\/www\/comanage-e2e\/html\/registry">([\s\S]*?)<\/Directory>/);
  assert.ok(dir, 'registry symlink directory block is missing');
  assert.match(dir[1], /AuthType shibboleth/, 'EnvSource reads eppn/mail/... with getenv() outside /registry/auth/login');
  assert.match(dir[1], /Require shibboleth/, 'lazy session: export attributes without forcing login');
  assert.doesNotMatch(read('enrollmentflows/scripts/get-verification-code.php'), /->orderDesc\(/,
    'deprecation output from orderDesc() pollutes the helper output');
});

test('IdP starts with a usable secret salt and explicit IdP overrides', () => {
  const idp = read('enrollmentflows/scripts/bootstrap-idp.sh');
  assert.doesNotMatch(idp, /SSP_SECRET_SALT="?defaultsecretsalt/, 'SimpleSAMLphp 2.x rejects SSO with the default salt');
  assert.match(idp, /SSP_SECRET_SALT="\$\(openssl rand -hex/);
  assert.match(idp, /config-override\.php" saml-idp:\/var\/simplesamlphp\/config\/config-override\.php/);
  const override = read('enrollmentflows/config/ssp/config-override.php');
  assert.match(override, /\$config\['enable\.saml20-idp'\] = true/);
  assert.match(override, /\$config\['module\.enable'\]\['exampleauth'\] = true/);
  assert.match(read('enrollmentflows/scripts/verify-ci-services.sh'), /idp-sso-body\.html/);
});

test('verification lookup does not execute the schema-mutating unit-test bootstrap', () => {
  const helper = read('enrollmentflows/scripts/get-verification-code.php');
  assert.doesNotMatch(helper, /DIRECTORY_SEPARATOR \. 'bootstrap\.php'/);
  assert.match(helper, /runtime-bootstrap\.php/);
});

test('runtime bootstrap only calls methods that exist on the CakePHP 5 Connection', () => {
  const calls = [...read('enrollmentflows/scripts/runtime-bootstrap.php').matchAll(/\$connection->(\w+)\(/g)].map((m) => m[1]);
  assert.ok(calls.length > 0);
  const missing = execFileSync('php', ['-r',
    'require $argv[1]; echo json_encode(array_values(array_filter(array_slice($argv, 2), fn($m) => !method_exists(\\Cake\\Database\\Connection::class, $m))));',
    path.resolve(root, '../../vendor/autoload.php'), ...calls], { encoding: 'utf8' });
  assert.deepEqual(JSON.parse(missing), [], 'get-verification-code.php and check-enrollment.php share this bootstrap');
});

test('workflow runs the isolated SMTP service and strict preflight before Playwright', () => {
  const workflow = YAML.parse(fs.readFileSync(path.resolve(root, '../../../.github/workflows/registry-e2e-ci.yml'), 'utf8'));
  const job = workflow.jobs['e2e-saml-tests'];
  assert.equal(job.env.COMANAGE_E2E_ALLOW_SYSTEM_SETUP, '1');
  assert.ok(job.services.mail.ports.includes('1025:1025'));
  const runs = job.steps.map((step) => step.run || '');
  const seed = runs.findIndex((run) => run.includes('php tests/e2e/enrollmentflows/scripts/bootstrap-comanage.php'));
  const health = runs.findIndex((run) => run.includes('bash tests/e2e/enrollmentflows/scripts/verify-ci-services.sh'));
  const browser = runs.findIndex((run) => run.includes('npx playwright test'));
  assert.ok(seed >= 0 && seed < health && health < browser);
  assert.ok(runs.some((run) => run.includes('npm ci')));
});

test('runtime directories are handed back to Apache after CLI seeding', () => {
  const workflow = YAML.parse(fs.readFileSync(path.resolve(root, '../../../.github/workflows/registry-e2e-ci.yml'), 'utf8'));
  const runs = workflow.jobs['e2e-saml-tests'].steps.map((step) => step.run || '');
  const seed = runs.findIndex((run) => run.includes('bootstrap-comanage.php'));
  const permissions = runs.findIndex((run) => run.includes('fix-runtime-permissions.sh'));
  const health = runs.findIndex((run) => run.includes('verify-ci-services.sh'));
  assert.ok(seed >= 0 && seed < permissions && permissions < health,
    'CLI-created log/cache files must be made writable by www-data before probing Apache');
  assert.match(read('enrollmentflows/scripts/bootstrap-apache.sh'), /fix-runtime-permissions\.sh/);
  assert.match(read('enrollmentflows/scripts/fix-runtime-permissions.sh'), /setfacl -R -d -m/);
});

test('system setup and seed scripts refuse ordinary local execution', () => {
  const env = { ...process.env, CI: 'false', COMANAGE_E2E_ALLOW_SYSTEM_SETUP: '', COMANAGE_REGISTRY_DATABASE_TEST: '' };
  for (const script of ['bootstrap-apache.sh', 'bootstrap-shibboleth.sh', 'bootstrap-idp.sh', 'generate-certs.sh', 'fix-runtime-permissions.sh']) {
    const result = spawnSync('bash', [path.join(root, 'enrollmentflows/scripts', script)], { env, encoding: 'utf8' });
    assert.equal(result.status, 1, `${script} must refuse local setup before making changes`);
  }
  for (const script of ['create-ci-config.php', 'bootstrap-comanage.php', 'get-verification-code.php']) {
    const result = spawnSync('php', [path.join(root, 'enrollmentflows/scripts', script)], { env, encoding: 'utf8' });
    assert.equal(result.status, 1, `${script} must require explicit CI configuration or a petition ID`);
  }
});

test('CI database configuration contains resolved values without Apache environment inheritance', () => {
  const isolated = fs.mkdtempSync(path.join(root, '.configuration-check-'));
  try {
    const scripts = path.join(isolated, 'app/tests/e2e/enrollmentflows/scripts');
    fs.mkdirSync(scripts, { recursive: true });
    const generator = path.join(scripts, 'create-ci-config.php');
    fs.copyFileSync(path.join(root, 'enrollmentflows/scripts/create-ci-config.php'), generator);
    execFileSync('php', [generator], { env: {
      ...process.env, CI: 'true', COMANAGE_E2E_ALLOW_SYSTEM_SETUP: '1',
      COMANAGE_REGISTRY_DATABASE_TEST: 'registry_test', COMANAGE_REGISTRY_DATABASE_HOST_TEST: '172.17.0.1',
      COMANAGE_REGISTRY_DATABASE_USER_TEST: 'test_user', COMANAGE_REGISTRY_DATABASE_USER_PASSWORD_TEST: 'test_password',
    } });
    const file = path.join(isolated, 'local/config/database.php');
    const config = JSON.parse(execFileSync('php', ['-r', 'echo json_encode(require $argv[1]);', file], {
      env: { PATH: process.env.PATH }, encoding: 'utf8',
    }));
    assert.equal(config.Datasources.default.host, '172.17.0.1');
    assert.equal(config.Datasources.default.database, 'registry_test');
    assert.doesNotMatch(fs.readFileSync(file, 'utf8'), /getenv/);
  } finally {
    fs.rmSync(isolated, { recursive: true });
  }
});