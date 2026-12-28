<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\PluginCommand;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[Group('registry-available-plugins')]
#[CoversClass(PluginCommand::class)]
final class PluginCommandTest extends TestCase
{
  use ConsoleIntegrationTestTrait;

  private const AVAILABLE_PLUGINS_PATH = ROOT . DS . 'availableplugins';

    public function testActivateAllAvailablePluginsViaConsoleCommand(): void
  {
    $available = $this->listAvailablePlugins(self::AVAILABLE_PLUGINS_PATH);

    $this->assertNotEmpty(
      $available,
      'No plugins found under ' . self::AVAILABLE_PLUGINS_PATH . ' (is the path correct in this environment?).'
    );

    /** @var \App\Model\Table\PluginsTable $Plugins */
    $Plugins = TableRegistry::getTableLocator()->get('Plugins');

    // Ensure filesystem state is reflected in DB before invoking the command.
    $Plugins->syncPluginRegistry();

    $connection = ConnectionManager::get('default');
    $schemaCollection = $connection->getSchemaCollection();

    foreach ($available as $pluginName) {
      // Run the actual console command (what you’d run as: ./bin/cake plugin --action activate --plugin X)
      $this->exec(sprintf('plugin --action activate --plugin %s', $pluginName));
      $this->assertExitCode(0);

      // Confirm plugin row is Active after the command ran.
      $pluginRow = $Plugins->find()
        ->where(['plugin' => $pluginName])
        ->firstOrFail();

      // Adjust this value if your enum stores something other than 'A' for Active.
      $this->assertSame(
        'A',
        (string)$pluginRow->status,
        "Plugin {$pluginName} did not transition to Active status"
      );

      // If the plugin declares tables in config/plugin.json, verify they exist.
      $expectedTables = $this->readExpectedTablesFromPluginJson($pluginName);

      fwrite(
        STDERR,
        "[registry-available-plugins] PLUGIN={$pluginName} expectedTables(from plugin.json)="
        . json_encode($expectedTables)
        . PHP_EOL
      );

      if ($expectedTables === []) {
        fwrite(
          STDERR,
          "[registry-available-plugins] PLUGIN={$pluginName} has no declared schema tables in plugin.json (skipping existence checks)"
          . PHP_EOL
        );
        continue;
      }

      $existingTablesRaw = $schemaCollection->listTables();

      fwrite(
        STDERR,
        "[registry-available-plugins] PLUGIN={$pluginName} existingTables(DB count="
        . count($existingTablesRaw)
        . ")="
        . json_encode($existingTablesRaw)
        . PHP_EOL
      );

      $existingTables = array_map(
        static fn(string $t): string => strtolower($t),
        $existingTablesRaw
      );

      foreach ($expectedTables as $table) {
        $normalized = strtolower($table);

        fwrite(
          STDERR,
          "[registry-available-plugins] PLUGIN={$pluginName} checking DB table existence: expected='{$table}' normalized='{$normalized}'"
          . PHP_EOL
        );

        $this->assertContains(
          $normalized,
          $existingTables,
          "After activating {$pluginName}, expected DB table '{$table}' to exist"
        );
      }
    }
  }

  /**
   * @return list<string> plugin directory names (eg "Transmogrify")
   */
  private function listAvailablePlugins(string $path): array
  {
    if (!is_dir($path)) {
      return [];
    }

    $dirs = [];
    $dh = opendir($path);
    if ($dh === false) {
      return [];
    }

    try {
      while (($entry = readdir($dh)) !== false) {
        if ($entry === '.' || $entry === '..' || $entry === '.DS_Store') {
          continue;
        }

        $full = $path . DS . $entry;
        if (is_dir($full)) {
          $dirs[] = $entry;
        }
      }
    } finally {
      closedir($dh);
    }

    sort($dirs);
    return $dirs;
  }

  /**
   * Attempts to parse config/plugin.json and extract schema table names.
   *
   * Supports the common pattern:
   * {
   *   "schema": {
   *     "tables": {
   *       "my_table": { ... },
   *       "my_other_table": { ... }
   *     }
   *   }
   * }
   *
   * @return list<string> table names
   */
  private function readExpectedTablesFromPluginJson(string $pluginName): array
  {
    $jsonPath = self::AVAILABLE_PLUGINS_PATH
      . DS . $pluginName
      . DS . 'config'
      . DS . 'plugin.json';

    if (!is_readable($jsonPath)) {
      return [];
    }

    $raw = file_get_contents($jsonPath);
    if ($raw === false || $raw === '') {
      return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
      return [];
    }

    $schema = $decoded['schema'] ?? null;
    if (!is_array($schema)) {
      return [];
    }

    $tables = $schema['tables'] ?? null;
    if (!is_array($tables)) {
      return [];
    }

    $names = array_keys($tables);
    $names = array_values(array_filter($names, static fn($t) => is_string($t) && $t !== ''));

    sort($names);
    return $names;
  }
}