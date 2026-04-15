<?php
declare(strict_types=1);

if (getenv('CI') !== 'true' || getenv('COMANAGE_E2E_ALLOW_SYSTEM_SETUP') !== '1') {
    fwrite(STDERR, "E2E configuration generation is restricted to disposable CI runners.\n");
    exit(1);
}

$root = dirname(__DIR__, 5);
$database = getenv('COMANAGE_REGISTRY_DATABASE_TEST');
$host = getenv('COMANAGE_REGISTRY_DATABASE_HOST_TEST');
if ($database !== 'registry_test' || !$host) {
    fwrite(STDERR, "An explicit registry_test database host is required.\n");
    exit(1);
}

$config = [
    'Datasources' => [
        'default' => [
            'className' => 'Cake\Database\Connection',
            'driver' => 'Cake\Database\Driver\Postgres',
            'persistent' => false,
            'host' => $host,
            'port' => (int)(getenv('COMANAGE_REGISTRY_DATABASE_PORT_TEST') ?: 5432),
            'username' => getenv('COMANAGE_REGISTRY_DATABASE_USER_TEST') ?: 'test_user',
            'password' => getenv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD_TEST') ?: 'test_password',
            'database' => $database,
            'encoding' => 'utf8',
            'timezone' => 'UTC',
            'flags' => [],
            'cacheMetadata' => true,
            'log' => false,
            'quoteIdentifiers' => false,
        ],
    ],
];

$directory = $root . '/local/config';
if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
    throw new RuntimeException('Unable to create CI configuration directory');
}

// Resolve values now: Apache does not inherit the Actions step environment.
if (file_put_contents($directory . '/database.php', "<?php\nreturn " . var_export($config, true) . ";\n") === false
    || file_put_contents($directory . '/security.salt', str_pad(getenv('COMANAGE_REGISTRY_SECURITY_SALT_TEST') ?: 'e2e-security-salt', 32, 'x')) === false) {
    throw new RuntimeException('Unable to write CI configuration');
}