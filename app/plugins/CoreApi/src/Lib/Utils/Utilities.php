<?php
/**
 * COmanage Registry Utilities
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
 * @package       registry-plugins
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreApi\Lib\Utils;

use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

final class Utilities {
  /**
   * Normalize inbound date and time fields ('valid_from', 'valid_through') to a standard format.
   * Converts date-time strings to 'Y-m-d H:i:s' format or null if invalid or empty.
   *
   * @param array<string,mixed> $data Input array containing potential date-time fields.
   * @return array<string,mixed> The normalized array with standardized date-time fields.
   * @since  COmanage Registry v5.4.0
   */
  public static function normalizeInboundDateTimes(array $data): array
  {
    foreach (['valid_from', 'valid_through'] as $k) {
      if (!array_key_exists($k, $data)) {
        continue;
      }

      $v = $data[$k];

      if ($v === null || $v === '') {
        $data[$k] = null;
        continue;
      }

      if (!is_string($v)) {
        continue;
      }

      try {
        $dt = new \DateTimeImmutable($v);
        $data[$k] = $dt->format('Y-m-d H:i:s');
      } catch (\Exception $e) {
      }
    }

    return $data;
  }

  /**
   * Extract meta.id into top-level id if present (without keeping other meta fields).
   *
   * @param array<string,mixed> $raw
   * @return array<string,mixed>
   * @since  COmanage Registry v5.4.0
   */
  public static function extractInboundId(array $raw): array
  {
    if (!empty($raw['meta']) && is_array($raw['meta']) && array_key_exists('id', $raw['meta'])) {
      $raw['id'] = $raw['meta']['id'];
    }

    return $raw;
  }

  /**
   * Extract Person.id from payload Person.meta.id, if present and valid.
   *
   * @param array<string,mixed> $personRaw
   * @return int|null
   * @since  COmanage Registry v5.4.0
   */
  public static function extractPersonIdFromPayload(array $personRaw): ?int
  {
    if (!empty($personRaw['meta']) && is_array($personRaw['meta']) && array_key_exists('id', $personRaw['meta'])) {
      $id = $personRaw['meta']['id'];

      if (is_int($id)) {
        return $id;
      }

      if (is_string($id) && ctype_digit($id)) {
        return (int)$id;
      }
    }

    return null;
  }

  /**
   * Obtain the People table.
   *
   * @since  COmanage Registry v5.4.0
   * @return Table People table instance
   */
  public static function getPeopleTable(): Table
  {
    return TableRegistry::getTableLocator()->get('People');
  }

  /**
   * Obtain the Identifiers table.
   *
   * @since  COmanage Registry v5.4.0
   * @return Table People table instance
   */
  public static function getIdentifiersTable(): Table
  {
    return TableRegistry::getTableLocator()->get('Identifiers');
  }

  /**
   * Obtain the Types table.
   *
   * @since  COmanage Registry v5.4.0
   * @return \App\Model\Table\TypesTable
   */
  public static function getTypesTable(): \App\Model\Table\TypesTable
  {
    return TableRegistry::getTableLocator()->get('Types');
  }

  /**
   * Obtain the PersonApis (configuration) table.
   *
   * @return \CoreApi\Model\Table\PersonApisTable
   * @since  COmanage Registry v5.4.0
   */
  public static function getPersonApisTable(): \CoreApi\Model\Table\PersonApisTable
  {
    return TableRegistry::getTableLocator()->get('CoreApi.PersonApis');
  }
}