<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\ConnectionHelper;
use Migrations\TestSuite\Migrator;
use Testcontainers\Modules\MariaDBContainer;
use Testcontainers\Modules\MySQLContainer;
use Testcontainers\Modules\PostgresContainer;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
    Configure::write('App.fullBaseUrl', 'http://localhost');
}

// Fixate now to avoid one-second-leap-issues
Chronos::setTestNow(Chronos::now());

// Fixate sessionid early on, as php7.2+
// does not allow the sessionid to be set after stdout
// has been written to.
session_id('cli');

/**
 * Helper to set env vars so getenv(), $_ENV, and $_SERVER all see them.
 */
$setEnv = static function (string $key, string $value): void {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
};

// -----------------------------------------------------
// Testcontainers Dynamic Database Configuration (mysql/mariadb/postgres)
// -----------------------------------------------------
$dbEngine = getenv('DB_ENGINE') ?: 'mysql';

/**
 * These are expected to be provided via phpunit.xml (or CI env).
 * Host/port will be overridden dynamically after the container starts.
 */
$testDbName = getenv('COMANAGE_REGISTRY_DATABASE') ?: 'registry_test';
$testDbUser = getenv('COMANAGE_REGISTRY_DATABASE_USER') ?: 'test_user';
$testDbPass = getenv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD') ?: 'test_password';

$container = null;

if ($dbEngine === 'postgres') {
    if (!class_exists(PostgresContainer::class)) {
        throw new RuntimeException('Testcontainers PostgresContainer class not found. Is testcontainers/testcontainers installed?');
    }

    $container = (new PostgresContainer('16-alpine'))
        ->withPostgresDatabase($testDbName)
        ->withPostgresUser($testDbUser)
        ->withPostgresPassword($testDbPass)
        ->start();

    $host = $container->getHost();
    $port = (int)$container->getFirstMappedPort();

    // Export dynamic DB values for any code that reads COMANAGE_REGISTRY_* env vars (eg setup tests)
    $setEnv('COMANAGE_REGISTRY_DATABASE', $testDbName);
    $setEnv('COMANAGE_REGISTRY_DATABASE_HOST', $host);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PORT', (string)$port);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER', $testDbUser);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD', $testDbPass);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PERSISTENT', 'false');

    ConnectionManager::drop('test');
    ConnectionManager::setConfig('test', [
        'className' => Connection::class,
        'driver' => Postgres::class,
        'persistent' => false,
        'host' => $host,
        'port' => $port,
        'username' => $testDbUser,
        'password' => $testDbPass,
        'database' => $testDbName,
        'quoteIdentifiers' => false,
    ]);
} elseif ($dbEngine === 'mariadb') {
    if (!class_exists(MariaDBContainer::class)) {
        throw new RuntimeException('Testcontainers MariaDBContainer class not found. Is testcontainers/testcontainers installed?');
    }

    $container = (new MariaDBContainer())
        ->withMariaDBDatabase($testDbName)
        ->withMariaDBUser($testDbUser, $testDbPass)
        ->start();

    $host = $container->getHost();
    $port = (int)$container->getFirstMappedPort();

    $setEnv('COMANAGE_REGISTRY_DATABASE', $testDbName);
    $setEnv('COMANAGE_REGISTRY_DATABASE_HOST', $host);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PORT', (string)$port);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER', $testDbUser);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD', $testDbPass);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PERSISTENT', 'false');

    ConnectionManager::drop('test');
    ConnectionManager::setConfig('test', [
        'className' => Connection::class,
        'driver' => Mysql::class, // MariaDB uses MySQL driver in CakePHP
        'persistent' => false,
        'host' => $host,
        'port' => $port,
        'username' => $testDbUser,
        'password' => $testDbPass,
        'database' => $testDbName,
        'encoding' => 'utf8mb4',
        'timezone' => 'UTC',
        'quoteIdentifiers' => false,
    ]);
} else {
    // Default to MySQL
    if (!class_exists(MySQLContainer::class)) {
        throw new RuntimeException('Testcontainers MySQLContainer class not found. Is testcontainers/testcontainers installed?');
    }

    $mysqlVersion = getenv('MYSQL_VERSION') ?: '8.0';

    $container = (new MySQLContainer($mysqlVersion))
        ->withMySQLDatabase($testDbName)
        ->withMySQLUser($testDbUser, $testDbPass)
        ->start();

    $host = $container->getHost();
    $port = (int)$container->getFirstMappedPort();

    $setEnv('COMANAGE_REGISTRY_DATABASE', $testDbName);
    $setEnv('COMANAGE_REGISTRY_DATABASE_HOST', $host);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PORT', (string)$port);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER', $testDbUser);
    $setEnv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD', $testDbPass);
    $setEnv('COMANAGE_REGISTRY_DATABASE_PERSISTENT', 'false');

    ConnectionManager::drop('test');
    ConnectionManager::setConfig('test', [
        'className' => Connection::class,
        'driver' => Mysql::class,
        'persistent' => false,
        'host' => $host,
        'port' => $port,
        'username' => $testDbUser,
        'password' => $testDbPass,
        'database' => $testDbName,
        'encoding' => 'utf8mb4',
        'timezone' => 'UTC',
        'quoteIdentifiers' => false,
    ]);
}

register_shutdown_function(function () use (&$container): void {
    if ($container !== null) {
        $container->stop();
        $container = null;
    }
});
// -----------------------------------------------------

// Connection aliasing needs to happen before migrations are run.
// Otherwise, table objects inside migrations would use the default datasource
ConnectionHelper::addTestAliases();

// Use migrations to build test database schema.
(new Migrator())->run();
