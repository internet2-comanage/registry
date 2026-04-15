<?php
/**
 * Common API v2 MVEA test behavior (setUp + basic index test).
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

namespace App\Test\TestCase\Controller\Api\V2\Trait;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Common trait providing shared functionality for API v2 MVEA tests.
 *
 * This trait encapsulates setup logic, shared test cases, and common utilities
 * to facilitate testing of API endpoints in the MVEA context. It includes methods
 * for performing HTTP requests, validating JSON responses, extracting records,
 * and managing authentication credentials.
 */
trait ApiV2MveaCommonTrait
{

  protected function setUp(): void
  {
    parent::setUp();

    $this->testCoId = self::$sharedCoId;
    $this->testPersonId = self::$sharedPersonId;

    $this->setApiAuthCredentials(self::$apiUsernameLocal, self::$apiKeyLocal);
  }

  public function testIndexGetByPersonId(): void
  {
    if (!defined('static::ENDPOINT')) {
      throw new \LogicException('Define ENDPOINT constant in the test class, eg private const ENDPOINT = \'/api/v2/names\';');
    }

    /** @var string $endpoint */
    $endpoint = static::ENDPOINT;

    $this->getJson($endpoint, ['person_id' => $this->testPersonId]);

    $this->assertResponseOk();
    $this->assertContentType('application/json');

    $raw = (string)$this->_response->getBody();
    $this->assertNotSame('', trim($raw), 'Empty response body');

    $json = json_decode($raw, true);
    $this->assertIsArray($json, 'Response is not valid JSON');

    // Each test class can keep its own extractRecords() implementation since the
    // JSON envelope keys vary by model.
    $records = $this->extractRecords($json);
    $this->assertNotEmpty($records, 'No records found in response JSON');

    foreach ($records as $rec) {
      if (is_array($rec) && array_key_exists('person_id', $rec)) {
        $this->assertSame($this->testPersonId, (int)$rec['person_id']);
      }
    }
  }

  #[DataProvider('maskedUnauthorizedAccessProvider')]
  public function testPrivilegedApiUserGets401ForNonexistentOrOtherCoResources(string $url): void
  {
    $this->configRequest([
      'headers' => [
        'Accept' => 'application/json',
      ],
    ]);

    $this->get($url);

    $this->assertResponseCode(401);
    $raw = (string)$this->_response->getBody();
    $this->assertNotSame('', trim($raw), 'Expected a response body with an error message');

    $json = json_decode($raw, true);
    $this->assertIsArray($json, 'Expected JSON error response');

    $foundMessage = null;

    if (isset($json['error']) && is_string($json['error'])) {
      $foundMessage = $json['error'];
    } elseif (isset($json['message']) && is_string($json['message'])) {
      $foundMessage = $json['message'];
    } else {
      foreach ($json as $v) {
        if (is_string($v) && stripos($v, 'authentication') !== false) {
          $foundMessage = $v;
          break;
        }
      }
    }

    $this->assertNotNull($foundMessage, 'No error message found in response JSON');
    $this->assertSame('Authentication Failed', trim($foundMessage));
  }


  /**
   * Generic MVEA CRUD lifecycle helper: POST -> PUT -> DELETE (and verify via index).
   *
   * The test class must define:
   * - ENDPOINT (string)
   * - MODEL (string) JSON envelope key, eg 'Names'
   *
   * Callers provide callbacks to build payloads and locate records in index output.
   *
   * For many MVEAs, a type_id is required for POST (eg Names, EmailAddresses, TelephoneNumbers).
   * For others (eg AdHocAttributes), there is no type_id. Set $requireTypeId=false for those.
   *
   * @param callable(array<int, array<string, mixed>>): array<string, mixed> $inferTypePayload
   * @param callable(array<string, mixed>, int): array<string, mixed> $buildPostRecord
   *        fn($typePayload, $personId) => record array (fields for a single record)
   * @param callable(int, int): array<string, mixed> $buildPutRecord
   *        fn($createdId, $personId) => record array (fields for a single record)
   * @param callable(array<int, array<string, mixed>>, array<string, mixed>): (array<string, mixed>|null) $findCreated
   *        fn($records, $postRecord) => record|null
   * @param callable(array<int, array<string, mixed>>, array<string, mixed>): (array<string, mixed>|null) $findUpdated
   *        fn($records, $putRecord) => record|null
   * @param callable(array<int, array<string, mixed>>, array<string, mixed>): (array<string, mixed>|null) $findOld
   *        fn($records, $postRecord) => record|null (should return null after update)
   */
  protected function runCrudPostPutDeleteLifecycle(
    callable $inferTypePayload,
    callable $buildPostRecord,
    callable $buildPutRecord,
    callable $findCreated,
    callable $findUpdated,
    callable $findOld,
    bool $requireTypeId = true
  ): void {
    $before = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNotEmpty($before, 'Need at least one existing record for type inference');

    $typePayload = $inferTypePayload($before);
    $this->assertIsArray($typePayload);

    if ($requireTypeId) {
      $this->assertArrayHasKey('type_id', $typePayload, 'Could not infer type_id for payload');
    }

    $postRecord = $buildPostRecord($typePayload, $this->testPersonId);

    $postPayload = [
      static::MODEL => [
        $postRecord,
      ],
    ];

    $this->postJson(static::ENDPOINT, $postPayload);
    $this->assertResponseOk();

    $createdId = $this->extractIdFromLastResponse();
    if ($createdId === null) {
      $afterCreate = $this->indexRecordsForPerson($this->testPersonId);
      $created = $findCreated($afterCreate, $postRecord);
      $this->assertNotNull($created, 'POST succeeded but created record was not found in index');
      $this->assertArrayHasKey('id', $created);
      $createdId = (int)$created['id'];
    }

    // Verify created via index
    $afterCreate = $this->indexRecordsForPerson($this->testPersonId);
    $created = $this->findRecordById($afterCreate, $createdId);
    $this->assertNotNull($created, 'New record not present in index after POST');

    // PUT
    $putRecord = $buildPutRecord($createdId, $this->testPersonId);

    $putPayload = [
      static::MODEL => $putRecord,
    ];

    $this->putJson(static::ENDPOINT . '/' . $createdId, $putPayload);
    $this->assertResponseOk();

    // Verify updated via index
    $afterUpdate = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNull(
      $findOld($afterUpdate, $postRecord),
      'Old record still present in index after PUT'
    );

    $updated = $findUpdated($afterUpdate, $putRecord);
    $this->assertNotNull($updated, 'Updated record not present in index after PUT');

    if (is_array($updated) && array_key_exists('person_id', $updated)) {
      $this->assertSame($this->testPersonId, (int)$updated['person_id']);
    }

    // DELETE
    $this->deleteAndAssertNotInIndex($createdId);
  }

  /**
   * Common DELETE + "gone from index" verification.
   *
   * Requires:
   * - the test class defines ENDPOINT
   * - the test class implements findRecordById(array $records, int $id): ?array
   */
  protected function deleteAndAssertNotInIndex(int $createdId): void
  {
    $this->deleteJson(static::ENDPOINT . '/' . $createdId);
    $this->assertResponseOk();

    $afterDelete = $this->indexRecordsForPerson($this->testPersonId);
    $this->assertNull(
      $this->findRecordById($afterDelete, $createdId),
      'Deleted record still present in index after DELETE'
    );
  }

  /**
   * Provides test data for scenarios where unauthorized access occurs or specified resources do not exist.
   *
   * This method checks if the required ENDPOINT constant is defined in the test class and constructs
   * an array of test cases for missing resource or person IDs within the given endpoint.
   *
   * @return array An array of test scenarios, each containing endpoint paths with non-existent or unauthorized resource IDs.
   */
  public static function maskedUnauthorizedAccessProvider(): array
  {
    if (!defined('static::ENDPOINT')) {
      throw new \LogicException(
        'Define ENDPOINT constant in the test class, eg private const ENDPOINT = \'/api/v2/names\';'
      );
    }

    /** @var string $endpoint */
    $endpoint = static::ENDPOINT;

    $missingId = 2147483647;

    return [
      'resource id does not exist (or not in this CO)' => [$endpoint . '/' . $missingId],
      'person id does not exist (or not in this CO) for index filter' => [$endpoint . '?person_id=' . $missingId],
    ];
  }

  /**
   * Fetches and processes a list of records associated with a specific person by their ID.
   *
   * This method performs a GET request to retrieve records filtered by the given person's ID,
   * validates the response, parses the JSON body, and extracts the records into an array.
   *
   * @param int $personId The ID of the person whose associated records are to be fetched.
   * @return array An array of records associated with the specified person, each represented as an associative array.
   */
  protected function indexRecordsForPerson(int $personId): array
  {
    $this->getJson(static::ENDPOINT, ['person_id' => $personId]);

    $this->assertResponseOk();
    $this->assertContentType('application/json');

    $raw = (string)$this->_response->getBody();
    $this->assertNotSame('', trim($raw), 'Empty response body');

    $json = json_decode($raw, true);
    $this->assertIsArray($json, 'Response is not valid JSON');

    $records = $this->extractRecords($json);

    $out = [];
    foreach ($records as $rec) {
      if (is_array($rec)) {
        $out[] = $rec;
      }
    }

    return $out;
  }

  /**
   * Extracts and returns an array of records from the provided JSON object.
   *
   * This method first attempts to locate a specific key (MODEL) within the JSON input
   * and returns its values if it exists and is an array. If that key is not found,
   * it will fallback to searching for the first "records-like" list based on pre-defined
   * patterns or keys, such as RECORD or 'person_id'.
   *
   * @param array $json A JSON object, decoded into an associative array, potentially containing records.
   * @return array An array of extracted records. Returns an empty array if no records are found.
   */
  protected function extractRecords(array $json): array
  {
    if (isset($json[self::MODEL]) && is_array($json[self::MODEL])) {
      return array_values($json[self::MODEL]);
    }

    // Fallback: attempt to locate the first "records-like" list
    foreach ($json as $value) {
      if (!is_array($value) || $value === []) {
        continue;
      }

      $first = reset($value);
      if (is_array($first) && (array_key_exists(self::RECORD, $first) || array_key_exists('person_id', $first))) {
        return array_values($value);
      }
    }

    return [];
  }

  /**
   * Extracts the ID from the body of the last response if it follows a recognized pattern.
   *
   * This method attempts to decode the response body as JSON and look for an integer "id" in common structures.
   * Supported patterns include:
   * - { "id": 123 }
   * - { "MODEL": { "id": 123 } }, where "MODEL" is a predefined constant.
   * Returns null if the response body is empty, not in JSON format, or does not contain a valid "id" field.
   *
   * @return int|null The extracted ID as an integer, or null if no valid ID is found.
   */
  private function extractIdFromLastResponse(): ?int
  {
    $raw = (string)$this->_response->getBody();
    if (trim($raw) === '') {
      return null;
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
      return null;
    }

    // Common patterns: { "id": 123 }, { "Addresses": { "id": 123 } }
    if (isset($json['id']) && is_numeric($json['id'])) {
      return (int)$json['id'];
    }

    if (isset($json[self::MODEL]) && is_array($json[self::MODEL]) && isset($json[self::MODEL]['id']) && is_numeric($json[self::MODEL]['id'])) {
      return (int)$json[self::MODEL]['id'];
    }

    return null;
  }

  /**
   * Attempt to infer required "type" fields from an existing record.
   *
   * @param array<int, array<string, mixed>> $existing
   * @return array<string, mixed>
   */
  protected function inferTypePayloadFromExistingRecord(array $existing): array
  {
    $first = $existing[0];

    if (array_key_exists('type_id', $first) && $first['type_id'] !== null && $first['type_id'] !== '') {
      return ['type_id' => (int)$first['type_id']];
    }

    return [];
  }

  /**
   * Searches for a record with the specified ID within a list of records.
   *
   * @param array<int, array<string, mixed>> $records
   *        The list of records to search through. Each record is represented as an associative array.
   * @param int $id
   *        The ID of the record to find.
   *
   * @return array<string, mixed>|null
   *         The record matching the specified ID, or null if not found.
   */
  protected function findRecordById(array $records, int $id): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['id']) && is_numeric($rec['id']) && (int)$rec['id'] === $id) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Searches for a record within a given array of records that matches the specified description.
   *
   * Iterates through the provided records to find an entry where the 'description' field matches the specified value.
   * Returns the matching record if found, otherwise returns null.
   *
   * @param array $records An array of associative arrays, where each represents a record with a 'description' field.
   * @param string $description The description value to search for within the records.
   * @return array|null The record matching the given description, or null if no match is found.
   */
  protected function findRecordByDescription(array $records, string $description): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['description']) && is_string($rec['description']) && $rec['description'] === $description) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Searches for a record in the given array of records where the 'mail' field matches the provided email address.
   *
   * The search is case-insensitive and checks if the 'mail' key exists in each record.
   *
   * @param array<int, array<string, mixed>> $records The array of records to search in.
   * @param string $mail The email address to find in the records.
   * @return array<string, mixed>|null The matching record as an associative array, or null if no match is found.
   */
  protected function findRecordByMail(array $records, string $mail): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['mail']) && is_string($rec['mail']) && strcasecmp($rec['mail'], $mail) === 0) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Searches for a record in the given array of records where the 'street' field matches
   * the provided street value.
   *
   * @param array<int, array<string, mixed>> $records The array of records to search in.
   * @param string $street The street value to find in the records.
   * @return array<string, mixed>|null The matching record as an associative array, or null if no match is found.
   */
  protected function findRecordByStreet(array $records, string $street): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['street']) && is_string($rec['street']) && $rec['street'] === $street) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Searches for a record in the given array of records where the 'number' field matches
   * the provided telephone number.
   *
   * @param array<int, array<string, mixed>> $records The array of records to search in.
   * @param string $number The telephone number to find in the records.
   * @return array<string, mixed>|null The matching record as an associative array, or null if no match is found.
   */
  protected function findRecordByNumber(array $records, string $number): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['number']) && is_string($rec['number']) && $rec['number'] === $number) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Finds and returns a record from a list of records that matches the specified tag.
   *
   * This method iterates through the array of records to locate a record
   * with a 'tag' field that matches the given tag string. If no matching
   * record is found, the method returns null.
   *
   * @param array<int, array<string, mixed>> $records
   *        The list of records to search within. Each record is expected to be
   *        an associative array with a 'tag' element.
   * @param string $tag
   *        The tag to search for in the records.
   *
   * @return array<string, mixed>|null
   *         Returns the first record that matches the specified tag, or null
   *         if no matching record is found.
   */
  protected function findRecordByTag(array $records, string $tag): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['tag']) && is_string($rec['tag']) && $rec['tag'] === $tag) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Finds and returns a record from a list of records that matches the specified tag AND value.
   *
   * @param array<int, array<string, mixed>> $records
   * @return array<string, mixed>|null
   */
  protected function findRecordByTagAndValue(array $records, string $tag, string $value): ?array
  {
    foreach ($records as $rec) {
      if (
        isset($rec['tag'], $rec['value'])
        && is_string($rec['tag'])
        && is_string($rec['value'])
        && $rec['tag'] === $tag
        && $rec['value'] === $value
      ) {
        return $rec;
      }
    }

    return null;
  }

  /**
   * Searches through a list of records to find a record that matches the given URL.
   *
   * @param array<int, array<string, mixed>> $records
   *        List of records to search through. Each record should be an associative array.
   * @param string $url
   *        The URL to search for within the records.
   *
   * @return array<string, mixed>|null
   *         The first record that matches the given URL, or null if no matching record is found.
   */
  private function findRecordByUrl(array $records, string $url): ?array
  {
    foreach ($records as $rec) {
      if (isset($rec['url']) && is_string($rec['url']) && $rec['url'] === $url) {
        return $rec;
      }
    }

    return null;
  }

    /**
     * Searches for a record within a list of records based on a specific identifier.
     *
     * @param array<int, array<string, mixed>> $records
     *        An array of records, where each record is expected to be an associative array.
     * @param string $identifier
     *        The identifier string to search for within the records.
     * @return array<string, mixed>|null
     *        Returns the record matching the given identifier, or null if no match is found.
     */
    private function findRecordByIdentifier(array $records, string $identifier): ?array
    {
        foreach ($records as $rec) {
            if (!is_array($rec)) {
                continue;
            }

            if (
                isset($rec['identifier'])
                && is_string($rec['identifier'])
                && $rec['identifier'] === $identifier
            ) {
                return $rec;
            }
        }

        return null;
    }
}
