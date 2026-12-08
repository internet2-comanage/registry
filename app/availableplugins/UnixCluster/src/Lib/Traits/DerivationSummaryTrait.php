<?php
/**
 * COmanage Registry Unix Cluster Derivation Summary Trait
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

declare(strict_types = 1);

namespace UnixCluster\Lib\Traits;

use UnixCluster\Lib\Enum\DefaultGroupModeEnum;
use UnixCluster\Lib\Enum\UnixClusterSyncModeEnum;
use UnixCluster\Model\Entity\UnixCluster;

/**
 * Describes how Unix Cluster Account and Group attributes are derived from a
 * Unix Cluster configuration, for display in the configuration UI.
 *
 * The using Table must define the DefaultGroups and UnixClusterAccounts
 * associations, in addition to the abstract methods declared below.
 */

trait DerivationSummaryTrait {
  /**
   * Obtain the description of the parent Cluster of a Unix Cluster configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return string|null              Cluster description, or null if not available
   */

  abstract public function lookupClusterDescription(UnixCluster $unixCluster): ?string;

  /**
   * Obtain the display names of the Types configured on a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return array                    Type display names (or null if not set), keyed on type field
   */

  abstract protected function lookupTypeNames(UnixCluster $unixCluster): array;

  /**
   * Describe how Unix Cluster Account and Group attributes are derived from this
   * configuration, using sample values. This is intended to make the effects of the
   * configuration visible before any Account is created.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  string      $sampleUser  Sample username
   * @param  int         $sampleUid   Sample UID
   * @return array                    Derivation summary
   */

  public function derivationSummary(
    UnixCluster $unixCluster,
    string $sampleUser='jsmith',
    int $sampleUid=1001
  ): array {
    $typeNames = $this->lookupTypeNames($unixCluster);

    return [
      'sample' => [
        'username' => $sampleUser,
        'uid'      => $sampleUid
      ],
      'account'       => $this->deriveAccountAttributes($unixCluster, $typeNames, $sampleUser, $sampleUid),
      'group'         => $this->deriveGroupAttributes($typeNames),
      'default_group' => $this->deriveDefaultGroup($unixCluster, $typeNames, $sampleUser, $sampleUid),
      // Localization keys (unix_cluster domain) for warnings that apply to this configuration
      'warnings'      => $this->derivationWarnings($unixCluster)
    ];
  }

  /**
   * Determine the warnings (as unix_cluster localization keys) that apply to a
   * Unix Cluster configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return array                    Array of localization keys
   */

  protected function derivationWarnings(UnixCluster $unixCluster): array {
    return match($unixCluster->default_group_mode ?? null) {
      DefaultGroupModeEnum::Specific => empty($unixCluster->default_group_id)
                                        ? ['information.UnixClusters.default_group.none']
                                        : [],
      DefaultGroupModeEnum::Personal => ['information.UnixClusters.gid_space'],
      default                        => []
    };
  }

  /**
   * Describe how Unix Cluster Account attributes are derived.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  array       $typeNames   Type display names, keyed on type field
   * @param  string      $sampleUser  Sample username
   * @param  int         $sampleUid   Sample UID
   * @return array                    Account attribute derivation
   */

  protected function deriveAccountAttributes(
    UnixCluster $unixCluster,
    array $typeNames,
    string $sampleUser,
    int $sampleUid
  ): array {
    return [
      'sync_mode' => [
        'value' => $unixCluster->sync_mode ?? null,
        'label' => !empty($unixCluster->sync_mode)
                   ? UnixClusterSyncModeEnum::getLocalization($unixCluster->sync_mode)
                   : null
      ],
      'username' => [
        'type'    => $typeNames['username_type_id'],
        'example' => $sampleUser
      ],
      'uid' => [
        'type'    => $typeNames['uid_type_id'],
        'example' => $sampleUid
      ],
      'home_directory' => [
        'prefix'       => $unixCluster->homedir_prefix ?? null,
        'subdivisions' => (int)($unixCluster->homedir_subdivisions ?? 0),
        'example'      => !empty($unixCluster->homedir_prefix)
                          ? $this->UnixClusterAccounts->calculateHomeDirectory($unixCluster, $sampleUser)
                          : null
      ],
      'login_shell' => [
        'example' => $unixCluster->default_shell ?? null
      ],
      // GECOS is always populated from the Person's Primary Name
      'gecos' => [
        'source' => 'PrimaryName'
      ]
    ];
  }

  /**
   * Describe how the Default Group of a Unix Cluster Account is determined.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  array       $typeNames   Type display names, keyed on type field
   * @param  string      $sampleUser  Sample username
   * @param  int         $sampleUid   Sample UID
   * @return array                    Default Group derivation
   */

  protected function deriveDefaultGroup(
    UnixCluster $unixCluster,
    array $typeNames,
    string $sampleUser,
    int $sampleUid
  ): array {
    $mode = $unixCluster->default_group_mode ?? null;

    return [
      'mode'     => $mode,
      'label'    => !empty($mode) ? DefaultGroupModeEnum::getLocalization($mode) : null,
      'group'    => $mode == DefaultGroupModeEnum::Specific
                    ? $this->deriveSpecificGroup($unixCluster)
                    : null,
      'personal' => $mode == DefaultGroupModeEnum::Personal
                    ? $this->derivePersonalGroup($unixCluster, $typeNames, $sampleUser, $sampleUid)
                    : null
    ];
  }

  /**
   * Describe the configured Default Group, in Specific Group mode.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return array|null               Default Group id and name, or null if not set
   */

  protected function deriveSpecificGroup(UnixCluster $unixCluster): ?array {
    if(empty($unixCluster->default_group_id)) {
      return null;
    }

    $group = $this->DefaultGroups->find()
                                 ->where(['DefaultGroups.id' => $unixCluster->default_group_id])
                                 ->first();

    return [
      'id'   => (int)$unixCluster->default_group_id,
      'name' => $group->name ?? null
    ];
  }

  /**
   * Describe how Unix Cluster Group attributes are derived.
   *
   * @since  COmanage Registry v5.4.0
   * @param  array $typeNames Type display names, keyed on type field
   * @return array            Group attribute derivation
   */

  protected function deriveGroupAttributes(array $typeNames): array {
    return [
      'groupname' => [
        'type' => $typeNames['groupname_type_id']
      ],
      'gid' => [
        'type' => $typeNames['gid_type_id']
      ]
    ];
  }

  /**
   * Describe the recipe used to find or create a personal Default Group, in
   * Personal Group mode. A new Group is only created when no Group with a
   * matching Group Name Identifier already exists.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  array       $typeNames   Type display names, keyed on type field
   * @param  string      $sampleUser  Sample username
   * @param  int         $sampleUid   Sample UID
   * @return array                    Personal Group recipe
   */

  protected function derivePersonalGroup(
    UnixCluster $unixCluster,
    array $typeNames,
    string $sampleUser,
    int $sampleUid
  ): array {
    $clusterDescription = $this->lookupClusterDescription($unixCluster);

    return [
      'lookup' => [
        'type'  => $typeNames['groupname_type_id'],
        'value' => $sampleUser
      ],
      'name'        => __d('unix_cluster', 'information.UnixClusters.personal_group.name', [$sampleUser]),
      'description' => __d('unix_cluster', 'information.UnixClusters.personal_group.desc', [$sampleUser, $clusterDescription]),
      'identifiers' => [
        [
          'type'  => $typeNames['groupname_type_id'],
          'value' => $sampleUser
        ],
        [
          'type'  => $typeNames['gid_type_id'],
          'value' => (string)$sampleUid
        ]
      ],
      'member' => true,
      'owner'  => true
    ];
  }
}
