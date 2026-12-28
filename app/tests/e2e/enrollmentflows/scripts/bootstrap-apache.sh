#!/usr/bin/env bash
set -euxo pipefail

if [[ "${COMANAGE_E2E_ALLOW_SYSTEM_SETUP:-}" != "1" || "${CI:-}" != "true" ]]; then
    echo "ERROR: System setup requires COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1 and CI=true." >&2
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
APACHE_CONFIG_DIR="${BASE_DIR}/config/apache"
REGISTRY_ROOT="$(cd "${BASE_DIR}/../../../.." && pwd)"

echo "Configuring Apache for COmanage Registry E2E testing..."

# Ensure certificates are generated and available for Apache SSL
bash "${SCRIPT_DIR}/generate-certs.sh"
sudo mkdir -p /etc/shibboleth/cert
if [ -f "${BASE_DIR}/certs/sp-crt.pem" ] && [ -f "${BASE_DIR}/certs/sp-key.pem" ]; then
    sudo cp "${BASE_DIR}/certs/sp-crt.pem" /etc/shibboleth/cert/sp-crt.pem
    sudo cp "${BASE_DIR}/certs/sp-key.pem" /etc/shibboleth/cert/sp-key.pem
    sudo chmod 644 /etc/shibboleth/cert/sp-crt.pem
    sudo chmod 640 /etc/shibboleth/cert/sp-key.pem
fi

# Enable required Apache modules
# mod_php requires mpm_prefork; disable conflicting threaded MPMs first
sudo a2dismod mpm_event || true
sudo a2dismod mpm_worker || true
sudo a2enmod mpm_prefork
sudo a2enmod rewrite headers ssl env
sudo a2enmod "php$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
sudo a2enmod shib || sudo a2enmod shib2

# Disable conflicting default sites
sudo a2dissite 000-default.conf default-ssl.conf

# Prepare cache and log directories shared by Apache and the CLI helpers
bash "${SCRIPT_DIR}/fix-runtime-permissions.sh"

# Expose the application only below /registry, never at the document root.
sudo mkdir -p /var/www/comanage-e2e/html
if [[ -e /var/www/comanage-e2e/html/registry || -L /var/www/comanage-e2e/html/registry ]]; then
    if [[ ! -L /var/www/comanage-e2e/html/registry || "$(readlink /var/www/comanage-e2e/html/registry)" != "${REGISTRY_ROOT}/app/webroot" ]]; then
        echo "ERROR: Refusing to replace an existing E2E registry path." >&2
        exit 1
    fi
else
    sudo ln -s "${REGISTRY_ROOT}/app/webroot" /var/www/comanage-e2e/html/registry
fi

# Prepare virtual host configuration with resolved webroot
SITE_CONF="/etc/apache2/sites-available/comanage-e2e.conf"
sed "s|/srv/comanage/comanage-registry-pe|${REGISTRY_ROOT}|g" \
    "${APACHE_CONFIG_DIR}/comanage-e2e.conf" | sudo tee "${SITE_CONF}" > /dev/null

sudo a2ensite comanage-e2e.conf

echo "Testing Apache configuration..."
sudo apache2ctl configtest
echo "Starting / reloading Apache..."
sudo service apache2 restart
sudo service apache2 status

echo "Apache configured and reloaded successfully."
