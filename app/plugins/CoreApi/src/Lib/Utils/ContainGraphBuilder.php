<?php
/**
 * COmanage Registry Core API Person Profiles Contain Graph Builder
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
 * http://www.apache.org/licenses/LICENSE-2.0.html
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

use Cake\ORM\Table;

final class ContainGraphBuilder
{
  /**
   * Associations that should never be auto-included for ExternalIdentities loads.
   *
   * @var array<int,string>
   */
  public const EXTERNAL_IDENTITY_CONTAIN_BLACKLIST = [
    'ExtIdentitySourceRecords',
    'HistoryRecords',
    'JobHistoryRecords',
  ];

  /**
   * Build the ExternalIdentities contain graph:
   * - include all hasOne/hasMany associations except blacklist
   * - include ExternalIdentityRoles children as a second level
   * - exclude ExternalIdentityRoles->PersonRoles (pipelined role)
   *
   * @param Table $externalIdentitiesTable
   * @param array<int,string>|null $blacklist
   * @return array
   */
  public static function buildExternalIdentityContain(Table $externalIdentitiesTable, ?array $blacklist = null): array
  {
    $blacklist = $blacklist ?? self::EXTERNAL_IDENTITY_CONTAIN_BLACKLIST;

    $contain = self::getOwnedAssociationNames($externalIdentitiesTable, $blacklist);

    if ($externalIdentitiesTable->associations()->has('ExternalIdentityRoles')) {
      $externalIdentityRolesTarget = $externalIdentitiesTable->associations()->get('ExternalIdentityRoles')->getTarget();

      $externalIdentityRolesContain = self::getOwnedAssociationNames($externalIdentityRolesTarget, $blacklist);

      // Do NOT include the PersonRoles hasOne here (pipelined role).
      $externalIdentityRolesContain = array_values(array_filter(
        $externalIdentityRolesContain,
        static fn(string $name): bool => $name !== 'PersonRoles'
      ));

      $contain = self::replaceContainEntry($contain, 'ExternalIdentityRoles', $externalIdentityRolesContain);
    }

    return $contain;
  }

  /**
   * Return the names of hasMany/hasOne associations for a table, excluding $blacklist.
   *
   * @param Table $table
   * @param array<int,string> $blacklist
   * @return array<int,string>
   */
  public static function getOwnedAssociationNames(Table $table, array $blacklist): array
  {
    $names = [];

    $associations = $table->associations()->getByType(['hasMany', 'hasOne']);

    foreach ($associations as $assoc) {
      $assocName = $assoc->getName();
      if (!in_array($assocName, $blacklist, true)) {
        $names[] = $assocName;
      }
    }

    sort($names);

    return $names;
  }

  /**
   * Replace a top-level contain entry (eg "PersonRoles") with a nested contain definition.
   *
   * Works whether the entry is a numeric element ("PersonRoles") or already keyed.
   *
   * @param array $contain
   * @param string $name
   * @param array $nested
   * @return array
   */
  public static function replaceContainEntry(array $contain, string $name, array $nested): array
  {
    $out = [];
    foreach ($contain as $k => $v) {
      if (is_int($k) && $v === $name) {
        continue;
      }
      if (is_string($k) && $k === $name) {
        continue;
      }
      $out[$k] = $v;
    }

    $out[$name] = $nested;

    return $out;
  }
}
