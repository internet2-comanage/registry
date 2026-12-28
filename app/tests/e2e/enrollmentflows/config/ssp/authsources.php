<?php
/**
 * SimpleSAMLphp authentication sources configuration for E2E tests.
 */
$config = [
    'admin' => [
        'core:AdminPassword',
    ],
    'example-userpass' => [
        'exampleauth:UserPass',
        // SSP 2.x expects username:password entries under "users" (top level is legacy mode).
        'users' => [
        'testuser:password' => [
            'uid' => ['testuser'],
            'eduPersonPrincipalName' => ['testuser@example.com'],
            'eppn' => ['testuser@example.com'],
            'mail' => ['testuser@mailinator.com'],
            'givenName' => ['Test'],
            'sn' => ['User'],
            'cn' => ['Test User'],
            'displayName' => ['Test User'],
            'pairwise-id' => ['testuser-pairwise-12345@example.com'],
            'subject-id' => ['testuser-subject-12345@example.com'],
            'eduPersonScopedAffiliation' => ['member@example.com'],
            'eduPersonPrimaryAffiliation' => ['member'],
        ],
        'admin:secret' => [
            'uid' => ['admin'],
            'eduPersonPrincipalName' => ['admin@example.com'],
            'eppn' => ['admin@example.com'],
            'mail' => ['admin@mailinator.com'],
            'givenName' => ['Admin'],
            'sn' => ['User'],
            'cn' => ['Admin User'],
            'displayName' => ['Admin User'],
            'pairwise-id' => ['admin-pairwise-99999@example.com'],
            'subject-id' => ['admin-subject-99999@example.com'],
            'eduPersonScopedAffiliation' => ['staff@example.com'],
            'eduPersonPrimaryAffiliation' => ['staff'],
        ],
        ],
    ],
];
