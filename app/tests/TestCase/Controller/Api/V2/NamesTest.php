<?php
/**
 * COmanage Registry Names Model Test (API v2)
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

use App\Model\Entity\Name;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2BootstrapTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2TestHelpersTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2MveaCommonTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Name::class)]
final class NamesTest extends TestCase
{
  use IntegrationTestTrait;
  use ApiV2TestHelpersTrait;
  use ApiV2BootstrapTrait;
  use ApiV2MveaCommonTrait;

  private const ENDPOINT = '/api/v2/names';
  private const MODEL = 'Names';
  private const RECORD = 'given';

  private static int $sharedCoId;
  private static int $sharedPersonId;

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

    /** @var \App\Model\Table\NamesTable $Names */
    $Names = TableRegistry::getTableLocator()->get('Names');

    // Pick a real Person ID that has at least one Name in this CO.
    $row = $Names->find()
      ->select(['person_id' => 'Names.person_id'])
      ->contain(['People'])
      ->where([
        'Names.person_id IS NOT' => null,
        'People.co_id' => self::$sharedCoId,
      ])
      ->orderByAsc('Names.id')
      ->firstOrFail();

    self::$sharedPersonId = (int)$row->person_id;
  }

  public function testCrudPostPutDeleteLifecycle(): void
  {
    $unique = bin2hex(random_bytes(6));

    $given = 'PHPUnitGiven' . $unique;
    $family = 'PHPUnitFamily' . $unique;

    $updatedGiven = 'PHPUnitGiven' . $unique . 'Updated';
    $updatedFamily = 'PHPUnitFamily' . $unique . 'Updated';

    $this->runCrudPostPutDeleteLifecycle(
      inferTypePayload: fn(array $existing): array => $this->inferTypePayloadFromExistingRecord($existing),

      buildPostRecord: fn(array $typePayload, int $personId): array => [
        'type_id' => (int)$typePayload['type_id'],
        'person_id' => $personId,
        'external_identity_id' => null,
        'source_name_id' => null,
        'primary_name' => false,
        'given' => $given,
        'family' => $family,
        'middle' => null,
        'honorific' => null,
        'suffix' => null,
        'language' => null,
        'display_name' => null,
        'frozen' => false,
      ],

      buildPutRecord: fn(int $createdId, int $personId): array => [
        'id' => $createdId,
        'person_id' => $personId,
        'given' => $updatedGiven,
        'family' => $updatedFamily,
      ],

      findCreated: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByGivenFamily($records, (string)$postRecord['given'], (string)$postRecord['family']),

      findUpdated: fn(array $records, array $putRecord): ?array =>
      $this->findRecordByGivenFamily($records, (string)$putRecord['given'], (string)$putRecord['family']),

      findOld: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByGivenFamily($records, (string)$postRecord['given'], (string)$postRecord['family']),
    );
  }

  public function testPersonHasExactlyOnePrimaryName(): void
  {
    $records = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNotEmpty($records, 'Expected at least one name for the person');

    $primary = [];
    foreach ($records as $rec) {
      if (!is_array($rec)) {
        continue;
      }

      // API JSON may encode booleans as true/false, or "1"/"0".
      $isPrimary = false;
      if (array_key_exists('primary_name', $rec)) {
        $v = $rec['primary_name'];
        $isPrimary = ($v === true) || ($v === 1) || ($v === '1') || ($v === 'true');
      }

      if ($isPrimary) {
        $primary[] = $rec;
      }
    }

    $this->assertCount(
      1,
      $primary,
      'AR-Name-1: a Person must have exactly one Primary Name at all times'
    );

    /** @var \App\Model\Table\NamesTable $Names */
    $Names = TableRegistry::getTableLocator()->get('Names');

    $primaryEntity = $Names->primaryName($this->testPersonId, 'person');
    $this->assertSame($this->testPersonId, (int)$primaryEntity->person_id);
    $this->assertTrue((bool)$primaryEntity->primary_name);
  }

  public function testPrimaryNameSwitchingUnsetsOtherPrimary(): void
  {
    // Baseline
    $before = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNotEmpty($before);

    $typePayload = $this->inferTypePayloadFromExistingRecord($before);
    $this->assertArrayHasKey('type_id', $typePayload, 'Could not infer type_id for Names payload');

    $oldPrimary = $this->findPrimaryRecord($before);
    $this->assertNotNull($oldPrimary, 'Expected an existing primary name');
    $oldPrimaryId = (int)$oldPrimary['id'];

    $unique = bin2hex(random_bytes(6));

    // 1) POST: create a new non-primary name
    $postRecord = [
      'type_id' => (int)$typePayload['type_id'],
      'person_id' => $this->testPersonId,
      'external_identity_id' => null,
      'source_name_id' => null,
      'primary_name' => false,
      'given' => 'PHPUnitGiven' . $unique,
      'family' => 'PHPUnitFamily' . $unique,
      'middle' => null,
      'honorific' => null,
      'suffix' => null,
      'language' => null,
      'display_name' => null,
      'frozen' => false,
    ];

    $postPayload = [
      'Names' => [
        $postRecord,
      ],
    ];

    $this->postJson('/api/v2/names', $postPayload);
    $this->assertResponseOk();

    $createdId = $this->extractIdFromLastResponse();
    if ($createdId === null) {
      $afterCreate = $this->indexRecordsForPerson($this->testPersonId);
      $created = $this->findRecordByGivenFamily(
        $afterCreate,
        (string)$postRecord['given'],
        (string)$postRecord['family']
      );
      $this->assertNotNull($created, 'POST succeeded but new name was not found in index');
      $createdId = (int)$created['id'];
    }

    // 2) PUT: mark the new name as primary
    $putPayload = [
      'Names' => [
        'id' => $createdId,
        'person_id' => $this->testPersonId,
        'primary_name' => true,
      ],
    ];

    $this->putJson('/api/v2/names/' . $createdId, $putPayload);
    $this->assertResponseOk();

    // Verify exactly one primary, and it's the new one (and old one is not primary).
    $after = $this->indexRecordsForPerson($this->testPersonId);

    $primary = $this->findPrimaryRecord($after);
    $this->assertNotNull($primary, 'No primary name found after switching primary');
    $this->assertSame($createdId, (int)$primary['id'], 'Expected the newly updated name to be primary');

    $old = $this->findRecordById($after, $oldPrimaryId);
    $this->assertNotNull($old, 'Old primary name missing after update');
    $this->assertFalse($this->truthy($old['primary_name'] ?? null), 'Old primary name is still marked primary');

    $this->assertSame(
      1,
      $this->countPrimaryRecords($after),
      'Expected exactly one primary name after switching'
    );
  }

  /**
   * @param array<int, array<string, mixed>> $records
   */
  private function countPrimaryRecords(array $records): int
  {
    $n = 0;
    foreach ($records as $rec) {
      if (!is_array($rec)) {
        continue;
      }
      if ($this->truthy($rec['primary_name'] ?? null)) {
        $n++;
      }
    }
    return $n;
  }

  /**
   * @param array<int, array<string, mixed>> $records
   */
  private function findPrimaryRecord(array $records): ?array
  {
    foreach ($records as $rec) {
      if (is_array($rec) && $this->truthy($rec['primary_name'] ?? null)) {
        return $rec;
      }
    }

    return null;
  }

  private function truthy(mixed $v): bool
  {
    return ($v === true) || ($v === 1) || ($v === '1') || ($v === 'true');
  }

  /**
   * @param array<int, array<string, mixed>> $records
   */
  private function findRecordByGivenFamily(array $records, string $given, string $family): ?array
  {
    foreach ($records as $rec) {
      if (!is_array($rec)) {
        continue;
      }

      if (
        isset($rec['given'], $rec['family'])
        && is_string($rec['given'])
        && is_string($rec['family'])
        && $rec['given'] === $given
        && $rec['family'] === $family
      ) {
        return $rec;
      }
    }

    return null;
  }
}
