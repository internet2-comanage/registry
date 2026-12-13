<?php
/**
 * COmanage Registry LDAP Connector Schema VO POSIX Group Table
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

namespace LdapConnector\Model\Table;

use App\Model\Entity\Group;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class VoPosixGroupSchemasTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \LdapConnector\Lib\Traits\LdapMatchingRulesTrait;
  use \LdapConnector\Lib\Traits\LdapObjectClassSchemaTrait;
  use \LdapConnector\Lib\Traits\PosixSchemaTrait;

  /**
   * Perform Cake model initialization.
   *
   * Sets behaviors, associations, primary link, default contains (including filtered attributes),
   * and permissions for VO POSIX Group schema.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);
    $this->setRequiresCO(true);

    $this->setViewContains(['LdapSchemas']);
    $this->setEditContains(['LdapSchemas']);
    $this->setIndexContains(['LdapSchemas']);
    $this->setRedirectGoal('self');
    $this->setRedirectGoal(action: 'delete', goal: 'deleted');

    $this->setPermissions([
      'ui' => [
        'entity' => [
          'delete' => ['platformAdmin', 'coAdmin'],
          'edit'   => ['platformAdmin', 'coAdmin'],
          'view'   => ['platformAdmin', 'coAdmin']
        ],
        'table' => [
          'add'     => ['platformAdmin', 'coAdmin'],
          'index'   => ['platformAdmin', 'coAdmin'],
          'deleted' => ['platformAdmin', 'coAdmin'],
        ]
      ]
    ]);
  }

  /**
   * @since COmanage Registry v5.3.0
   */
  public function supportsPeople(): bool
  {
    return false;
  }

  /**
   * @since COmanage Registry v5.3.0
   */
  public function supportsGroups(): bool
  {
    return true;
  }

  /**
   * Default schema values for voPosixGroup.
   *
   * Required attributes (cn, vo_posix_account_gid_number) are enabled by default.
   *
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(): array {
    return [
      'cn'                          => true,
      'vo_posix_account_gid_number' => true,
    ];
  }

  /**
   * Hook to assemble LDAP attributes for the voPosixGroup schema.
   *
   * The voPosixGroup structural objectclass represents Virtual Organization Unix/POSIX groups
   * (Groups only). Attributes are enabled via the direct boolean columns of the schema configuration:
   *
   * Supported attributes and rationale:
   * - cn (Common Name):
   *   - Single-valued. Enabled via boolean flag `cn` (required).
   *   - Common name of the VO POSIX group used by operating system lookups (eg 'vo-researchers').
   * - voPosixAccountGidNumber:
   *   - Single-valued integer string. Enabled via boolean flag `vo_posix_account_gid_number` (required).
   *   - Unique numeric identifier for the VO POSIX group.
   * - memberUid:
   *   - Multi-valued. Enabled via boolean flag `member_uid`.
   *   - List of member login usernames (UIDs) belonging to this VO POSIX group.
   *
   * Data source:
   * - The Group's Unix Cluster Groups (unix_cluster_groups, marshalled by the UnixCluster plugin
   *   for active, usable mappings). Each mapping contributes its GID. When attribute options are
   *   enabled on the provisioner, the GID carries the `scope-{cluster}` option (eg
   *   `voPosixAccountGidNumber;scope-hpc`), otherwise the GIDs are aggregated.
   * - memberUid (not a voPosixAccount attribute, so never scoped) lists the usernames of the
   *   members' Accounts in all mapped Unix Clusters.
   * - cn lists the CO Group name followed by the Unix group name(s), as for posixGroup.
   * - If the Group is not mapped, nothing is emitted on add, and the plain attributes are
   *   cleared on modify/rename (best effort, as for voPosixAccount).
   *
   * Example (add for a Group mapped to two Unix Clusters, attribute options enabled,
   * see PosixSchemaTrait for the input data):
   * <code>
   * [
   *   'objectClass'                                => ['voPosixGroup'],
   *   'cn'                                         => ['hpc-users'],
   *   'voPosixAccountGidNumber;scope-hpc-cluster'    => ['30001'],
   *   'voPosixAccountGidNumber;scope-debian-cluster' => ['20300'],
   *   'memberUid'                                  => ['bb0@myvo.org', 'mc0@myvo.org', 'bbuilder']
   * ]
   * </code>
   *
   * Example (same Group, attribute options disabled; the GIDs are aggregated):
   * <code>
   * [
   *   'objectClass'             => ['voPosixGroup'],
   *   'cn'                      => ['hpc-users'],
   *   'voPosixAccountGidNumber' => ['30001', '20300'],
   *   'memberUid'               => ['bb0@myvo.org', 'mc0@myvo.org', 'bbuilder']
   * ]
   * </code>
   *
   * @param EntityInterface $schema Active voPosixGroup schema configuration entity.
   * @param EntityInterface $ldapProvisioner The LDAP provisioner configuration entity.
   * @param string $className Provisioned model name ('People' or 'Groups').
   * @param object $data Provisioned entity (eg: Group).
   * @param string $op Provisioning operation: 'add', 'modify', or 'rename'.
   * @return array<string,mixed> LDAP attributes contributed by this schema.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    EntityInterface $schema,
    EntityInterface $ldapProvisioner,
    string $className,
    object $data,
    string $op
  ): array {
    $ret = [];

    // voPosixGroup applies to Groups provisions only
    if ($className !== 'Groups' || !($data instanceof Group)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');
    $scoped = $this->attributeOptionsEnabled($ldapProvisioner);

    $groups = $this->posixGroups($data);

    if (empty($groups)) {
      if ($isModifyLike) {
        if (!empty($schema->vo_posix_account_gid_number)) {
          $ret['voPosixAccountGidNumber'] = [];
        }

        if (!empty($schema->member_uid)) {
          $ret['memberUid'] = [];
        }
      }

      return $ret;
    }

    if (!empty($schema->cn)) {
      $ret['cn'] = $this->posixGroupCommonNames($data, $groups);
    }

    $memberUids = [];
    $gids = [];

    foreach ($groups as $g) {
      $gids[$this->scopedAttribute('voPosixAccountGidNumber', $g->scope ?? null, $scoped)][] = (string)$g->gid_number;
      $memberUids = array_merge($memberUids, (array)($g->member_uids ?? []));
    }

    if (!empty($schema->vo_posix_account_gid_number)) {
      foreach ($gids as $attr => $vals) {
        $ret[$attr] = $this->uniquePosixValues($attr, $vals);
      }
    }

    if (!empty($schema->member_uid)) {
      $memberUids = $this->uniquePosixValues('memberUid', $memberUids);

      if (!empty($memberUids) || $isModifyLike) {
        $ret['memberUid'] = $memberUids;
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    foreach (['cn', 'vo_posix_account_gid_number', 'member_uid'] as $f) {
      $validator->add($f, [
        'content' => ['rule' => 'boolean']
      ]);
      $validator->allowEmptyString($f);
    }

    return $validator;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string Objectclass name managed by this schema.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string {
    return 'voPosixGroup';
  }
}
