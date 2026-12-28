#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
E2E_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
mkdir -p "${E2E_DIR}/diagnostics"
test -S /var/run/shibboleth/shibd.sock

# A reachable error page is not a healthy SP: require a redirect to the actual IdP.
curl -k -sS --max-time 15 -D "${E2E_DIR}/diagnostics/login-headers.txt" \
    -o "${E2E_DIR}/diagnostics/login-body.html" \
    https://localhost/registry/auth/login/login.php
php -r '
    $headers = file_get_contents($argv[1]);
    if (!preg_match("~^HTTP/\\S+ 302~m", $headers)
        || !preg_match("~^Location: https://(?:localhost|127\\.0\\.0\\.1):8080/simplesaml/~mi", $headers)) {
        fwrite(STDERR, "Shibboleth did not redirect to the configured IdP:\n" . $headers . file_get_contents($argv[2]));
        exit(1);
    }
' "${E2E_DIR}/diagnostics/login-headers.txt" "${E2E_DIR}/diagnostics/login-body.html"

# The IdP must accept the AuthnRequest, not only serve metadata. A bad secret
# salt or disabled auth source only surfaces here, as a 500 "Configuration error".
IDP_SSO_URL="$(grep -i '^Location:' "${E2E_DIR}/diagnostics/login-headers.txt" | head -1 | sed 's/^[Ll]ocation: *//' | tr -d '\r')"
IDP_CODE="$(curl -k -sS --max-time 15 -D "${E2E_DIR}/diagnostics/idp-sso-headers.txt" \
    -o "${E2E_DIR}/diagnostics/idp-sso-body.html" -w '%{http_code}' "${IDP_SSO_URL}")"
if [ "${IDP_CODE}" -ge 400 ]; then
    echo "SimpleSAMLphp rejected the SP AuthnRequest with HTTP ${IDP_CODE}:" >&2
    sed -e 's/<[^>]*>//g' "${E2E_DIR}/diagnostics/idp-sso-body.html" | grep -v '^[[:space:]]*$' | head -40 >&2
    docker logs --tail 50 saml-idp >&2 || true
    exit 1
fi

curl -k -fsS --max-time 15 https://localhost:8080/simplesaml/saml2/idp/metadata.php > /dev/null
curl -fsS --max-time 15 "http://${COMANAGE_REGISTRY_DATABASE_HOST_TEST:?}:8025/api/v1/messages" > /dev/null

# Require the PHP web application to initiate login, not return a 404/500 or raw text.
START_URL="$(php -r '$seed=json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR); echo $seed["full_start_url"];' "${E2E_DIR}/seed-data.json")"
HTTP_CODE="$(curl -k -sS --max-time 15 -D "${E2E_DIR}/diagnostics/start-headers.txt" \
    -o "${E2E_DIR}/diagnostics/start-body.html" -w '%{http_code}' "${START_URL}")"
if grep -q 'class="cake-error"' "${E2E_DIR}/diagnostics/start-body.html"; then
    # With DEBUG=true any PHP warning is echoed before headers, which drops the redirect.
    echo "Enrollment start emitted a CakePHP warning before its redirect (HTTP ${HTTP_CODE}):" >&2
    grep -o '</a>: [^[]*' "${E2E_DIR}/diagnostics/start-body.html" | sed 's|^</a>: ||' | sort -u >&2
    if grep -q 'Permission denied' "${E2E_DIR}/diagnostics/start-body.html"; then
        echo "Hint: app/tmp or local/logs is not writable by www-data; run fix-runtime-permissions.sh after any CLI step." >&2
    fi
    exit 1
fi
if [ "${HTTP_CODE}" != "302" ]; then
    printf 'Enrollment start returned HTTP %s instead of an authentication redirect.\n' "${HTTP_CODE}" >&2
    head -c 4000 "${E2E_DIR}/diagnostics/start-body.html" >&2
    exit 1
fi
if ! grep -qiE '^Location: [^[:space:]]*/registry/traffic/' "${E2E_DIR}/diagnostics/start-headers.txt"; then
    echo "Enrollment start redirected somewhere other than the CakePHP login route:" >&2
    cat "${E2E_DIR}/diagnostics/start-headers.txt" >&2
    exit 1
fi