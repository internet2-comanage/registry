<?php
/**
 * API v2 test bootstrap helpers (shared across Api/V2 controller tests).
 */

declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V2\Trait;

use App\Test\Support\TestApiUserFactory;
use App\Test\Support\TestCoFactory;
use App\Test\Support\TestFileConnectorFactory;

trait ApiV2BootstrapTrait
{
  private static bool $apiV2Bootstrapped = false;

  private static int $apiV2SharedCoId;
  private static string $apiV2SharedApiUsername;
  private static string $apiV2SharedApiKey;

  /**
   * Bootstrap common API v2 test prerequisites once per test class.
   *
   * @return array{co_id:int, username:string, api_key:string}
   */
  protected static function bootstrapApiV2Context(): array
  {
    if (self::$apiV2Bootstrapped) {
      return [
        'co_id' => self::$apiV2SharedCoId,
        'username' => self::$apiV2SharedApiUsername,
        'api_key' => self::$apiV2SharedApiKey,
      ];
    }

    // Ensure at least one CO exists for test context.
    TestCoFactory::ensureTestCoExists();

    // Ensure FileConnector EIS data is installed and synced (idempotent + cached).
    $installed = TestFileConnectorFactory::ensureSyncedDataInstalled();
    $coId = (int)$installed['co_id'];

    // Create a privileged API user for this CO and generate a key we can use for requests.
    $api = TestApiUserFactory::ensurePrivilegedApiUserExists(
      coId: $coId,
      username: 'test-api-priv',
    );

    self::$apiV2SharedCoId = (int)$api['co_id'];
    self::$apiV2SharedApiUsername = (string)$api['username'];
    self::$apiV2SharedApiKey = (string)$api['api_key'];

    self::$apiV2Bootstrapped = true;

    return [
      'co_id' => self::$apiV2SharedCoId,
      'username' => self::$apiV2SharedApiUsername,
      'api_key' => self::$apiV2SharedApiKey,
    ];
  }
}
