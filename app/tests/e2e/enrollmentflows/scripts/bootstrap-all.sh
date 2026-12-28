#!/usr/bin/env bash
set -euxo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo ">>> [1/5] Generating Certificates..."
bash "${SCRIPT_DIR}/generate-certs.sh"

echo ">>> [2/5] Bootstrapping SimpleSAMLphp IdP..."
bash "${SCRIPT_DIR}/bootstrap-idp.sh"

echo ">>> [3/5] Bootstrapping Shibboleth SP..."
bash "${SCRIPT_DIR}/bootstrap-shibboleth.sh"

echo ">>> [4/5] Bootstrapping Apache..."
bash "${SCRIPT_DIR}/bootstrap-apache.sh"

echo ">>> [5/5] Bootstrapping COmanage Data (Platform Admin, CO, EnvSource, Flow)..."
php "${SCRIPT_DIR}/bootstrap-comanage.php"

echo ">>> All E2E SAML Enrollment flow components bootstrapped successfully!"
