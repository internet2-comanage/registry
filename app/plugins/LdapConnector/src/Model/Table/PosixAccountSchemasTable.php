<?php
/**
 * COmanage Registry LDAP Connector Schema POSIX Account Table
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

use App\Model\Entity\Person;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class PosixAccountSchemasTable extends Table {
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
   * and permissions for POSIX Account schema.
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
   * Default schema values for POSIX Account.
   *
   * Required attributes (cn, uid, uid_number, gid_number, home_directory) are enabled by default.
   *
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(): array {
    return [
      'cn'             => true,
      'uid'            => true,
      'uid_number'     => true,
      'gid_number'     => true,
      'home_directory' => true,
    ];
  }

  /**
   * Hook to assemble LDAP attributes for the posixAccount schema.
   *
   * The posixAccount auxiliary objectclass (RFC 2307) provides Unix/POSIX system account
   * information for individuals (People only). Attributes are enabled via the direct boolean
   * columns of the schema configuration:
   *
   * Supported attributes and rationale:
   * - cn (Common Name):
   *   - Single-valued. Enabled via boolean flag `cn` (required by RFC 2307).
   *   - User's common name for Unix account identification.
   * - uid (User Login Name):
   *   - Single-valued. Enabled via boolean flag `uid` (required by RFC 2307).
   *   - Unix username used to authenticate and log into POSIX systems.
   * - uidNumber (Numeric User ID):
   *   - Single-valued integer string. Enabled via boolean flag `uid_number` (required by RFC 2307).
   *   - Unique numeric identifier for the POSIX user account.
   * - gidNumber (Numeric Primary Group ID):
   *   - Single-valued integer string. Enabled via boolean flag `gid_number` (required by RFC 2307).
   *   - Numeric identifier of the user's primary POSIX group.
   * - homeDirectory:
   *   - Single-valued. Enabled via boolean flag `home_directory` (required by RFC 2307).
   *   - Absolute path to the user's home directory (eg '/home/jdoe').
   * - loginShell:
   *   - Single-valued. Enabled via boolean flag `login_shell`.
   *   - Default Unix shell path (eg '/bin/bash').
   * - gecos:
   *   - Single-valued. Enabled via boolean flag `gecos`.
   *   - General user account information string (full name, office, phone).
   * - userPassword:
   *   - Multi-valued. Enabled via boolean flag `user_password`.
   *   - Password hash for Unix authentication.
   *
   * Data source:
   * - The Person's Unix Cluster Accounts (unix_cluster_accounts, marshalled by the UnixCluster
   *   plugin, Active and Grace Period only). If a Unix Cluster is selected in cluster_id, only
   *   that Cluster's Accounts are considered. Otherwise, all complete Accounts are ordered by Unix
   *   Cluster and Account. Since posixAccount attributes are single-valued, uidNumber, gidNumber,
   *   homeDirectory, loginShell and gecos come from the first complete Account; uid lists the
   *   usernames of the considered Accounts. Use voPosixAccount to provision several Accounts
   *   with their own values.
   * - cn is the Person's Primary Name, as for the person schema.
   * - If the Person has no Account, nothing is emitted on add, and the Posix attributes are
   *   cleared on modify/rename (without objectClass, which removes posixAccount). uid and cn
   *   are shared with other schemas and are not cleared.
   *
   * Example (add for a Person with one Account, see PosixSchemaTrait for the input data):
   * <code>
   * [
   *   'objectClass'   => ['posixAccount'],
   *   'cn'            => 'Bob Builder',
   *   'uid'           => ['bb0@myvo.org'],
   *   'uidNumber'     => '6030',
   *   'gidNumber'     => '6030',
   *   'homeDirectory' => '/hpc/b/b/bb0@myvo.org',
   *   'loginShell'    => '/bin/zsh',
   *   'gecos'         => 'Bob Builder'
   * ]
   * </code>
   *
   * Example (modify/rename for a Person who no longer has an Account; posixAccount is removed):
   * <code>
   * [
   *   'uidNumber'     => [],
   *   'gidNumber'     => [],
   *   'homeDirectory' => [],
   *   'loginShell'    => [],
   *   'gecos'         => []
   * ]
   * </code>
   *
   * @param EntityInterface $schema Active posixAccount schema configuration entity.
   * @param EntityInterface $ldapProvisioner The LDAP provisioner configuration entity.
   * @param string $className Provisioned model name ('People' or 'Groups').
   * @param object $data Provisioned entity (eg: Person).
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

    // posixAccount applies to People provisions only
    if ($className !== 'People' || !($data instanceof Person)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    $accounts = $this->posixAccounts(
      $data,
      !empty($schema->cluster_id) ? (int)$schema->cluster_id : null
    );

    if (empty($accounts)) {
      if (!$isModifyLike) {
        return $ret;
      }

      // Clear the attributes only this schema manages. No objectClass is added, so
      // posixAccount is removed by the (replacing) modify along with its attributes.
      foreach ([
        'uid_number'     => 'uidNumber',
        'gid_number'     => 'gidNumber',
        'home_directory' => 'homeDirectory',
        'login_shell'    => 'loginShell',
        'gecos'          => 'gecos'
      ] as $flag => $attr) {
        if (!empty($schema->$flag)) {
          $ret[$attr] = [];
        }
      }

      return $ret;
    }

    $account = $accounts[0];

    if (!empty($schema->cn)) {
      $cn = $this->renderName($data->primary_name ?? new \stdClass());
      $ret['cn'] = ($cn !== '') ? $cn : (string)$account->username;
    }

    if (!empty($schema->uid)) {
      $ret['uid'] = $this->uniquePosixValues('uid', array_map(static fn($a) => $a->username, $accounts));
    }

    if (!empty($schema->uid_number)) {
      $ret['uidNumber'] = (string)$account->uid;
    }

    if (!empty($schema->gid_number)) {
      $ret['gidNumber'] = (string)$account->gid_number;
    }

    if (!empty($schema->home_directory)) {
      $ret['homeDirectory'] = (string)$account->home_directory;
    }

    if (!empty($schema->login_shell)) {
      $ret['loginShell'] = !empty($account->login_shell) ? (string)$account->login_shell : ($isModifyLike ? [] : null);
    }

    if (!empty($schema->gecos)) {
      $ret['gecos'] = !empty($account->gecos) ? (string)$account->gecos : ($isModifyLike ? [] : null);
    }

    $ret = array_filter($ret, static fn($v) => $v !== null);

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

    foreach ([
      'cn',
      'uid_number',
      'gid_number',
      'user_password',
      'gecos',
      'login_shell',
      'home_directory'
    ] as $f) {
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
    return 'posixAccount';
  }
}
