#!/usr/bin/env bash
set -euxo pipefail

if [[ "${COMANAGE_E2E_ALLOW_SYSTEM_SETUP:-}" != "1" || "${CI:-}" != "true" ]]; then
    echo "ERROR: System setup requires COMANAGE_E2E_ALLOW_SYSTEM_SETUP=1 and CI=true." >&2
    exit 1
fi

# Apache (www-data) and the CLI helpers (runner user: seeder, verification-code
# lookup, enrollment check) share app/tmp and local/logs. A log or cache file
# created by one must stay writable by the other, otherwise CakePHP emits a
# "Permission denied" warning which, with DEBUG=true, is printed before the
# redirect headers and turns every 302 into a 200 error page.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REGISTRY_ROOT="$(cd "${SCRIPT_DIR}/../../../../.." && pwd)"
RUNNER_USER="$(id -un)"
RUNTIME_DIRS=("${REGISTRY_ROOT}/app/tmp" "${REGISTRY_ROOT}/local/logs")

sudo mkdir -p "${REGISTRY_ROOT}/app/tmp/cache/models" \
              "${REGISTRY_ROOT}/app/tmp/cache/persistent" \
              "${REGISTRY_ROOT}/app/tmp/cache/_cake_core_" \
              "${REGISTRY_ROOT}/app/tmp/cache/_cake_model_" \
              "${REGISTRY_ROOT}/app/tmp/cache/_cake_translations_" \
              "${REGISTRY_ROOT}/app/tmp/sessions" \
              "${REGISTRY_ROOT}/local/logs"

sudo chown -R www-data:www-data "${RUNTIME_DIRS[@]}"
sudo find "${RUNTIME_DIRS[@]}" -type d -exec chmod 2775 {} +
sudo find "${RUNTIME_DIRS[@]}" -type f -exec chmod 664 {} +

if command -v setfacl > /dev/null 2>&1; then
    # Default ACLs make files created later by either user writable by both.
    sudo setfacl -R -m "u:www-data:rwX,u:${RUNNER_USER}:rwX" "${RUNTIME_DIRS[@]}"
    sudo setfacl -R -d -m "u:www-data:rwX,u:${RUNNER_USER}:rwX" "${RUNTIME_DIRS[@]}"
else
    echo "WARNING: setfacl unavailable; falling back to world-writable CI runtime directories." >&2
    sudo chmod -R a+rwX "${RUNTIME_DIRS[@]}"
fi

# Prove the web server user can append to existing logs and create new files.
for dir in "${RUNTIME_DIRS[@]}"; do
    sudo -u www-data test -w "${dir}"
    while IFS= read -r -d '' file; do
        sudo -u www-data test -w "${file}" || { echo "ERROR: www-data cannot write ${file}" >&2; exit 1; }
    done < <(sudo find "${dir}" -type f -print0)
done

echo "Runtime directories are writable by www-data and ${RUNNER_USER}."
