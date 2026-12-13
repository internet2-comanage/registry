<?php
/**
 * COmanage Registry LDAP Connector Schema POSIX Group Table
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

class PosixGroupSchemasTable extends Table {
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
   * and permissions for POSIX Group schema.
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
    $this->belongsTo('Clusters')
      ->setProperty('cluster');

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);
    $this->setRequiresCO(true);

    $this->setAutoViewVars([
      'clusters' => [
        'type' => 'select',
        'model' => 'Clusters',
        'where' => ['plugin' => 'UnixCluster.UnixClusters']
      ]
    ]);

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
   * Default schema values for POSIX Group.
   *
   * Required attributes (cn, gid_number) are enabled by default.
   *
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(): array {
    return [
      'cn'         => true,
      'gid_number' => true,
    ];
  }

  /**
   * Hook to assemble LDAP attributes for the posixGroup schema.
   *
   * The posixGroup structural objectclass (RFC 2307) represents POSIX/Unix system groups
   * (Groups only). Attributes are enabled via the direct boolean columns of the schema configuration:
   *
   * Supported attributes and rationale:
   * - cn (Common Name):
   *   - Single-valued. Enabled via boolean flag `cn` (required by RFC 2307).
   *   - POSIX system group name used by operating system lookups (eg 'faculty', 'sysadmins').
   * - gidNumber (Numeric Group ID):
   *   - Single-valued integer string. Enabled via boolean flag `gid_number` (required by RFC 2307).
   *   - Unique numeric identifier for the POSIX group.
   * - memberUid:
   *   - Multi-valued. Enabled via boolean flag `member_uid`.
   *   - List of member login usernames (UIDs) belonging to this POSIX group.
   *
   * Data source:
   * - The Group's Unix Cluster Groups (unix_cluster_groups, marshalled by the UnixCluster plugin
   *   for active, usable mappings). If a Unix Cluster is selected in cluster_id, only that
   *   Cluster's mapping is considered. Otherwise, the default behavior is preserved: gidNumber
   *   comes from the first mapping (ordered by Unix Cluster, then mapping), and memberUid lists
   *   the usernames of the members' Accounts in all mapped Unix Clusters.
   * - cn lists the CO Group name (kept so the value used by other schemas and the RDN stays
   *   present) followed by the Unix group name(s) from the Group Name Identifier.
   * - If the Group is not mapped, nothing is emitted on add, and gidNumber/memberUid are cleared
   *   on modify/rename (without objectClass, which removes posixGroup).
   * - RFC 2307 defines posixGroup as structural, so combining it with groupOfNames requires a
   *   directory schema where posixGroup is auxiliary (eg rfc2307bis).
   *
   * Example (add for a Group mapped to one Unix Cluster, see PosixSchemaTrait for the input data):
   * <code>
   * [
   *   'objectClass' => ['posixGroup'],
   *   'cn'          => ['hpc-users'], // CO Group name, then Unix group names (de-duplicated)
   *   'gidNumber'   => '30001',
   *   'memberUid'   => ['bb0@myvo.org', 'mc0@myvo.org']
   * ]
   * </code>
   *
   * Example (add for a personal Group, whose CO Group name differs from its Unix group name):
   * <code>
   * [
   *   'objectClass' => ['posixGroup'],
   *   'cn'          => ['bb0@myvo.org UnixCluster Group', 'bb0@myvo.org'],
   *   'gidNumber'   => '6030',
   *   'memberUid'   => ['bb0@myvo.org']
   * ]
   * </code>
   *
   * Example (modify/rename for a Group that is no longer mapped; posixGroup is removed):
   * <code>
   * [
   *   'gidNumber' => [],
   *   'memberUid' => []
   * ]
   * </code>
   *
   * @param EntityInterface $schema Active posixGroup schema configuration entity.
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

    // posixGroup applies to Groups provisions only
    if ($className !== 'Groups' || !($data instanceof Group)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    $groups = $this->posixGroups(
      $data,
      !empty($schema->cluster_id) ? (int)$schema->cluster_id : null
    );

    if (empty($groups)) {
      if ($isModifyLike) {
        // cn is shared with other schemas, so only gidNumber and memberUid are cleared
        if (!empty($schema->gid_number)) {
          $ret['gidNumber'] = [];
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

    if (!empty($schema->gid_number)) {
      $ret['gidNumber'] = (string)$groups[0]->gid_number;
    }

    if (!empty($schema->member_uid)) {
      $memberUids = [];

      foreach ($groups as $g) {
        $memberUids = array_merge($memberUids, (array)($g->member_uids ?? []));
      }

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

    $validator->add('cluster_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('cluster_id');

    foreach (['cn', 'gid_number', 'member_uid'] as $f) {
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
    return 'posixGroup';
  }
}
