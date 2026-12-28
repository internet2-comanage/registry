#!/usr/bin/env bash
set -euxo pipefail

if [[ "${COMANAGE_E2E_ALLOW_SYSTEM_SETUP:-}" != "1" || "${CI:-}" != "true" ]]; then
    echo "ERROR: System setup requires COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1 and CI=true." >&2
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
SHIB_CONFIG_DIR="${BASE_DIR}/config/shibboleth"
CERT_DIR="${BASE_DIR}/certs"
METADATA_DIR="${BASE_DIR}/metadata"

# Ensure certificates and IdP metadata are available
bash "${SCRIPT_DIR}/generate-certs.sh"

if [ ! -f "${METADATA_DIR}/ssp-idp-metadata.xml" ]; then
    bash "${SCRIPT_DIR}/bootstrap-idp.sh"
fi

echo "Configuring Shibboleth SP..."
sudo mkdir -p /etc/shibboleth/cert /etc/shibboleth/metadata

# Install configuration files
sudo cp "${SHIB_CONFIG_DIR}/shibboleth2.xml" /etc/shibboleth/shibboleth2.xml
sudo cp "${SHIB_CONFIG_DIR}/attribute-map.xml" /etc/shibboleth/attribute-map.xml
sudo cp "${SHIB_CONFIG_DIR}/attribute-policy.xml" /etc/shibboleth/attribute-policy.xml
sudo cp "${CERT_DIR}/sp-crt.pem" /etc/shibboleth/cert/sp-crt.pem
sudo cp "${CERT_DIR}/sp-key.pem" /etc/shibboleth/cert/sp-key.pem
sudo cp "${METADATA_DIR}/ssp-idp-metadata.xml" /etc/shibboleth/metadata/ssp-idp-metadata.xml

# Adjust file ownership and permissions
sudo chmod 644 /etc/shibboleth/shibboleth2.xml /etc/shibboleth/attribute-map.xml /etc/shibboleth/attribute-policy.xml /etc/shibboleth/cert/sp-crt.pem /etc/shibboleth/metadata/ssp-idp-metadata.xml
sudo chmod 640 /etc/shibboleth/cert/sp-key.pem
sudo chown -R _shibd:_shibd /etc/shibboleth/cert /etc/shibboleth/metadata

# Ensure runtime directories exist
sudo mkdir -p /var/run/shibboleth /var/log/shibboleth
sudo chown -R _shibd:_shibd /var/run/shibboleth /var/log/shibboleth

# Test Shibboleth configuration
echo "Testing Shibboleth configuration..."
sudo shibd -t -c /etc/shibboleth/shibboleth2.xml
echo "Starting Shibboleth daemon..."
sudo service shibd restart

# Verify socket availability, failing if the daemon never becomes ready.
for i in $(seq 1 15); do
    if [ -S /var/run/shibboleth/shibd.sock ]; then
        sudo service shibd status
        echo "Shibboleth SP configured successfully."
        exit 0
    fi
    sleep 1
done

echo "ERROR: shibd socket did not become available." >&2
exit 1
