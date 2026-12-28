# SAML enrollment E2E

Run `.github/workflows/registry-e2e-ci.yml` on a disposable GitHub Actions runner.
The setup scripts install system configuration and require both `CI=true` and
`COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1`. Do not enable these flags on an existing
development server. The local development database configuration is not part of
the E2E setup.

The workflow uses PostgreSQL (`registry_test`), Cirrus SimpleSAMLphp 2.3.7,
Apache/Shibboleth, and Mailpit. PHP seeds all Registry configuration, including
the SMTP server, and emits the attribute field IDs consumed by Playwright.
Mailinator addresses remain test attributes; mail is captured locally, not sent
to the public service.

Playwright requires IdP authentication, attribute collection, email verification,
EnvSource dispatch, and petition completion. Read-only PHP helpers verify the
finalized petition, all four step results, the SAML identifier/name, verified
email, and `example.vo` membership. Accessibility findings remain warnings.
Retries are disabled because repeating this stateful flow requires a fresh
database. GitHub Actions destroys its service containers after the job.

Safe checks without starting services or accessing a database:

```sh
cd app/tests/e2e
npm ci
node --test checks/configuration.test.js
npx playwright test --list
```

On failure, inspect the uploaded document responses, final HTML, Playwright
trace, and Apache/Shibboleth/IdP/application logs. Preflight requires a genuine
IdP redirect and rejects HTTP error pages instead of treating them as healthy.