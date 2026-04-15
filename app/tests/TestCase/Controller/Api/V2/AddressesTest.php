<?php
/**
 * COmanage Registry Addresses Model Test (API v2)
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

use App\Model\Entity\Address;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2BootstrapTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2TestHelpersTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2MveaCommonTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Address::class)]
final class AddressesTest extends TestCase
{
  use IntegrationTestTrait;
  use ApiV2TestHelpersTrait;
  use ApiV2BootstrapTrait;
  use ApiV2MveaCommonTrait;

  private const ENDPOINT = '/api/v2/addresses';
  private const MODEL = 'Addresses';
  private const RECORD = 'street';


  private static int $sharedCoId;
  private static int $sharedPersonId;
  private static int $sharedAddressId;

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

    /** @var \App\Model\Table\AddressesTable $Addresses */
    $Addresses = TableRegistry::getTableLocator()->get('Addresses');

    // Pick a real Address tied to a Person in this CO.
    $row = $Addresses->find()
      ->select([
        'address_id' => 'Addresses.id',
        'person_id' => 'Addresses.person_id',
      ])
      ->contain(['People'])
      ->where([
        'Addresses.person_id IS NOT' => null,
        'People.co_id' => self::$sharedCoId,
      ])
      ->orderByAsc('Addresses.id')
      ->firstOrFail();

    self::$sharedPersonId = (int)$row->person_id;
    self::$sharedAddressId = (int)$row->address_id;
  }

  public function testCrudPostPutDeleteLifecycle(): void
  {
    $unique = bin2hex(random_bytes(6));

    $description = "phpunit-addresses-{$unique}";

    $updatedStreet = "PHPUnit Street {$unique} Updated";
    $updatedRoom = "Room {$unique} Updated";

    $this->runCrudPostPutDeleteLifecycle(
      inferTypePayload: fn(array $existing): array => $this->inferTypePayloadFromExistingRecord($existing),

      buildPostRecord: fn(array $typePayload, int $personId): array => [
        'type_id' => (int)$typePayload['type_id'],
        'person_id' => $personId,
        'person_role_id' => null,
        'external_identity_id' => null,
        'external_identity_role_id' => null,
        'source_address_id' => null,
        'street' => "PHPUnit Street {$unique}",
        'room' => "Room {$unique}",
        'locality' => 'Testville',
        'state' => 'TS',
        'postal_code' => '12345',
        'country' => 'US',
        'description' => $description,
        'language' => null,
        'frozen' => false,
      ],

      buildPutRecord: fn(int $createdId, int $personId): array => [
        'id' => $createdId,
        'person_id' => $personId,
        'street' => $updatedStreet,
        'room' => $updatedRoom,
      ],

      findCreated: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByDescription($records, (string)$postRecord['description']),

      findUpdated: fn(array $records, array $putRecord): ?array =>
      $this->findRecordById($records, (int)$putRecord['id']),

      findOld: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByStreet($records, (string)$postRecord['street']),
    );
  }
}
