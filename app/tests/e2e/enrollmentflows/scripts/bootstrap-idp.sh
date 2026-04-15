#!/usr/bin/env bash
set -euxo pipefail

if [[ "${COMANAGE_E2E_ALLOW_SYSTEM_SETUP:-}" != "1" || "${CI:-}" != "true" ]]; then
    echo "ERROR: System setup requires COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1 and CI=true." >&2
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BASE_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
SSP_CONFIG_DIR="${BASE_DIR}/config/ssp"
CERT_DIR="${BASE_DIR}/certs"
METADATA_DIR="${BASE_DIR}/metadata"

mkdir -p "${METADATA_DIR}"

# Ensure certificates are generated
bash "${SCRIPT_DIR}/generate-certs.sh"

# Validate required SimpleSAMLphp configuration files exist and are regular files
for file in "${SSP_CONFIG_DIR}/authsources.php" \
            "${SSP_CONFIG_DIR}/config-override.php" \
            "${SSP_CONFIG_DIR}/saml20-idp-hosted.php" \
            "${SSP_CONFIG_DIR}/saml20-sp-remote.php" \
            "${CERT_DIR}/server.crt" \
            "${CERT_DIR}/server.pem"; do
    if [ ! -f "${file}" ]; then
        echo "ERROR: Expected configuration file not found: ${file}"
        echo "Ensure the repository files are committed and present in the checkout directory."
        exit 1
    fi
done

echo "Starting SimpleSAMLphp SAML 2.0 Mock IdP..."
if docker container inspect saml-idp >/dev/null 2>&1; then
    if [[ "$(docker inspect -f '{{index .Config.Labels "comanage.e2e"}}' saml-idp)" != "true" ]]; then
        echo "ERROR: Refusing to replace a container not owned by E2E setup." >&2
        exit 1
    fi
    docker rm -f saml-idp
fi

# SimpleSAMLphp 2.x refuses to sign in ("Configuration error", HTTP 500) when
# secretsalt is the literal "defaultsecretsalt" or contains "%". Metadata still
# works with that value, so generate a fresh hex salt for every run.
SSP_SECRET_SALT="$(openssl rand -hex 32)"

# Use docker create + docker cp + docker start to support containerized CI environments (e.g., DinD / CodeBuild)
# where bind mounts fail because host paths do not match runner container paths.
docker create --name saml-idp \
    --label comanage.e2e=true \
    -p 127.0.0.1:8080:443 \
    -e SSP_ADMIN_PASSWORD="secret" \
    -e SSP_SECRET_SALT="${SSP_SECRET_SALT}" \
    -e SSP_ENABLE_IDP="true" \
    -e SSP_ENABLED_MODULES="exampleauth saml" \
    -e SSP_BASE_URL_PATH="https://localhost:8080/simplesaml/" \
    cirrusid/simplesamlphp:v2.3.7

docker cp "${SSP_CONFIG_DIR}/authsources.php" saml-idp:/var/simplesamlphp/config/authsources.php
docker cp "${SSP_CONFIG_DIR}/config-override.php" saml-idp:/var/simplesamlphp/config/config-override.php
docker cp "${SSP_CONFIG_DIR}/saml20-idp-hosted.php" saml-idp:/var/simplesamlphp/metadata/saml20-idp-hosted.php
docker cp "${SSP_CONFIG_DIR}/saml20-sp-remote.php" saml-idp:/var/simplesamlphp/metadata/saml20-sp-remote.php
docker cp "${CERT_DIR}/server.crt" saml-idp:/var/simplesamlphp/cert/server.crt
docker cp "${CERT_DIR}/server.pem" saml-idp:/var/simplesamlphp/cert/server.pem

docker start saml-idp
# docker cp creates root-owned files; PHP signs assertions as www-data.
docker exec --user root saml-idp chown www-data:www-data /var/simplesamlphp/cert/server.pem

CONTAINER_IP="$(docker inspect -f '{{with index .NetworkSettings.Networks "bridge"}}{{.IPAddress}}{{end}}' saml-idp)"
METADATA_URL="https://localhost:8080/simplesaml/saml2/idp/metadata.php"

echo "Waiting for SimpleSAMLphp IdP metadata endpoint..."
IDP_READY=false
for i in $(seq 1 30); do
    if curl -k -s -f --connect-timeout 2 --max-time 5 "${METADATA_URL}" > "${METADATA_DIR}/ssp-idp-metadata.xml.tmp"; then
        if grep -q 'entityID="http://localhost:8080/simplesaml/saml2/idp/metadata.php"' "${METADATA_DIR}/ssp-idp-metadata.xml.tmp"; then
            mv "${METADATA_DIR}/ssp-idp-metadata.xml.tmp" "${METADATA_DIR}/ssp-idp-metadata.xml"
            echo "SimpleSAMLphp IdP metadata downloaded successfully."
            IDP_READY=true
            break
        fi
    fi
    sleep 1
done

# DinD / CodeBuild may expose only the container IP to the runner. Preserve the
# canonical Host header so metadata never advertises a private bridge address.
if [[ "${IDP_READY}" != "true" && -n "${CONTAINER_IP}" ]]; then
    if curl -k -s -f --connect-timeout 2 --max-time 5 \
        --connect-to "localhost:8080:${CONTAINER_IP}:443" "${METADATA_URL}" > "${METADATA_DIR}/ssp-idp-metadata.xml.tmp"; then
        command -v socat
        nohup socat TCP-LISTEN:8080,bind=127.0.0.1,fork,reuseaddr TCP:"${CONTAINER_IP}":443 > "${METADATA_DIR}/socat.log" 2>&1 &
        BRIDGE_PID=$!
        sleep 1
        if kill -0 "${BRIDGE_PID}" && curl -k -s -f --connect-timeout 2 --max-time 5 \
            "${METADATA_URL}" > "${METADATA_DIR}/ssp-idp-metadata.xml.tmp" && \
            grep -q 'entityID="http://localhost:8080/simplesaml/saml2/idp/metadata.php"' "${METADATA_DIR}/ssp-idp-metadata.xml.tmp"; then
            mv "${METADATA_DIR}/ssp-idp-metadata.xml.tmp" "${METADATA_DIR}/ssp-idp-metadata.xml"
            IDP_READY=true
        else
            kill "${BRIDGE_PID}" 2>/dev/null || true
        fi
    fi
fi

if [ "$IDP_READY" != "true" ]; then
    echo "ERROR: SimpleSAMLphp IdP failed to become ready."
    docker logs saml-idp || true
    exit 1
fi
