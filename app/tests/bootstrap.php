<?php
declare(strict_types=1);

use App\Application;
use Cake\Chronos\Chronos;
use Cake\Console\CommandRunner;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\ConnectionHelper;
use Cake\Utility\Security;

/**
 * Test runner bootstrap.
 *
 * This file must ensure the application is runnable in the same way as CI/ops:
 * - configure datasources (default + test) against the test DB
 * - clear caches
 * - apply Registry schema via `bin/cake database`
 */

require dirname(__DIR__) . '/vendor/autoload.php';

// Ensure Security salt is set for tests (needed by CSRF middleware, hashes, etc).
$salt = getenv('COMANAGE_REGISTRY_SECURITY_SALT_TEST') ?: 'ekNyTxsaZnbbYVBWyG2rvEcrobmLp7FX';
if (strlen($salt) < 32) {
  $salt = str_pad($salt, 32, 'x');
}
putenv('SECURITY_SALT=' . $salt);
$_ENV['SECURITY_SALT'] = $salt;
$_SERVER['SECURITY_SALT'] = $salt;

Security::setSalt($salt);
Configure::write('Security.salt', $salt);

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
  Configure::write('App.fullBaseUrl', 'http://localhost');
}

// Fixate now to avoid one-second-leap-issues
Chronos::setTestNow(Chronos::now());

require dirname(__DIR__) . '/config/bootstrap.php';

// Fixate sessionid early on (CLI)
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
// -----------------------------------------------------
$dbEngine = getenv('DB_ENGINE') ?: 'postgres';
//$dbEngine = getenv('DB_ENGINE') ?: 'mysql';

$testDbName = getenv('COMANAGE_REGISTRY_DATABASE_TEST') ?: 'registry_test';
$testDbUser = getenv('COMANAGE_REGISTRY_DATABASE_USER_TEST') ?: 'test_user';
$testDbPass = getenv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD_TEST') ?: 'test_password';

$host = getenv('COMANAGE_REGISTRY_DATABASE_HOST_TEST') ?: '127.0.0.1';

$portEnv = getenv('COMANAGE_REGISTRY_DATABASE_PORT_TEST') ?: '';
if ($portEnv !== '') {
  $port = (int)$portEnv;
} else {
  $port = 5432;
  //$port = $dbEngine === 'postgres' ? 5432 : 3306;
}

// Ensure all code sees consistent resolved env values
$setEnv('COMANAGE_REGISTRY_DATABASE_TEST', $testDbName);
$setEnv('COMANAGE_REGISTRY_DATABASE_HOST_TEST', $host);
$setEnv('COMANAGE_REGISTRY_DATABASE_PORT_TEST', (string)$port);
$setEnv('COMANAGE_REGISTRY_DATABASE_USER_TEST', $testDbUser);
$setEnv('COMANAGE_REGISTRY_DATABASE_USER_PASSWORD_TEST', $testDbPass);
$setEnv('COMANAGE_REGISTRY_DATABASE_PERSISTENT_TEST', 'false');

ConnectionManager::drop('test');
ConnectionManager::drop('default');

//if ($dbEngine === 'postgres') {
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
//}
//else {
//  // mysql or mariadb (CakePHP uses the MySQL driver for MariaDB)
//  $config = [
//    'className' => Connection::class,
//    'driver' => Mysql::class,
//    'persistent' => false,
//    'host' => $host,
//    'port' => $port,
//    'username' => $testDbUser,
//    'password' => $testDbPass,
//    'database' => $testDbName,
//    'encoding' => 'utf8mb4',
//    'timezone' => 'UTC',
//    'quoteIdentifiers' => true,
//  ];
//}

// Make both datasources point at the same test database.
// Most application code uses the `default` datasource.
ConnectionManager::setConfig('test', $config);
ConnectionManager::setConfig('default', $config);

// Connection aliasing needs to happen before schema is built.
// Otherwise, objects created during CLI commands might use the wrong datasource.
//ConnectionHelper::addTestAliases();

/**
 * Run a Cake CLI command in-process (no shelling out).
 *
 * @param list<string> $argv
 * @return int exit code
 */
$runCake = static function (array $argv): int {
    $app = new Application(dirname(__DIR__) . '/config');
    $runner = new CommandRunner($app);

    return $runner->run($argv);
};

// 1) Clear caches (matches: ./bin/cake cache clear_all)
$exit = $runCake(['bin/cake', 'cache', 'clear_all']);
if ($exit !== 0) {
    throw new \RuntimeException('Failed running: bin/cake cache clear_all (exit=' . $exit . ')');
}

// 2) Apply database schema (matches: ./bin/cake database)
$exit = $runCake(['bin/cake', 'database']);
if ($exit !== 0) {
    throw new \RuntimeException('Failed running: bin/cake database (exit=' . $exit . ')');
}