#!/bin/bash

# COmanage Registry bash shell utilities
#
# Portions licensed to the University Corporation for Advanced Internet
# Development, Inc. ("UCAID") under one or more contributor license agreements.
# See the NOTICE file distributed with this work for additional information
# regarding copyright ownership.
#
# UCAID licenses this file to you under the Apache License, Version 2.0
# (the "License"); you may not use this file except in compliance with the
# License. You may obtain a copy of the License at:
#
# http://www.apache.org/licenses/LICENSE-2.0
#
# Unless required by applicable law or agreed to in writing, software
# distributed under the License is distributed on an "AS IS" BASIS,
# WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
# See the License for the specific language governing permissions and
# limitations under the License.

if [ -n "$COMANAGE_REGISTRY_DEBUG" ]
then
    OUTPUT=/dev/stdout
else
    OUTPUT=/dev/null
fi

##########################################
# Configure CakePHP cache disable
# Globals:
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::configure_cache_disable() {
    sed -i -e '/Cache.disable/ s+/++g' "$COMANAGE_REGISTRY_DIR/app/Config/core.php" 
}

##########################################
# Configure CakePHP debug level
# Globals:
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::configure_cakephp_debug() {
    sed -i -e '/Configure::write(.debug/ s/0/2/' "$COMANAGE_REGISTRY_DIR/app/Config/core.php" 
}

##########################################
# Configure CakePHP DebugKit
# Globals:
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::configure_cakephp_debugkit() {
    sed -i -e '/\$components = array/ s/$/'"'"'DebugKit.Toolbar'"'"',/' "$COMANAGE_REGISTRY_DIR/app/Controller/AppController.php" 
}

##########################################
# Consume injected environment variables
# Globals:
#   See function
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::consume_injected_environment() {
    
    echo "Examining environment variables..." > "$OUTPUT" 

    # Configuration details that may be injected through environment
    # variables or the contents of files.
    local injectable_config_vars

    injectable_config_vars=( 
        COMANAGE_REGISTRY_ADMIN_GIVEN_NAME
        COMANAGE_REGISTRY_ADMIN_FAMILY_NAME
        COMANAGE_REGISTRY_ADMIN_USERNAME
        COMANAGE_REGISTRY_CRONTAB
        COMANAGE_REGISTRY_DATASOURCE
        COMANAGE_REGISTRY_DATABASE
        COMANAGE_REGISTRY_DATABASE_HOST
        COMANAGE_REGISTRY_DATABASE_PORT
        COMANAGE_REGISTRY_DATABASE_USER
        COMANAGE_REGISTRY_DATABASE_USER_PASSWORD
        COMANAGE_REGISTRY_EMAIL_FROM
        COMANAGE_REGISTRY_EMAIL_TRANSPORT
        COMANAGE_REGISTRY_EMAIL_HOST
        COMANAGE_REGISTRY_EMAIL_PORT
        COMANAGE_REGISTRY_EMAIL_ACCOUNT
        COMANAGE_REGISTRY_EMAIL_ACCOUNT_PASSWORD
        COMANAGE_REGISTRY_NO_DATABASE_CONFIG
        COMANAGE_REGISTRY_NO_EMAIL_CONFIG
        COMANAGE_REGISTRY_SECURITY_SALT
        COMANAGE_REGISTRY_SECURITY_SEED
        COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN
        HTTPS_CERT_FILE
        HTTPS_PRIVKEY_FILE
    )

    # If the file associated with a configuration variable is present then 
    # read the value from it into the appropriate variable. So for example
    # if the variable COMANAGE_REGISTRY_DATASOURCE_FILE exists and its
    # value points to a file on the file system then read the contents
    # of that file into the variable COMANAGE_REGISTRY_DATASOURCE.

    local config_var
    for config_var in "${injectable_config_vars[@]}"
    do
        local file_name
        eval file_name=\$"${config_var}_FILE";

        if [[ -e "$file_name" ]]; then
            declare -g "${config_var}"=`cat $file_name`
            echo "Set ${config_var} to be contents of ${file_name}" > "$OUTPUT"
        fi
    done

    echo "Done examining environment variables" > "$OUTPUT"
}

##########################################
# Deploy crontab file
# Globals:
#   COMANAGE_REGISTRY_DIR
#   COMANAGE_REGISTRY_CRONTAB
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::deploy_crontab() {

    local crontab
    
    if [[ -n "$COMANAGE_REGISTRY_CRONTAB" ]]; then
        crontab="$COMANAGE_REGISTRY_CRONTAB"
    else
        crontab="$COMANAGE_REGISTRY_DIR/local/crontab"
    fi

    if [[ -f "$crontab" ]]; then
        echo "Deploying crontab $crontab..." > "$OUTPUT" 2>&1
        /usr/bin/crontab -u www-data $crontab > "$OUTPUT" 2>&1
    fi
}

##########################################
# Enable non-core plugins
# Globals:
#   COMANAGE_REGISTRY_DIR
#   COMANAGE_REGISTRY_ENABLE_PLUGIN
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::enable_plugins() {

    # Enable any supported non-core plugins if requested.
    if [[ -n "$COMANAGE_REGISTRY_ENABLE_PLUGIN" ]]; then
        # Clear the caches.
        comanage_utils::registry_clear_cache

        local plugins
        local plugin
        plugins=(`echo "$COMANAGE_REGISTRY_ENABLE_PLUGIN" | sed -e 's@,@ @g'`) > "$OUTPUT" 2>&1
        pushd "$COMANAGE_REGISTRY_DIR/local/Plugin" > "$OUTPUT" 2>&1
        for plugin in "${plugins[@]}"; 
        do 
            echo "Enabling available plugin $plugin..." > "$OUTPUT" 2>&1
            ln -s "../../app/AvailablePlugin/$plugin" "$plugin" > "$OUTPUT" 2>&1
        done

        popd > "$OUTPUT" 2>&1
        pushd "$COMANAGE_REGISTRY_DIR/app" > "$OUTPUT" 2>&1
        ./Console/cake database > "$OUTPUT" 2>&1
        popd > "$OUTPUT" 2>&1

        # Clear the caches again.
        comanage_utils::registry_clear_cache
    fi
}

##########################################
# Exec to start and become Apache HTTP Server
# Globals:
#   COMANAGE_REGISTRY_NO_DATABASE_CONFIG
#   COMANAGE_REGISTRY_NO_EMAIL_CONFIG
# Arguments:
#   Command and arguments to exec
# Returns:
#   Does not return
##########################################
function comanage_utils::exec_apache_http_server() {

    comanage_utils::consume_injected_environment

    comanage_utils::prepare_local_directory

    if [[ -z ${COMANAGE_REGISTRY_NO_DATABASE_CONFIG} ]]; then
        comanage_utils::prepare_database_config
    fi

    #if [[ -z ${COMANAGE_REGISTRY_NO_EMAIL_CONFIG} ]]; then
    #    comanage_utils::prepare_email_config
    #fi

    comanage_utils::prepare_https_cert_key

    comanage_utils::prepare_server_name

    comanage_utils::wait_database_connectivity

    comanage_utils::registry_setup

    #comanage_utils::registry_upgrade

    #comanage_utils::enable_plugins

    #comanage_utils::registry_clear_cache

    comanage_utils::tmp_ownership

    # first arg is `-f` or `--some-option`
    if [ "${1#-}" != "$1" ]; then
        set -- apache2-foreground "$@"
    fi

    exec "$@"
}

##########################################
# Exec to start and become cron
# Globals:
#   None
# Arguments:
#   Command and arguments to exec
# Returns:
#   Does not return
##########################################
function comanage_utils::exec_cron() {

    comanage_utils::consume_injected_environment

    comanage_utils::prepare_local_directory

    if [[ -z ${COMANAGE_REGISTRY_NO_DATABASE_CONFIG} ]]; then
        comanage_utils::prepare_database_config
    fi

    comanage_utils::wait_database_connectivity

    comanage_utils::registry_clear_cache

    comanage_utils::configure_cache_disable

    comanage_utils::tmp_ownership

    comanage_utils::deploy_crontab

    comanage_utils::start_syslogd

    exec "$@"
}

##########################################
# Prepare database configuration
# Globals:
#   COMANAGE_REGISTRY_DATABASE
#   COMANAGE_REGISTRY_DATABASE_HOST
#   COMANAGE_REGISTRY_DATABASE_PORT
#   COMANAGE_REGISTRY_DATABASE_USER
#   COMANAGE_REGISTRY_DATABASE_USER_PASSWORD
#   COMANAGE_REGISTRY_DATASOURCE
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::prepare_database_config() {

    # If the COmanage Registry database configuration file does not exist
    # then try to create it from injected information with reasonable defaults
    # that aid simple evaluation deployments.
    local database_config
    database_config="$COMANAGE_REGISTRY_DIR/local/config/database.php"

    # File already exists so return.
    if [[ -e "$database_config" ]]; then
        return
    fi

    # File does not exist so create it.
    local php_string

    read -r -d '' php_string <<'EOF'
<?php
return [
    'Datasources' => [
        'default' => [
            'className' => 'Cake\Database\Connection',
EOF

    php_string+=$'\n            '
    php_string+="'driver' => '${COMANAGE_REGISTRY_DATABASE_DRIVER:-Cake\Database\Driver\Postgres}',"

    php_string+=$'\n            '
    php_string+="'persistent' => '${COMANAGE_REGISTRY_DATABASE_PERSISTENT:-false}',"

    php_string+=$'\n            '
    php_string+="'host' => '${COMANAGE_REGISTRY_DATABASE_HOST:-registry-database}',"

    php_string+=$'\n            '
    php_string+="'username' => '${COMANAGE_REGISTRY_DATABASE_USER:-registry_user}',"

    php_string+=$'\n            '
    php_string+="'password' => '${COMANAGE_REGISTRY_DATABASE_USER_PASSWORD:-password}'," 

    php_string+=$'\n            '
    php_string+="'database' => '${COMANAGE_REGISTRY_DATABASE:-registry}',"

    # The value of port is an integer.
    if [[ -n "${COMANAGE_REGISTRY_DATABASE_PORT}" ]]; then
        php_string+=$'\n            '
        php_string+="'port' => ${COMANAGE_REGISTRY_DATABASE_PORT},"
    fi

    php_string+=$'\n            '
    php_string+="'encoding' => '${COMANAGE_REGISTRY_DATABASE_ENCODING:-utf8}',"

    php_string+=$'\n            '
    php_string+="'timezone' => '${COMANAGE_REGISTRY_DATABASE_ENCODING:-UTC}',"

    # Only used when the database driver is Postgres.
    if [[ ((${COMANAGE_REGISTRY_DATABASE_DRIVER} == 'Cake\Database\Driver\Postgres') ||
         -z ${COMANAGE_REGISTRY_DATABASE_DRIVER}) &&
         -n ${COMANAGE_REGISTRY_DATABASE_SCHEMA} ]]; then
        php_string+=$'\n            '
        php_string+="'schema' => '${COMANAGE_REGISTRY_DATABASE_SCHEMA}',"
    fi

    if [[ -n ${COMANAGE_REGISTRY_DATABASE_UNIX_SOCKET} ]]; then
        php_string+=$'\n            '
        php_string+="'unix_socket' => '${COMANAGE_REGISTRY_DATABASE_UNIX_SOCKET}',"
    fi

    # Only used when the database driver is MySQL.
    if [[ (${COMANAGE_REGISTRY_DATABASE_DRIVER} == 'Cake\Database\Driver\Mysql') &&
          -n ${COMANAGE_REGISTRY_DATABASE_SSL_KEY} ]]; then
        php_string+=$'\n            '
        php_string+="'ssl_key' => '${COMANAGE_REGISTRY_DATABASE_SSL_KEY}',"
    fi

    # Only used when the database driver is MySQL.
    if [[ (${COMANAGE_REGISTRY_DATABASE_DRIVER} == 'Cake\Database\Driver\Mysql') &&
          -n ${COMANAGE_REGISTRY_DATABASE_SSL_CERT} ]]; then
        php_string+=$'\n            '
        php_string+="'ssl_cert' => '${COMANAGE_REGISTRY_DATABASE_SSL_CERT}',"
    fi

    # Only used when the database driver is MySQL.
    if [[ (${COMANAGE_REGISTRY_DATABASE_DRIVER} == 'Cake\Database\Driver\Mysql') &&
          -n ${COMANAGE_REGISTRY_DATABASE_SSL_CA} ]]; then
        php_string+=$'\n            '
        php_string+="'ssl_ca' => '${COMANAGE_REGISTRY_DATABASE_SSL_CA}',"
    fi

    php_string+=$'\n            '
    php_string+="'log' => '${COMANAGE_REGISTRY_DATABASE_LOG:-false}',"

    php_string+=$'\n            '
    php_string+="'quoteIdentifiers' => '${COMANAGE_REGISTRY_DATABASE_QUOTE_IDENTIFIERS:-false}',"

    php_string+=$'\n            '
    php_string+="'cacheMetadata' => '${COMANAGE_REGISTRY_DATABASE_CACHE_METADATA:-true}',"

    php_string+=$'\n        ]\n    ]\n];\n';

    printf "%s" "$php_string" > $database_config

    echo "Wrote new database configuration file ${database_config}" > "$OUTPUT"
}

##########################################
# Prepare email configuration
# Globals:
#   COMANAGE_REGISTRY_EMAIL_ACCOUNT
#   COMANAGE_REGISTRY_EMAIL_ACCOUNT_PASSWORD
#   COMANAGE_REGISTRY_EMAIL_FROM
#   COMANAGE_REGISTRY_EMAIL_HOST
#   COMANAGE_REGISTRY_EMAIL_PORT
#   COMANAGE_REGISTRY_EMAIL_TRANSPORT
#   COMANAGE_REGISTRY_DIR
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::prepare_email_config() {

    # If the COmanage Registry email configuration file does not exist
    # then try to create it from injected information with reasonable defaults
    # that aid simple evaluation deployments.
    local email_config
    email_config="$COMANAGE_REGISTRY_DIR/local/config/email.php"

    # File already exists so return.
    if [[ -e ${email_config} ]]; then
        return
    fi

    # File does not exist so create it.
    local php_string

    read -r -d '' php_string <<'EOF'
<?php

class EmailConfig {

  public $default = array(
EOF

    php_string+=$'\n\t\t'

    # Prefer the array of sender email and name if available, but
    # if not then prefer the sender email over the older default
    # and if neither is set use a default since the 'from' 
    # configuration key is always required.
    if [[ -n "${COMANAGE_REGISTRY_EMAIL_FROM_EMAIL}" && -n "${COMANAGE_REGISTRY_EMAIL_FROM_NAME}" ]]; then
        php_string+="'from' => array('${COMANAGE_REGISTRY_EMAIL_FROM_EMAIL}' => '${COMANAGE_REGISTRY_EMAIL_FROM_NAME}'),"
    elif [[ -n "${COMANAGE_REGISTRY_EMAIL_FROM_EMAIL}" && -z "${COMANAGE_REGISTRY_EMAIL_FROM_NAME}" ]]; then
        php_string+="'from' => '${COMANAGE_REGISTRY_EMAIL_FROM_EMAIL}',"
    elif [[ -n "${COMANAGE_REGISTRY_EMAIL_FROM}" && -z "${COMANAGE_REGISTRY_EMAIL_FROM_EMAIL}" ]]; then
        php_string+="'from' => '${COMANAGE_REGISTRY_EMAIL_FROM}',"
    elif [[ -z "${COMANAGE_REGISTRY_EMAIL_FROM}" ]]; then
        php_string+="'from' => 'you@localhost',"
    fi

    if [[ -n "${COMANAGE_REGISTRY_EMAIL_TRANSPORT}" ]]; then
        php_string+=$'\n\t\t'
        php_string+="'transport' => '${COMANAGE_REGISTRY_EMAIL_TRANSPORT}',"
    fi

    if [[ -n "${COMANAGE_REGISTRY_EMAIL_HOST}" ]]; then
        php_string+=$'\n\t\t'
        php_string+="'host' => '${COMANAGE_REGISTRY_EMAIL_HOST}',"
    fi

    # The value of port is an integer.
    if [[ -n "${COMANAGE_REGISTRY_EMAIL_PORT}" ]]; then
        php_string+=$'\n\t\t'
        php_string+="'port' => ${COMANAGE_REGISTRY_EMAIL_PORT},"
    fi

    if [[ -n "${COMANAGE_REGISTRY_EMAIL_ACCOUNT}" ]]; then
        php_string+=$'\n\t\t'
        php_string+="'username' => '${COMANAGE_REGISTRY_EMAIL_ACCOUNT}',"
    fi

    if [[ -n "${COMANAGE_REGISTRY_EMAIL_ACCOUNT_PASSWORD}" ]]; then
        php_string+=$'\n\t\t'
        php_string+="'password' => '${COMANAGE_REGISTRY_EMAIL_ACCOUNT_PASSWORD}',"
    fi

    php_string+=$'\n\t\t);\n\n}\n';

    printf "%s" "$php_string" > $email_config
}

##########################################
# Prepare cert and key for HTTPS
# Globals:
#   HTTPS_CERT_FILE
#   HTTPS_PRIVKEY_FILE
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::prepare_https_cert_key() {

    local cert_path
    local privkey_path
    local web_user

    cert_path='/etc/apache2/cert.pem'
    privkey_path='/etc/apache2/privkey.pem'
    web_user='www-data'

    # If defined use configured location of Apache HTTP Server 
    # HTTPS certificate and key files. The certificate file may also
    # include intermediate CA certificates, sorted from leaf to root.
    if [[ -n "${HTTPS_CERT_FILE}" ]]; then
        rm -f "${cert_path}"
        cp "${HTTPS_CERT_FILE}" "${cert_path}"
        chown "${web_user}" "${cert_path}"
        chmod 0644 "${cert_path}"
        echo "Copied HTTPS certificate file ${HTTPS_CERT_FILE} to ${cert_path}" > "$OUTPUT"
        echo "Set ownership of ${cert_path} to ${web_user}" > "$OUTPUT"
    fi

    if [[ -n "${HTTPS_PRIVKEY_FILE}" ]]; then
        rm -f "${privkey_path}"
        cp "${HTTPS_PRIVKEY_FILE}" "${privkey_path}"
        chown "${web_user}" "${privkey_path}"
        chmod 0600 "${privkey_path}"
        echo "Copied HTTPS private key file ${HTTPS_PRIVKEY_FILE} to ${privkey_path}" > "$OUTPUT"
        echo "Set ownership of ${privkey_path} to ${web_user}" > "$OUTPUT"
    fi
}

##########################################
# Prepare local directory structure
# Globals:
#   COMANAGE_REGISTRY_DIR
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::prepare_local_directory() {

    # Make sure the directory structure we need is available
    # in the data volume for $COMANAGE_REGISTRY_DIR/local/config
    local directories

    declare -a directories=("config")

    local dir
    local full_path
    for dir in "${directories[@]}"
    do
        full_path="${COMANAGE_REGISTRY_DIR}/local/${dir}"
        if [[ ! -d "${full_path}" ]]; then
            mkdir -p "${full_path}" > "$OUTPUT" 2>&1
            echo "Created directory ${full_path}"
        fi
    done
}

##########################################
# Prepare web server name
# Globals:
#   SERVER_NAME
#   COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::prepare_server_name() {
    
    # If COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN has not been injected try to determine
    # it from the HTTPS_CERT_FILE.
    if [[ -z "$COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN" ]]; then
        COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN=$(openssl x509 -in /etc/apache2/cert.pem -text -noout | 
                      sed -n '/X509v3 Subject Alternative Name:/ {n;p}' | 
                      sed -E 's/.*DNS:(.*)\s*$/\1/')
        if [[ -n "$COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN" ]]; then
            echo "Set COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN=${COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN} using Subject Alternative Name from x509 certificate" > "$OUTPUT"
        else
            COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN=$(openssl x509 -in /etc/apache2/cert.pem -subject -noout | 
                          sed -E 's/subject=.*CN=(.*)\s*/\1/')
            if [[ -n "$COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN" ]]; then
                echo "Set COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN=${COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN} using CN from x509 certificate" > "$OUTPUT"
            fi
        fi
    fi

    # Configure Apache HTTP Server with the server name.
    # This configures the server name for the default Debian
    # Apache HTTP Server configuration but not the server name used
    # by any virtual hosts.
    cat > /etc/apache2/conf-available/server-name.conf <<EOF
ServerName ${COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN:-unknown}
EOF
    a2enconf server-name.conf > "$OUTPUT" 2>&1

    # Export the server name so that it may be used by 
    # Apache HTTP Server virtual host configurations.
    export COMANAGE_REGISTRY_VIRTUAL_HOST_FQDN
}

##########################################
# Clear CakePHP cache files
# Globals:
#   None
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::registry_clear_cache() {

    local cache_dir
    cache_dir="$COMANAGE_REGISTRY_DIR/app/tmp/cache"
    
    if [[ -d $cache_dir ]]; then
        find $cache_dir -type f -exec rm -f {} \;
        echo "Cleared COmanage Registry CakePHP cache files in ${cache_dir}" > "$OUTPUT"
    fi

}

##########################################
# Run COmanage Registry setup shell command
# Globals:
#   COMANAGE_REGISTRY_ADMIN_GIVEN_NAME
#   COMANAGE_REGISTRY_ADMIN_FAMILY_NAME
#   COMANAGE_REGISTRY_ADMIN_USERNAME
#   COMANAGE_REGISTRY_DIR
#   COMANAGE_REGISTRY_ENABLE_POOLING
#   COMANAGE_REGISTRY_SECURITY_SALT
#   COMANAGE_REGISTRY_SECURITY_SEED
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::registry_setup() {

    local salt_file="${COMANAGE_REGISTRY_DIR}/local/config/security.salt"
    local seed_file="${COMANAGE_REGISTRY_DIR}/local/config/security.seed"

    if [[ -e ${salt_file} ]]; then
        return
    fi

    pushd "$COMANAGE_REGISTRY_DIR/app" > "$OUTPUT" 2>&1

    echo "COmanage Registry setup has not been done previously" > "$OUTPUT"

    rm -f "$COMANAGE_REGISTRY_DIR/local/Config/security.salt" > "$OUTPUT" 2>&1
    rm -f "$COMANAGE_REGISTRY_DIR/local/Config/security.seed" > "$OUTPUT" 2>&1

    echo "Running ./bin/cake database..." > "$OUTPUT"
    ./bin/cake database > "$OUTPUT" 2>&1

    echo "Running ./bin/cake setup..." > "$OUTPUT"
    ./bin/cake setup \
            --admin-username "${COMANAGE_REGISTRY_ADMIN_USERNAME}" \
            # --admin-given-name "${COMANAGE_REGISTRY_ADMIN_GIVEN_NAME}" \
            # --admin-family-name "${COMANAGE_REGISTRY_ADMIN_FAMILY_NAME}"

    #echo "Set admin given name ${COMANAGE_REGISTRY_ADMIN_GIVEN_NAME}" > "$OUTPUT"
    #echo "Set admin family name ${COMANAGE_REGISTRY_ADMIN_FAMILY_NAME}" > "$OUTPUT"
    echo "Set admin username ${COMANAGE_REGISTRY_ADMIN_USERNAME}" > "$OUTPUT"

    # If salt and security were injected then delete those created 
    # by the SetupCommand and write the injected values.
    if [[ -n ${COMANAGE_REGISTRY_SECURITY_SALT} ]]; then
        echo ${COMANAGE_REGISTRY_SECURITY_SALT} > ${salt_file}
        echo "Used injected value to write security salt file ${salt_file}" > "$OUTPUT"
        chown www-data:www-data ${salt_file}
        echo "Set ownership to www-data for ${salt_file}" > "$OUTPUT"
        chmod 0600 ${salt_file}
        echo "Set mode to 0600 for ${salt_file}" > "$OUTPUT"
    fi

    if [[ -n ${COMANAGE_REGISTRY_SECURITY_SEED} ]]; then
        echo ${COMANAGE_REGISTRY_SECURITY_SEED} > ${seed_file}
        echo "Used injected value to write security seed file ${seed_file}" > "$OUTPUT"
        chown www-data:www-data ${seed_file}
        echo "Set ownership to www-data for ${seed_file}" > "$OUTPUT"
        chmod 0600 ${seed_file}
        echo "Set mode to 0600 for ${seed_file}" > "$OUTPUT"
    fi
}

##########################################
# Run COmanage Registry upgradeVersion shell command
# Globals:
#   COMANAGE_REGISTRY_DATABASE_SCHEMA_FORCE
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::registry_upgrade() {

    # We always run upgradeVersion since it will not make any changes
    # if the current and target versions are the same or if
    # an upgrade from the current to the target version is not allowed.

    # First clear the caches.
    comanage_utils::registry_clear_cache

    pushd "$COMANAGE_REGISTRY_DIR/app" > "$OUTPUT" 2>&1
    echo "Running ./Console/cake upgradeVersion..." > "$OUTPUT"
    ./Console/cake upgradeVersion > "$OUTPUT" 2>&1
    echo "Done running ./Console/cake upgradeVersion" > "$OUTPUT"
    echo "You may ignore errors reported above if the Current and Target versions are the same" > "$OUTPUT"
    popd > "$OUTPUT" 2>&1

    # Force a datbase update if requested. This is helpful when deploying
    # a new version of the code that does not result in a change in the
    # version number and so upgradeVersion does not fire. An example
    # of this scenario is when new code is introduced in the develop
    # branch but before a release happens.
    if [ -n "$COMANAGE_REGISTRY_DATABASE_SCHEMA_FORCE" ]; then
        echo "Forcing a database schema update..." > "$OUTPUT" 
        pushd "$COMANAGE_REGISTRY_DIR/app" > "$OUTPUT" 2>&1
        ./Console/cake database > "$OUTPUT" 2>&1
        echo "Done forcing database schema update" > "$OUTPUT" 
        popd > "$OUTPUT" 2>&1
    fi

    # Clear the caches again.
    comanage_utils::registry_clear_cache
}

##########################################
# Start syslogd from busybox for use with cron
# Globals:
#   None
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::start_syslogd() {

    /sbin/syslogd -O /proc/1/fd/1 -S

}

##########################################
# Set tmp directory file ownership
# Globals:
#   COMANAGE_REGISTRY_DIR
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::tmp_ownership() {

    # Ensure that the web server user owns the tmp directory
    # and all children.
    local tmp_dir
    local ownership

    ownership='www-data:www-data'

    tmp_dir="${COMANAGE_REGISTRY_DIR}/local/tmp"

    chown -R "${ownership}" "${tmp_dir}"

    echo "Recursively set ownership of ${tmp_dir} to ${ownership}" > "$OUTPUT"
}

##########################################
# Wait until able to connect to database
# Globals:
#   COMANAGE_REGISTRY_DIR
#   OUTPUT
# Arguments:
#   None
# Returns:
#   None
##########################################
function comanage_utils::wait_database_connectivity() {

    pushd "$COMANAGE_REGISTRY_DIR/app" > "$OUTPUT" 2>&1

    # Loop until we are able to open a connection to the database.
    echo "Testing database availability..." > "$OUTPUT"
    until ./bin/cake databaseTest > "$OUTPUT" 2>&1; do
        >&2 echo "Database is unavailable - sleeping"
        sleep 1
    done

    rm -f "$database_test_script"

    echo "Database is available" > "$OUTPUT"

    popd > "$OUTPUT" 2>&1
}
