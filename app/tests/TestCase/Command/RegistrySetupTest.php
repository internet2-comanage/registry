<?php

declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[Group('registry-setup')]
#[CoversClass('SetupCommand')]
final class RegistrySetupTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    public function testRegistrySetupRunsSuccessfully(): void
    {
        $appDir = dirname(__DIR__, 3);

        $adminGiven = getenv('COMANAGE_REGISTRY_ADMIN_GIVEN_NAME') ?: 'Admin';
        $adminFamily = getenv('COMANAGE_REGISTRY_ADMIN_FAMILY_NAME') ?: 'User';
        $adminUser = getenv('COMANAGE_REGISTRY_ADMIN_USERNAME') ?: 'admin';

        // The test bootstrap already sets the Security salt and prepares the test DB schema.
        // Here we only validate that the setup command can run successfully.
        $this->exec(sprintf(
            'setup --admin-given-name %s --admin-family-name %s --admin-username %s',
            $adminGiven,
            $adminFamily,
            $adminUser,
        ));
        $this->assertExitCode(0, 'bin/cake setup should exit successfully');

        $connection = ConnectionManager::get('default');

        // Verify we can talk to the DB and it has tables.
        $tables = $connection->getSchemaCollection()->listTables();
        $this->assertNotEmpty($tables, 'Expected at least one table in the test database');

        // Assert schema.json tables exist in the DB.
        $schemaFile = $appDir . '/config/schema/schema.json';
        $this->assertFileExists($schemaFile, 'Expected schema.json to exist at config/schema/schema.json');

        $json = file_get_contents($schemaFile);
        $this->assertNotFalse($json, 'Failed to read schema file: ' . $schemaFile);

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
