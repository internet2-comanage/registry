<?php
/**
 * COmanage Registry Identifiers Model Test (API v2)
 *
 * Portions licensed to the University Corporation for Advanced Internet
 * Development, Inc. ("UCAID") under one or more contributor license agreements.
 * See the NOTICE file distributed with this work for additional information
 * regarding copyright ownership.
 *
 * UCAID licenses this file to you under the Apache License, Version 2.0
 * (the "License"); you may not use this file except in compliance with the
 * License. You may obtain a copy of the License at:
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V2;

use App\Lib\Enum\GroupTypeEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\Identifier;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2BootstrapTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2MveaCommonTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2TestHelpersTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Identifier::class)]
final class IdentifiersTest extends TestCase
{
  use IntegrationTestTrait;
  use ApiV2TestHelpersTrait;
  use ApiV2BootstrapTrait;
  use ApiV2MveaCommonTrait;

  private const ENDPOINT = '/api/v2/identifiers';
  private const MODEL = 'Identifiers';
  private const RECORD = 'identifier';

  private static int $sharedCoId;
  private static int $sharedPersonId;

  private static int $sharedGroupId;
  private static int $sharedGroupIdentifierTypeId;
  private static string $sharedGroupIdentifierValue;

  private static string $apiUsernameLocal;
  private static string $apiKeyLocal;

  private int $testCoId;
  private int $testPersonId;

  public static function setUpBeforeClass(): void
  {
    parent::setUpBeforeClass();

    $ctx = self::bootstrapApiV2Context();

    self::$apiUsernameLocal = (string)$ctx['username'];
    self::$apiKeyLocal = (string)$ctx['api_key'];
    self::$sharedCoId = (int)$ctx['co_id'];

    if (!empty(self::$sharedPersonId)) {
      return;
    }

    /** @var \App\Model\Table\IdentifiersTable $Identifiers */
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    // Pick a real Person ID that has at least one Identifier in this CO.
    $row = $Identifiers->find()
      ->select(['person_id' => 'Identifiers.person_id'])
      ->contain(['People'])
      ->where([
        'Identifiers.person_id IS NOT' => null,
        'People.co_id' => self::$sharedCoId,
      ])
      ->orderByAsc('Identifiers.id')
      ->firstOrFail();

    self::$sharedPersonId = (int)$row->person_id;

    // Deterministic prerequisites for lookupGroup():
    // Create a new Standard Group in this CO and attach a new active Identifier to it.
    /** @var \App\Model\Table\GroupsTable $Groups */
    $Groups = TableRegistry::getTableLocator()->get('Groups');

    /** @var \App\Model\Table\TypesTable $Types */
    $Types = TableRegistry::getTableLocator()->get('Types');

    $typeRow = $Types->find()
      ->select(['id' => 'Types.id'])
      ->where([
        'Types.co_id' => self::$sharedCoId,
        'Types.attribute' => 'Identifiers.type',
        'Types.status' => SuspendableStatusEnum::Active,
      ])
      ->orderByAsc('Types.id')
      ->firstOrFail();

    self::$sharedGroupIdentifierTypeId = (int)$typeRow->id;

    $unique = bin2hex(random_bytes(6));

    $group = $Groups->newEntity([
      'co_id' => self::$sharedCoId,
      'cou_id' => null,
      'owners_group_id' => null,
      'parent_id' => null,
      'name' => 'phpunit-identifiers-lookupgroup-' . $unique,
      'description' => 'PHPUnit: group for IdentifiersTable::lookupGroup() test',
      'open' => false,
      'status' => SuspendableStatusEnum::Active,
      'group_type' => GroupTypeEnum::Standard,
    ]);

    $Groups->saveOrFail($group, ['archive' => false]);
    self::$sharedGroupId = (int)$group->id;

    self::$sharedGroupIdentifierValue = 'phpunit-groupid-' . $unique;

    $identifierEntity = $Identifiers->newEntity([
      'type_id' => self::$sharedGroupIdentifierTypeId,
      'provisioning_target_id' => null,
      'person_id' => null,
      'external_identity_id' => null,
      'group_id' => self::$sharedGroupId,
      'source_identifier_id' => null,
      'identifier' => self::$sharedGroupIdentifierValue,
      'login' => false,
      'status' => SuspendableStatusEnum::Active,
      'frozen' => false,
    ]);

    $Identifiers->saveOrFail($identifierEntity);
  }

  public function testCrudPostPutDeleteLifecycle(): void
  {
    $unique = bin2hex(random_bytes(6));

    $identifier = "phpunit-identifiers-{$unique}";
    $updatedIdentifier = "phpunit-identifiers-{$unique}-updated";

    $this->runCrudPostPutDeleteLifecycle(
      inferTypePayload: fn(array $existing): array => $this->inferTypePayloadFromExistingRecord($existing),

      buildPostRecord: fn(array $typePayload, int $personId): array => [
        'type_id' => (int)$typePayload['type_id'],
        'person_id' => $personId,
        'group_id' => null,
        'external_identity_id' => null,
        'source_identifier_id' => null,
        'identifier' => $identifier,
        'login' => false,
        // be explicit: API payloads for Identifiers often expect status
        'status' => 'A',
        'frozen' => false,
      ],

      buildPutRecord: fn(int $createdId, int $personId): array => [
        'id' => $createdId,
        'person_id' => $personId,
        'identifier' => $updatedIdentifier,
        'login' => true,
      ],

      findCreated: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByIdentifier($records, (string)$postRecord['identifier']),

      findUpdated: fn(array $records, array $putRecord): ?array =>
      $this->findRecordByIdentifier($records, (string)$putRecord['identifier']),

      findOld: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByIdentifier($records, (string)$postRecord['identifier']),
    );
  }

  public function testRuleUniqueIdentifierRejectsDuplicateForSamePersonAndType(): void
  {
    $before = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNotEmpty($before, 'Need at least one existing record for type inference');

    $typePayload = $this->inferTypePayloadFromExistingRecord($before);
    $this->assertArrayHasKey('type_id', $typePayload, 'Could not infer type_id for Identifiers payload');

    $unique = bin2hex(random_bytes(6));
    $identifier = "phpunit-dup-{$unique}";

    $postRecord = [
      'type_id' => (int)$typePayload['type_id'],
      'person_id' => $this->testPersonId,
      'group_id' => null,
      'external_identity_id' => null,
      'source_identifier_id' => null,
      'identifier' => $identifier,
      'login' => false,
      'status' => 'A',
      'frozen' => false,
    ];

    // 1) Create the Identifier
    $this->postJson(self::ENDPOINT, [self::MODEL => [$postRecord]]);
    $this->assertResponseOk();

    $afterFirst = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertSame(
      1,
      $this->countRecordsByIdentifier($afterFirst, $identifier),
      'Expected exactly one record after first POST'
    );

    // 2) Duplicate attempt: some API paths may still return 200; assert invariant instead.
    $this->postJson(self::ENDPOINT, [self::MODEL => [$postRecord]]);

    $afterSecond = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertSame(
      1,
      $this->countRecordsByIdentifier($afterSecond, $identifier),
      'AR-Identifier-2: expected duplicate POST not to create a second Identifier for same person/type'
    );
  }

  public function testLookupMethodsFindNewlyCreatedLoginIdentifierForPerson(): void
  {
    $before = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNotEmpty($before, 'Need at least one existing record for type inference');

    $typePayload = $this->inferTypePayloadFromExistingRecord($before);
    $this->assertArrayHasKey('type_id', $typePayload, 'Could not infer type_id for Identifiers payload');

    $typeId = (int)$typePayload['type_id'];

    $unique = bin2hex(random_bytes(6));
    $identifier = "phpunit-login-{$unique}";

    $postRecord = [
      'type_id' => $typeId,
      'person_id' => $this->testPersonId,
      'group_id' => null,
      'external_identity_id' => null,
      'source_identifier_id' => null,
      'identifier' => $identifier,
      'login' => true,
      'status' => 'A',
      'frozen' => false,
    ];

    $this->postJson(self::ENDPOINT, [self::MODEL => [$postRecord]]);
    $this->assertResponseOk();

    /** @var \App\Model\Table\IdentifiersTable $Identifiers */
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    $this->assertSame($this->testPersonId, $Identifiers->lookupPerson($typeId, $identifier));
    $this->assertSame($this->testPersonId, $Identifiers->lookupPersonByLogin($this->testCoId, $identifier));
    $this->assertSame($this->testPersonId, (int)$Identifiers->lookupPersonForLogin($identifier, $this->testCoId));
  }

  public function testLookupGroupFindsAnExistingActiveGroupIdentifierWhenAvailable(): void
  {
    /** @var \App\Model\Table\IdentifiersTable $Identifiers */
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    $this->assertSame(
      self::$sharedGroupId,
      $Identifiers->lookupGroup(self::$sharedGroupIdentifierTypeId, self::$sharedGroupIdentifierValue)
    );
  }

  /**
   * @param array<int, array<string, mixed>> $records
   */
  private function countRecordsByIdentifier(array $records, string $identifier): int
  {
    $n = 0;

    foreach ($records as $rec) {
      if (!is_array($rec)) {
        continue;
      }

      if (
        isset($rec['identifier'])
        && is_string($rec['identifier'])
        && $rec['identifier'] === $identifier
      ) {
        $n++;
      }
    }

    return $n;
  }
}
