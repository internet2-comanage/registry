<?php

declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use RuntimeException;

final class RegistrySetupTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    public function testRegistrySetupRunsSuccessfully(): void
    {
        $appDir = dirname(__DIR__, 3);
        $registryDir = dirname($appDir);
        $registryDir = getenv('COMANAGE_REGISTRY_DIR') ?: $registryDir;

        $adminGiven = getenv('COMANAGE_REGISTRY_ADMIN_GIVEN_NAME') ?: 'Admin';
        $adminFamily = getenv('COMANAGE_REGISTRY_ADMIN_FAMILY_NAME') ?: 'User';
        $adminUser = getenv('COMANAGE_REGISTRY_ADMIN_USERNAME') ?: 'admin';
        $salt = getenv('COMANAGE_REGISTRY_SECURITY_SALT') ?: 'phpunit-security-salt';

        $saltFile = $registryDir . '/local/config/security.salt';

        @mkdir(dirname($saltFile), 0775, true);
        @unlink($saltFile);
        file_put_contents($saltFile, $salt);

        $this->assertFileExists($saltFile, 'security.salt should exist prior to running setup');
        $this->assertSame($salt, file_get_contents($saltFile));

        // 1) Run database command
        $this->exec('database');
        $this->assertExitCode(0, 'bin/cake database should exit successfully');

        // 2) Run setup command
        $this->exec(sprintf(
            'setup --admin-given-name %s --admin-family-name %s --admin-username %s',
            $adminGiven,
            $adminFamily,
            $adminUser,
        ));
        $this->assertExitCode(0, 'bin/cake setup should exit successfully');

        // 3) Basic sanity checks
        $this->assertFileExists($saltFile, 'security.salt should exist after setup');
        $this->assertSame($salt, file_get_contents($saltFile), 'security.salt should remain the expected value');

        $connection = ConnectionManager::get('test');

        // Verify we can talk to the DB and it has tables.
        $tables = $connection->getSchemaCollection()->listTables();
        $this->assertNotEmpty($tables, 'Expected at least one table after running setup/database');

        // 4) Assert schema.json tables exist
        $schemaFile = $appDir . '/config/schema/schema.json';
        $this->assertFileExists($schemaFile, 'Expected schema.json to exist at config/schema/schema.json');

        $json = file_get_contents($schemaFile);
        if ($json === false) {
            throw new RuntimeException('Failed to read schema file: ' . $schemaFile);
    }

        $data = json_decode($json, true);
        $this->assertIsArray($data, 'schema.json did not decode into an array');
        $this->assertArrayHasKey('tables', $data, 'schema.json is missing the "tables" key');
        $this->assertIsArray($data['tables'], 'schema.json "tables" should be an object/map');

        $expectedTables = array_keys($data['tables']);
        $missing = array_values(array_diff($expectedTables, $tables));

        $this->assertSame(
            [],
            $missing,
            "Some tables from config/schema/schema.json are missing in the database.\n"
            . 'Missing: ' . implode(', ', $missing) . "\n"
            . 'DB_ENGINE=' . (getenv('DB_ENGINE') ?: '(not set)')
        );
    }
}
