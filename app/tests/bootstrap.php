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
use Cake\Utility\Security;
use Migrations\TestSuite\Migrator;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

// Ensure Security salt is set for tests (needed by CSRF middleware, hashes, etc).
// Security::getSalt() throws when not set, so don't call it to check.
$salt = getenv('COMANAGE_REGISTRY_SECURITY_SALT') ?: 'phpunit-security-salt';
Security::setSalt($salt);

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
// Database configuration via environment variables
// (GitHub Actions services or any externally-provided DB; no Testcontainers)
// -----------------------------------------------------
$dbEngine = getenv('DB_ENGINE') ?: 'mysql';

$testDbName = getenv('COMANAGE_REGISTRY_DATABASE') ?: 'registry_test';
$testDbUser = getenv('COMANAGE_REGISTRY_DATABASE_USER') ?: 'test_user';
$testDbPass = getenv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD') ?: 'test_password';

$host = getenv('COMANAGE_REGISTRY_DATABASE_HOST') ?: '127.0.0.1';

$portEnv = getenv('COMANAGE_REGISTRY_DATABASE_PORT') ?: '';
if ($portEnv !== '') {
  $port = (int)$portEnv;
} else {
  $port = $dbEngine === 'postgres' ? 5432 : 3306;
}

// Ensure all code sees consistent resolved env values
$setEnv('COMANAGE_REGISTRY_DATABASE', $testDbName);
$setEnv('COMANAGE_REGISTRY_DATABASE_HOST', $host);
$setEnv('COMANAGE_REGISTRY_DATABASE_PORT', (string)$port);
$setEnv('COMANAGE_REGISTRY_DATABASE_USER', $testDbUser);
$setEnv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD', $testDbPass);
$setEnv('COMANAGE_REGISTRY_DATABASE_PERSISTENT', 'false');

ConnectionManager::drop('test');
ConnectionManager::drop('default');

if ($dbEngine === 'postgres') {
  $config = [
    'className' => Connection::class,
    'driver' => Postgres::class,
    'persistent' => false,
    'host' => $host,
    'port' => $port,
    'username' => $testDbUser,
    'password' => $testDbPass,
    'database' => $testDbName,
    'quoteIdentifiers' => false,
  ];
} else {
  // mysql or mariadb (CakePHP uses the MySQL driver for MariaDB)
  $config = [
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
  ];
}

ConnectionManager::setConfig('test', $config);
ConnectionManager::setConfig('default', $config);

// -----------------------------------------------------

// Connection aliasing needs to happen before migrations are run.
// Otherwise, table objects inside migrations would use the default datasource
ConnectionHelper::addTestAliases();

// Use migrations to build test database schema.
(new Migrator())->run();