<?php
/**
 * COmanage Registry LDAP Connector Posix Schema Trait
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

namespace LdapConnector\Lib\Traits;

use Cake\Validation\Validation;

/**
 * Helpers shared by the posixAccount, posixGroup, voPosixAccount and voPosixGroup
 * schemas. The Posix data is provided by a Cluster plugin (eg: UnixCluster) as part
 * of the marshalled provisioning data:
 *
 * - People: unix_cluster_accounts, each with username, uid, gid_number,
 *   home_directory, login_shell, gecos, scope (the Unix Cluster's label) and
 *   cluster_id (the core Cluster ID)
 * - Groups: unix_cluster_groups, each with group_name, gid_number, member_uids
 *   (usernames of the members' Accounts), scope and cluster_id (the core Cluster ID)
 *
 * Only Active and Grace Period Accounts, Active or Grace Period People, and usable
 * Unix Cluster Groups are marshalled by the plugin.
 *
 * The schemas only read the derived values, so they need no knowledge of the Unix
 * Cluster configuration (Identifier Types, home directory rules, etc).
 *
 * Example input, People ($data->unix_cluster_accounts, entities shown as arrays,
 * see UnixClustersTable::marshalProvisioningData()):
 * <code>
 * [
 *   [
 *     'id' => 39,
 *     'unix_cluster_id' => 19,
 *     'person_id' => 3869,
 *     'status' => 'A',                        // Active ('A') or Grace Period ('GP')
 *     'username' => 'bb0@myvo.org',            // uid, voPosixAccount uid
 *     'uid' => 6030,                           // uidNumber, voPosixAccountUidNumber
 *     'gecos' => 'Bob Builder',                // gecos, voPosixAccountGecos
 *     'login_shell' => '/bin/zsh',             // loginShell, voPosixAccountLoginShell
 *     'home_directory' => '/hpc/b/b/bb0@myvo.org', // homeDirectory, voPosixAccountHomeDirectory
 *     'unix_cluster_group_id' => 16,
 *     'unix_cluster_group' => ['id' => 16, 'group' => ['id' => 13081, 'name' => 'bb0@myvo.org UnixCluster Group', 'identifiers' => [...]]],
 *     'cluster_id' => 3,                       // Matched against the schema's cluster_id
 *     'scope' => 'hpc-cluster',                // Attribute option scope-hpc-cluster
 *     'gid_number' => '6030'                   // gidNumber, voPosixAccountGidNumber
 *   ]
 * ]
 * </code>
 *
 * Example input, Groups ($data->unix_cluster_groups, see
 * UnixClustersTable::marshalGroupProvisioningData()):
 * <code>
 * [
 *   [
 *     'id' => 14,
 *     'unix_cluster_id' => 19,
 *     'group_id' => 13079,
 *     'origin' => 'M',                         // Manual ('M') or Personal ('P')
 *     'person_id' => null,
 *     'group' => ['id' => 13079, 'name' => 'hpc-users', 'identifiers' => [...]],
 *     'cluster_id' => 3,                       // Matched against the schema's cluster_id
 *     'scope' => 'hpc-cluster',                // Attribute option scope-hpc-cluster
 *     'group_name' => 'hpc-users',             // Added to cn
 *     'gid_number' => '30001',                 // gidNumber, voPosixAccountGidNumber
 *     'member_uids' => ['bb0@myvo.org', 'mc0@myvo.org'] // memberUid
 *   ]
 * ]
 * </code>
 */
trait PosixSchemaTrait
{
  /**
   * Obtain the Posix Accounts of a provisioned Person that have all the values
   * required by RFC 2307 (username, numeric UID and GID, home directory), in a
   * deterministic order (by Unix Cluster, then by Account). If a Cluster ID is
   * supplied, only Accounts from that Unix Cluster are returned.
   *
   * @param  object $data Provisioned Person
   * @param  int|null $clusterId Core Cluster ID, if filtering to one Cluster
   * @return array        Unix Cluster Accounts
   * @since  COmanage Registry v5.4.0
   */
  protected function posixAccounts(object $data, ?int $clusterId=null): array
  {
    $accounts = array_values(array_filter(
      (array)($data->unix_cluster_accounts ?? []),
      static fn($a) => is_object($a)
        && trim((string)($a->username ?? '')) !== ''
        && Validation::naturalNumber((string)($a->uid ?? ''))
        && Validation::naturalNumber((string)($a->gid_number ?? ''))
        && trim((string)($a->home_directory ?? '')) !== ''
        && ($clusterId === null || (int)($a->cluster_id ?? 0) === $clusterId)
    ));

    usort($accounts, static fn($a, $b) =>
      [(int)$a->unix_cluster_id, (int)$a->id] <=> [(int)$b->unix_cluster_id, (int)$b->id]);

    return $accounts;
  }

  /**
   * Obtain the Posix Groups of a provisioned Group that have a Unix group name and
   * a numeric GID, in a deterministic order (by Unix Cluster, then by mapping).
   * If a Cluster ID is supplied, only mappings from that Unix Cluster are returned.
   *
   * @param  object $data Provisioned Group
   * @param  int|null $clusterId Core Cluster ID, if filtering to one Cluster
   * @return array        Unix Cluster Groups
   * @since  COmanage Registry v5.4.0
   */
  protected function posixGroups(object $data, ?int $clusterId=null): array
  {
    $groups = array_values(array_filter(
      (array)($data->unix_cluster_groups ?? []),
      static fn($g) => is_object($g)
        && trim((string)($g->group_name ?? '')) !== ''
        && Validation::naturalNumber((string)($g->gid_number ?? ''))
        && ($clusterId === null || (int)($g->cluster_id ?? 0) === $clusterId)
    ));

    usort($groups, static fn($a, $b) =>
      [(int)$a->unix_cluster_id, (int)$a->id] <=> [(int)$b->unix_cluster_id, (int)$b->id]);

    return $groups;
  }

  /**
   * Common names for a Posix Group: the CO Group name (which other schemas, and
   * typically the RDN, use) followed by the Unix group names.
   *
   * @param  object $data   Provisioned Group
   * @param  array  $groups Posix Groups, see posixGroups()
   * @return array<string>  Common names
   * @since  COmanage Registry v5.4.0
   */
  protected function posixGroupCommonNames(object $data, array $groups): array
  {
    $names = [(string)($data->name ?? '')];

    foreach ($groups as $g) {
      $names[] = (string)$g->group_name;
    }

    return $this->uniquePosixValues('cn', $names);
  }

  /**
   * Build an attribute description, with the scope-* attribute option when
   * attribute options are enabled and a scope is available.
   *
   * @param  string      $attr    Attribute name
   * @param  string|null $scope   Unix Cluster label
   * @param  bool        $enabled Whether attribute options are enabled
   * @return string               Attribute description
   * @since  COmanage Registry v5.4.0
   */
  protected function scopedAttribute(string $attr, ?string $scope, bool $enabled): string
  {
    $scope = trim((string)$scope);

    return ($enabled && $scope !== '') ? $attr . ';scope-' . $scope : $attr;
  }

  /**
   * De-duplicate the values of a multi-valued attribute, dropping empty values.
   *
   * TODO: Once PR-476 (CO-3031) is merged, use LdapMatchingRulesTrait::uniqueAttributeValues()
   *       here, so values are compared by the attribute's equality matching rule. Add
   *       memberuid (caseExactIA5Match) and gecos (caseIgnoreIA5Match) to the RFC 2307
   *       block of LdapMatchingRuleEnum at the same time. Until then array_unique() is
   *       used, which compares case-sensitively. That is correct for memberUid, but does
   *       not merge uid values differing only in case.
   *
   * @param  string $attr   Attribute name
   * @param  array  $values Values
   * @return array<string>  Unique values
   * @since  COmanage Registry v5.4.0
   */
  protected function uniquePosixValues(string $attr, array $values): array
  {
    $values = array_map(static fn($v) => trim((string)$v), $values);

    return array_values(array_unique(array_filter($values, static fn($v) => $v !== '')));
  }
}
