<?php
/**
 * SimpleSAMLphp hosted SAML 2.0 Identity Provider metadata configuration for E2E tests.
 * Use one explicit entity ID matching Shibboleth's SSO entityID and the CI configuration.
 */
$metadata['http://localhost:8080/simplesaml/saml2/idp/metadata.php'] = [
    'host' => '__DEFAULT__',
    'privatekey' => 'server.pem',
    'certificate' => 'server.crt',
    'auth' => 'example-userpass',
];
