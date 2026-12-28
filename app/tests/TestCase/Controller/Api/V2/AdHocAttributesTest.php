<?php
/**
 * COmanage Registry Ad Hoc Attributes Model Test (API v2)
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

use App\Model\Entity\AdHocAttribute;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2BootstrapTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2TestHelpersTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2MveaCommonTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AdHocAttribute::class)]
final class AdHocAttributesTest extends TestCase
{
  use IntegrationTestTrait;
  use ApiV2TestHelpersTrait;
  use ApiV2BootstrapTrait;
  use ApiV2MveaCommonTrait;

  private const ENDPOINT = '/api/v2/ad_hoc_attributes';
  private const MODEL = 'AdHocAttributes';
  private const RECORD = 'tag';

  private static int $sharedCoId;
  private static int $sharedPersonId;
  private static int $sharedAdHocAttributeId;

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

    /** @var \App\Model\Table\AdHocAttributesTable $AdHocAttributes */
    $AdHocAttributes = TableRegistry::getTableLocator()->get('AdHocAttributes');

    // Pick a real AdHocAttribute tied to a Person in this CO.
    $row = $AdHocAttributes->find()
      ->select([
        'ad_hoc_attribute_id' => 'AdHocAttributes.id',
        'person_id' => 'AdHocAttributes.person_id',
      ])
      ->contain(['People'])
      ->where([
        'AdHocAttributes.person_id IS NOT' => null,
        'People.co_id' => self::$sharedCoId,
      ])
      ->orderByAsc('AdHocAttributes.id')
      ->firstOrFail();

    self::$sharedPersonId = (int)$row->person_id;
    self::$sharedAdHocAttributeId = (int)$row->ad_hoc_attribute_id;
  }

  public function testCrudPostPutDeleteLifecycle(): void
  {
    $unique = bin2hex(random_bytes(6));

    // Based on your source data: ad_hoc_attributes.color = "Blue"
    $tag = "color-phpunit-{$unique}";
    $value = 'Blue';
    $updatedValue = "Blue-Updated-{$unique}";

    $this->runCrudPostPutDeleteLifecycle(
      inferTypePayload: fn(array $existing): array => [],

      buildPostRecord: fn(array $typePayload, int $personId): array => [
        'person_id' => $personId,
        'person_role_id' => null,
        'external_identity_id' => null,
        'external_identity_role_id' => null,
        'source_ad_hoc_attribute_id' => null,
        'tag' => $tag,
        'value' => $value,
        'frozen' => false,
      ],

      buildPutRecord: fn(int $createdId, int $personId): array => [
        'id' => $createdId,
        'person_id' => $personId,
        'value' => $updatedValue,
      ],

      findCreated: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByTag($records, (string)$postRecord[self::RECORD]),

      findUpdated: fn(array $records, array $putRecord): ?array =>
      $this->findRecordById($records, (int)$putRecord['id']),

      findOld: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByTagAndValue($records, (string)$postRecord['tag'], (string)$postRecord['value']),

      requireTypeId: false
    );
  }
}
