<?php
/**
 * Cirrus SimpleSAMLphp config overrides for the E2E test IdP.
 * Loaded by the image's config.php after its environment-driven defaults.
 * The secret salt is supplied per run through SSP_SECRET_SALT (see bootstrap-idp.sh).
 */
$config['production'] = false;
$config['enable.saml20-idp'] = true;
// exampleauth is disabled by default in config.php, so enable it explicitly.
$config['module.enable']['exampleauth'] = true;
$config['module.enable']['saml'] = true;
