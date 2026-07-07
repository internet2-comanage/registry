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

use Cake\Utility\Hash;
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
   * - copies meta.id to id (if present)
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

    // Map the model to the changelog/foreign key style (eg Person -> person_id)
    $mfk = Inflector::underscore($modelName) . '_id';

    $skip = array_merge(
      [
        // Changelog-ish / system metadata
        'actor_identifier',
        'created',
        'deleted',
        'id',
        'modified',
        'revision',

        // Common linkage keys in v5
        'co_id',
        'person_id',
        'person_role_id',
        'external_identity_id',
        'external_identity_role_id',
        'group_id',

        // Source-ish / linkage keys present in v5 schema
        'source_external_identity_role_id',
        'external_identity_source_id',
        'api_user_id',
        'provisioning_target_id',

        $mfk,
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
   * v5 behavior:
   * - moves known metadata/system fields into meta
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

      $mfk = $modelName ? (Inflector::underscore($modelName) . '_id') : null;

      $metaFields = array_merge(
        [
          // Changelog-ish / system metadata
          'actor_identifier',
          'created',
          'deleted',
          'id',
          'modified',
          'revision',
          'lft',
          'rght',

          // Common linkage keys in v5
          'co_id',
          'person_id',
          'person_role_id',
          'external_identity_id',
          'external_identity_role_id',
          'group_id',

          // Additional linkage/config keys that are typically not considered "business fields"
          'api_user_id',
          'provisioning_target_id',
          'external_identity_source_id',
          'source_external_identity_role_id',
        ],
        $extraMetaFields
      );

      if ($mfk !== null) {
        $metaFields[] = $mfk;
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

        // Special-case: group_id generally treated as meta unless the model is GroupMember.
        if (($modelName !== 'GroupMember' && $k === 'group_id') || in_array((string)$k, $metaFields, true)) {
          $newa['meta'][(string)$k] = $v;
          continue;
        }

        // Parent keys implied by containment are skipped (MVPA ownership FKs in v5)
        if (in_array((string)$k, ['person_id', 'person_role_id', 'external_identity_id', 'external_identity_role_id', 'group_id'], true)) {
          continue;
        }

        $newa[(string)$k] = $v;
      }

      $ret[$m] = $newa;
    }

    return $ret;
  }

  /**
   * Filter related models from an inbound record using a permitted-path regex whitelist.
   *
   * @param array<string,mixed> $record
   * @param array<int,string> $permittedRegexes Array of regex strings (including delimiters)
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  public static function filterRelatedInbound(array $record, array $permittedRegexes): array
  {
    $flat = Hash::flatten($record);

    foreach (array_keys($flat) as $k) {
      $ok = false;

      foreach ($permittedRegexes as $p) {
        if (preg_match($p, (string)$k)) {
          $ok = true;
          break;
        }
      }

      if (!$ok) {
        unset($flat[$k]);
      }
    }

    return Hash::expand($flat);
  }
}
