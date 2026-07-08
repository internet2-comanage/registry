<?php
/**
 * COmanage Registry Message Filters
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
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreApi\Lib\Utils;

use Cake\Utility\Inflector;

final class MessageFilter
{
  /**
   * Filter metadata from an inbound request. Associated models are not examined.
   *
   * v5 behavior:
   * - skips "meta"
   * - skips related data (array values)
   * - skips known metadata/system fields
   * - skips changelog foreign key for this model (eg ExternalIdentity => external_identity_id)
   * - copies meta.id to id (if present)
   *
   * NOTE: This is about inbound normalization. Parent/ownership FKs are generally implied by route/context
   * and should not be accepted from the client unless explicitly allowed by the caller via $extraSkipFields.
   *
   * @param array<string,mixed> $record
   * @param string $modelName
   * @param array<int,string> $extraSkipFields
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  public static function filterMetadataInbound(array $record, string $modelName, array $extraSkipFields = []): array
  {
    $ret = [];

    // Changelog FK for this model (eg ExternalIdentity => external_identity_id)
    $changelogFk = Inflector::underscore($modelName) . '_id';
    $sourceFk = 'source_' . (Inflector::underscore($modelName) . '_id');


    $skip = array_merge(
      [
        // System/changelog metadata
        'actor_identifier',
        'created',
        'deleted',
        'id',
        'modified',
        'revision',

        // API-internal linkage/config keys (clients should not set these)
        'source_external_identity_role_id',
        'external_identity_source_id',
        'api_user_id',
        'provisioning_target_id',

        // Prevent client control of changelog chain pointer for this model
        $changelogFk,
        $sourceFk,
      ],
      $extraSkipFields
    );

    foreach ($record as $k => $v) {
      if ($k === 'meta') {
        continue;
      }

      // Skip related models (we only filter the current record here)
      if (is_array($v)) {
        continue;
      }

      if (in_array((string)$k, $skip, true)) {
        continue;
      }

      $ret[(string)$k] = $v;
    }

    if (!empty($record['meta']) && is_array($record['meta']) && array_key_exists('id', $record['meta'])) {
      $ret['id'] = $record['meta']['id'];
    }

    return $ret;
  }

  /**
   * Filter metadata on an outbound record (recursive).
   *
   * Desired behavior:
   * - moves system/changelog fields into meta
   * - moves ONLY the changelog FK for the current model into meta
   *   (eg ExternalIdentity => external_identity_id; PersonRole => person_role_id)
   * - keeps ownership/containment FKs (eg person_id) as first-class schema fields
   * - recurses into related models
   *
   * @param array<mixed> $record
   * @param string|null $modelName
   * @param array<int,string> $extraMetaFields
   * @return array<mixed>
   * @since COmanage Registry v5.3.0
   */
  public static function filterMetadataOutbound(array $record, ?string $modelName = null, array $extraMetaFields = []): array
  {
    $ret = [];

    if (empty($record)) {
      return $ret;
    }

    foreach ($record as $m => $a) {
      if (!is_array($a)) {
        $ret[$m] = $a;
        continue;
      }

      $newa = [];

      // Changelog FK for the current model (when provided)
      $changelogFk = $modelName ? (Inflector::underscore($modelName) . '_id') : null;
      $sourceFk = $modelName ? 'source_' . (Inflector::underscore($modelName) . '_id') : null;

      $metaFields = array_merge(
        [
          // System/changelog metadata
          'actor_identifier',
          'created',
          'deleted',
          'id',
          'modified',
          'revision',
          'lft',
          'rght',

          // Additional linkage/config keys that are typically not considered "business fields"
//          'api_user_id',
//          'provisioning_target_id',
//          'external_identity_source_id',
//          'source_external_identity_role_id',
        ],
        $extraMetaFields
      );

      if ($changelogFk !== null) {
        $metaFields[] = $changelogFk;
      }
      if ($sourceFk !== null) {
        $metaFields[] = $sourceFk;
      }

      foreach ($a as $k => $v) {
        if (is_array($v)) {
          // Related model
          if (is_int($k)) {
            // hasMany
            $f = self::filterMetadataOutbound([$k => $v], (string)$m, $extraMetaFields);
            $newa[$k] = $f[$k];
          } else {
            // hasOne
            $f = self::filterMetadataOutbound([$k => $v], (string)$k, $extraMetaFields);
            $newa[$k] = $f[$k];
          }
          continue;
        }

        if (in_array((string)$k, $metaFields, true)) {
          $newa['meta'][(string)$k] = $v;
          continue;
        }

        // Everything else (including ownership FKs like person_id) remains first-class
        $newa[(string)$k] = $v;
      }

      $ret[$m] = $newa;
    }

    return $ret;
  }
}
