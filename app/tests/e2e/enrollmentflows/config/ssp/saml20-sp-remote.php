<?php
/**
 * SimpleSAMLphp remote Service Provider metadata configuration for E2E tests.
 */
$metadata['https://localhost/registry/shibboleth'] = [
    // SimpleSAMLphp 2.x requires endpoints as a list of [Binding, Location] arrays;
    // a plain string raises CriticalConfigurationError when an AuthnRequest arrives.
    'AssertionConsumerService' => [
        [
            'index' => 1,
            'isDefault' => true,
            'Binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            'Location' => 'https://localhost/registry/Shibboleth.sso/SAML2/POST',
        ],
    ],
    'SingleLogoutService' => [
        [
            'Binding' => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
            'Location' => 'https://localhost/registry/Shibboleth.sso/SLO/POST',
        ],
    ],
    // Friendly attribute names match the URI-format entries in attribute-map.xml.
    'attributes.NameFormat' => 'urn:oasis:names:tc:SAML:2.0:attrname-format:uri',
];
