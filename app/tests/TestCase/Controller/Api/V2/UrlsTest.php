<?php
/**
 * COmanage Registry Urls Model Test (API v2)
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

use App\Model\Entity\Url;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2BootstrapTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2TestHelpersTrait;
use App\Test\TestCase\Controller\Api\V2\Trait\ApiV2MveaCommonTrait;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(Url::class)]
final class UrlsTest extends TestCase
{
  use IntegrationTestTrait;
  use ApiV2TestHelpersTrait;
  use ApiV2BootstrapTrait;
  use ApiV2MveaCommonTrait;

  private const ENDPOINT = '/api/v2/urls';
  private const MODEL = 'Urls';
  private const RECORD = 'url';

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

    /** @var \App\Model\Table\UrlsTable $Urls */
    $Urls = TableRegistry::getTableLocator()->get('Urls');

    // Pick a real Person ID that has at least one Url in this CO.
    $row = $Urls->find()
      ->select(['person_id' => 'Urls.person_id'])
      ->contain(['People'])
      ->where([
        'Urls.person_id IS NOT' => null,
        'People.co_id' => self::$sharedCoId,
      ])
      ->orderByAsc('Urls.id')
      ->firstOrFail();

    self::$sharedPersonId = (int)$row->person_id;
  }

  public function testCrudPostPutDeleteLifecycle(): void
  {
    $unique = bin2hex(random_bytes(6));

    $newUrl = "https://example.org/phpunit/urls/{$unique}";
    $updatedUrl = "https://example.org/phpunit/urls/{$unique}/updated";

    $this->runCrudPostPutDeleteLifecycle(
      inferTypePayload: fn(array $existing): array => $this->inferTypePayloadFromExistingRecord($existing),

      buildPostRecord: fn(array $typePayload, int $personId): array => [
        'type_id' => (int)$typePayload['type_id'],
        'person_id' => $personId,
        'person_role_id' => null,
        'external_identity_id' => null,
        'external_identity_role_id' => null,
        'source_url_id' => null,
        'url' => $newUrl,
        'description' => null,
        'frozen' => false,
      ],

      buildPutRecord: fn(int $createdId, int $personId): array => [
        'id' => $createdId,
        'person_id' => $personId,
        'url' => $updatedUrl,
      ],

      findCreated: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByUrl($records, (string)$postRecord['url']),

      findUpdated: fn(array $records, array $putRecord): ?array =>
      $this->findRecordByUrl($records, (string)$putRecord['url']),

      findOld: fn(array $records, array $postRecord): ?array =>
      $this->findRecordByUrl($records, (string)$postRecord['url']),
    );
  }
}