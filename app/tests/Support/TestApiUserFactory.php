<?php
declare(strict_types=1);

namespace App\Test\Support;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\ORM\TableRegistry;

final class TestApiUserFactory
{
  /**
   * Ensure a privileged API user exists (Active) and (optionally) has a fresh API key.
   *
   * Note: ApiUsersTable::beforeMarshal will namespace the username as "co_<coId>.<username>".
   *
   * @return array{
   *   api_user_id:int,
   *   co_id:int,
   *   username:string,
   *   api_key?:string
   * }
   */
  public static function ensurePrivilegedApiUserExists(
    ?int $coId = null,
    string $username = 'test-api',
    bool $withFreshApiKey = true,
    bool $privileged = true,
  ): array {
    $coId = $coId ?? TestCoFactory::ensureTestCoExists();

    /** @var \App\Model\Table\ApiUsersTable $ApiUsers */
    $ApiUsers = TableRegistry::getTableLocator()->get('ApiUsers');

    $namespacedUsername = 'co_' . $coId . '.' . $username;

    $existing = $ApiUsers->find()
      ->where(['username' => $namespacedUsername])
      ->first();

    if ($existing !== null) {
      $result = [
        'api_user_id' => (int)$existing->id,
        'co_id' => (int)$existing->co_id,
        'username' => (string)$existing->username,
      ];

      if ($withFreshApiKey) {
        $result['api_key'] = $ApiUsers->generateKey((int)$existing->id);
      }

      return $result;
    }

    $entity = $ApiUsers->newEntity([
      'co_id' => $coId,
      'username' => $username, // beforeMarshal will prefix with co_<id>.
      'status' => SuspendableStatusEnum::Active,
      'privileged' => $privileged,
    ]);

    // We don't disable validation because we want to catch schema/enum mismatches early.
    // We do disable rule checks since tests may run in parallel and uniqueness rules can be noisy.
    $ApiUsers->saveOrFail($entity, ['checkRules' => false]);

    $result = [
      'api_user_id' => (int)$entity->id,
      'co_id' => (int)$entity->co_id,
      'username' => (string)$entity->username,
    ];

    if ($withFreshApiKey) {
      $result['api_key'] = $ApiUsers->generateKey((int)$entity->id);
    }

    return $result;
  }
}
