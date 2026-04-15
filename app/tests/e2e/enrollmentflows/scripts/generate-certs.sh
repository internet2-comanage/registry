#!/usr/bin/env bash
set -euxo pipefail

if [[ "${COMANAGE_E2E_ALLOW_SYSTEM_SETUP:-}" != "1" || "${CI:-}" != "true" ]]; then
    echo "ERROR: Certificate setup requires COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1 and CI=true." >&2
    exit 1
fi

umask 077
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"

CERT_DIR="${BASE_DIR}/certs"
mkdir -p "${CERT_DIR}"

# 1. Generate SAML IdP certificate & private key (for SimpleSAMLphp)
if [ ! -f "${CERT_DIR}/server.crt" ] || [ ! -f "${CERT_DIR}/server.pem" ]; then
    echo "Generating SimpleSAMLphp IdP certificate..."
    openssl req -x509 -newkey rsa:2048 \
        -keyout "${CERT_DIR}/server.pem" \
        -out "${CERT_DIR}/server.crt" \
        -days 365 -nodes \
        -subj "/C=US/ST=State/L=City/O=Test/CN=saml-idp"
    chmod 644 "${CERT_DIR}/server.crt"
    chmod 600 "${CERT_DIR}/server.pem"
fi

# 2. Generate Shibboleth SP certificate & private key
if [ ! -f "${CERT_DIR}/sp-crt.pem" ] || [ ! -f "${CERT_DIR}/sp-key.pem" ]; then
    echo "Generating Shibboleth SP certificate..."
    openssl req -x509 -newkey rsa:2048 \
        -keyout "${CERT_DIR}/sp-key.pem" \
        -out "${CERT_DIR}/sp-crt.pem" \
        -days 365 -nodes \
        -subj "/C=US/ST=State/L=City/O=Test/CN=localhost" \
        -addext "subjectAltName=DNS:localhost,IP:127.0.0.1"
    chmod 644 "${CERT_DIR}/sp-crt.pem"
    chmod 600 "${CERT_DIR}/sp-key.pem"
fi

echo "Certificates generated successfully in ${CERT_DIR}."
