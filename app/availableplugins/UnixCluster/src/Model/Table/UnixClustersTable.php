<?php
/**
 * COmanage Registry Unix Clusters Table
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

namespace UnixCluster\Model\Table;

use App\Lib\Enum\ClusterStatusEnum;
use App\Lib\Enum\ProvisioningContextEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\Cluster;
use App\Model\Entity\Person;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validation;
use Cake\Validation\Validator;
use UnixCluster\Lib\Enum\DefaultGroupModeEnum;
use UnixCluster\Lib\Enum\UnixClusterAccountStatusEnum;
use UnixCluster\Lib\Enum\UnixClusterGroupOriginEnum;
use UnixCluster\Lib\Enum\UnixClusterSyncModeEnum;
use UnixCluster\Lib\Enum\UnixShellEnum;
use UnixCluster\Model\Entity\UnixCluster;

class UnixClustersTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \UnixCluster\Lib\Traits\DerivationSummaryTrait;

  // Identifier Type foreign keys configured on a Unix Cluster. The first two
  // are applied to Person Identifiers, the second two to Group Identifiers,
  // but all of them are Identifiers.type Types.
  public const TYPE_FIELDS = [
    'username_type_id',
    'uid_type_id',
    'groupname_type_id',
    'gid_type_id'
  ];

  /**
   * Perform Cake Model initialization.
   *
   * @since  COmanage Registry v5.4.0
   * @param  array  $config Configuration options passed to constructor
   */

  public function initialize(array $config): void {
    // Timestamp behavior handles created/modified updates
    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    // Define associations
    $this->belongsTo('Clusters');
    $this->belongsTo('UsernameTypes')
         ->setClassName('Types')
         ->setForeignKey('username_type_id')
         ->setProperty('username_type');
    $this->belongsTo('UidTypes')
         ->setClassName('Types')
         ->setForeignKey('uid_type_id')
         ->setProperty('uid_type');
    $this->belongsTo('GroupnameTypes')
         ->setClassName('Types')
         ->setForeignKey('groupname_type_id')
         ->setProperty('groupname_type');
    $this->belongsTo('GidTypes')
         ->setClassName('Types')
         ->setForeignKey('gid_type_id')
         ->setProperty('gid_type');
    $this->belongsTo('DefaultGroups')
         ->setClassName('Groups')
         ->setForeignKey('default_group_id')
         ->setProperty('default_group');

    $this->hasMany('UnixCluster.UnixClusterGroups')
         ->setDependent(true)
         ->setForeignKey('unix_cluster_id')
         ->setCascadeCallbacks(true);
    $this->hasMany('UnixCluster.UnixClusterAccounts')
         ->setDependent(true)
         ->setForeignKey('unix_cluster_id')
         ->setCascadeCallbacks(true);

    // Relations from the perspective of Core models, so that Types and Groups
    // in use by a Unix Cluster (or as the Primary Group of an Account) are
    // protected, Unix Cluster Groups are removed along with their Group (or
    // the Person they were created for), and Accounts are removed along with
    // their Person.
    $this->hasManyPlugins([
      'Types' => [
        [
          'alias' => 'UnixClusterUsernameTypes',
          'targetModel' => 'UnixCluster.UnixClusters',
          'config' => [
            'foreignKey' => 'username_type_id'
          ]
        ],
        [
          'alias' => 'UnixClusterUidTypes',
          'targetModel' => 'UnixCluster.UnixClusters',
          'config' => [
            'foreignKey' => 'uid_type_id'
          ]
        ],
        [
          'alias' => 'UnixClusterGroupnameTypes',
          'targetModel' => 'UnixCluster.UnixClusters',
          'config' => [
            'foreignKey' => 'groupname_type_id'
          ]
        ],
        [
          'alias' => 'UnixClusterGidTypes',
          'targetModel' => 'UnixCluster.UnixClusters',
          'config' => [
            'foreignKey' => 'gid_type_id'
          ]
        ]
      ],
      'Groups' => [
        [
          'alias' => 'UnixClusterDefaultGroups',
          'targetModel' => 'UnixCluster.UnixClusters',
          'config' => [
            'foreignKey' => 'default_group_id'
          ]
        ],
        [
          'targetModel' => 'UnixCluster.UnixClusterGroups',
          'config' => [
            'dependent' => true,
            'cascadeCallbacks' => true
          ]
        ]
      ],
      'People' => [
        [
          'targetModel' => 'UnixCluster.UnixClusterGroups',
          'config' => [
            'dependent' => true,
            'cascadeCallbacks' => true
          ]
        ],
        [
          'targetModel' => 'UnixCluster.UnixClusterAccounts',
          'config' => [
            'dependent' => true,
            'cascadeCallbacks' => true
          ]
        ]
      ]
    ]);

    $this->setDisplayField('cluster_id');

    $this->setPrimaryLink(['cluster_id']);
    $this->setRequiresCO(true);
    $this->setRedirectGoal('self');

    $this->setAutoViewVars([
      'syncModes' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixClusterSyncModeEnum'
      ],
      'defaultShells' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixShellEnum'
      ],
      'defaultGroupModes' => [
        'type' => 'enum',
        'class' => 'UnixCluster.DefaultGroupModeEnum'
      ],
      'usernameTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'uidTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'groupnameTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'gidTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ]
      // defaultGroups is set by the controller, since only Groups mapped as
      // Unix Cluster Groups of the current Unix Cluster may be selected
    ]);

    $this->setViewContains(['Clusters']);
    $this->setEditContains(['Clusters']);
    $this->setIndexContains(['Clusters']);

    $this->setPermissions([
      'ui' => [
        // Actions that operate over an entity (ie: require an $id)
        'entity' => [
          'delete' =>   false, // Delete the pluggable object instead
          'edit' =>     ['platformAdmin', 'coAdmin'],
          // Linked from the Cluster Status page, see UnixClustersController::manage()
          'manage' =>   ['platformAdmin', 'coAdmin'],
          'view' =>     ['platformAdmin', 'coAdmin']
        ],
        // Actions that operate over a table (ie: do not require an $id)
        'table' => [
          'add' =>      ['platformAdmin', 'coAdmin'],
          'index' =>    ['platformAdmin', 'coAdmin']
        ]
      ]
    ]);
  }

  /**
   * Assign a Unix Cluster Account for a Person, in accordance with the Unix
   * Cluster configuration. At most one Account is created automatically per
   * Person, any additional Accounts must be created manually.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster  Cluster, as passed by ClustersTable::assign()
   * @param  int     $personId Person ID
   * @return bool              true if an Account was created, false if the Person already has one
   * @throws \RuntimeException
   */

  public function assign(Cluster $cluster, int $personId): bool {
    $unixCluster = $this->getForCluster($cluster);

    if($this->UnixClusterAccounts->exists([
         'UnixClusterAccounts.unix_cluster_id' => $unixCluster->id,
         'UnixClusterAccounts.person_id'       => $personId
       ])) {
      return false;
    }

    $person = $this->lookupPerson($cluster, $personId);

    $username = $this->requireUsername($unixCluster, $person);
    $uid = $this->requireUid($unixCluster, $person);

    $cxn = $this->getConnection();
    $cxn->begin();

    try {
      $defaultGroup = $this->resolveDefaultGroup($unixCluster, $person, $username, $uid);

      $account = $this->UnixClusterAccounts->newEntity([
        'unix_cluster_id'  => $unixCluster->id,
        'person_id'        => $personId,
        // The Account keeps the Sync Mode the Unix Cluster had when it was created
        'sync_mode'        => $unixCluster->sync_mode,
        'status'           => UnixClusterAccountStatusEnum::Active,
        'username'         => $username,
        'uid'              => (int)$uid,
        'gecos'            => $this->UnixClusterAccounts->calculateGecos($person->primary_name ?? null),
        'login_shell'           => $unixCluster->default_shell,
        'home_directory'        => $this->UnixClusterAccounts->calculateHomeDirectory($unixCluster, $username),
        'unix_cluster_group_id' => $defaultGroup['unix_cluster_group_id'],
        'valid_from'            => null,
        'valid_through'    => null
      ]);

      // UnixClusterAccountsTable::localAfterSave() records the Person's history,
      // using this comment instead of the one for a manually added Account
      $this->UnixClusterAccounts->saveOrFail($account, [
        'historyComment' => __d('unix_cluster', 'result.UnixClusterAccounts.assigned', [
          $username,
          $uid,
          $cluster->description
        ])
      ]);

      $cxn->commit();
    }
    catch(\Exception $e) {
      $cxn->rollback();

      throw new \RuntimeException($e->getMessage());
    }

    // Now that the transaction has been committed, provision the new personal Group
    // and the Person (whose provisioning data now includes the new Account)
    if($defaultGroup['created']) {
      $this->provisionGroup($defaultGroup['group_id']);
    }

    $this->provisionPerson($personId);

    // The new username is a member (eg: memberUid) of the Person's Unix Cluster Groups
    $this->UnixClusterGroups->requestMemberGroupsProvisioning($unixCluster->id, $personId);

    return true;
  }

  /**
   * Callback before data is marshaled into an entity.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event   beforeMarshal event
   * @param  ArrayObject    $data    Entity data
   * @param  ArrayObject    $options Callback options
   */

  public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options) {
    // A Default Group only applies in Specific Group mode. The UI hides the field
    // in Personal Group mode, so drop any stale value rather than failing the save.
    if(!empty($data['default_group_mode'])
       && $data['default_group_mode'] == DefaultGroupModeEnum::Personal) {
      $data['default_group_id'] = null;
    }
  }

  /**
   * Define business rules.
   *
   * @since  COmanage Registry v5.4.0
   * @param  RulesChecker $rules RulesChecker object
   * @return RulesChecker
   */

  public function buildRules(RulesChecker $rules): RulesChecker {
    foreach(self::TYPE_FIELDS as $field) {
      $rules->add([$this, 'ruleValidIdentifierType'],
                  'validIdentifierType_' . $field,
                  ['errorField' => $field, 'typeField' => $field]);
    }

    $rules->add([$this, 'ruleValidDefaultGroup'],
                'validDefaultGroup',
                ['errorField' => 'default_group_id']);

    return $rules;
  }

  /**
   * Generate a display field for the given entity, using the parent Cluster's description.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity Unix Cluster entity
   * @return string|null             Display field, or null if not available
   */

  public function generateDisplayField(EntityInterface $entity): ?string {
    if(empty($entity->cluster) || empty($entity->cluster->description)) {
      return null;
    }

    return (string)$entity->cluster->description;
  }

  /**
   * Find the Unix Cluster configuration for a Cluster, with its parent Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster          $cluster Cluster
   * @return UnixCluster|null          Unix Cluster configuration, or null if not found
   */

  protected function findForCluster(Cluster $cluster): ?UnixCluster {
    return $this->find()
                ->where(['UnixClusters.cluster_id' => $cluster->id])
                ->contain(['Clusters'])
                ->first();
  }

  /**
   * Obtain the Unix Cluster configuration for a Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster     $cluster Cluster
   * @return UnixCluster          Unix Cluster configuration
   * @throws \RuntimeException
   */

  public function getForCluster(Cluster $cluster): UnixCluster {
    $unixCluster = $this->findForCluster($cluster);

    if(empty($unixCluster)) {
      throw new \RuntimeException(__d('error', 'notfound', [__d('unix_cluster', 'controller.UnixClusters', [1]) . ' ' . $cluster->id]));
    }

    return $unixCluster;
  }


  /**
   * Describe how a Group is mapped to the Unix Cluster of a Cluster, for display
   * on the Group's page.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster Cluster
   * @param  int     $groupId Group ID
   * @return array            Empty if the Group is not mapped, otherwise an array with 'link' (URL array) and 'comment'
   */

  public function groupClusters(Cluster $cluster, int $groupId): array {
    $unixCluster = $this->findForCluster($cluster);

    if(empty($unixCluster)) {
      return [];
    }

    $unixClusterGroup = $this->UnixClusterGroups->find()
                                                ->where([
                                                  'UnixClusterGroups.unix_cluster_id' => $unixCluster->id,
                                                  'UnixClusterGroups.group_id' => $groupId
                                                ])
                                                ->contain(['Groups' => ['Identifiers']])
                                                ->first();

    if(empty($unixClusterGroup)) {
      return [];
    }

    $origin = $unixClusterGroup->origin ?? UnixClusterGroupOriginEnum::Manual;

    $notes = [__d('unix_cluster', 'enumeration.UnixClusterGroupOriginEnum.' . $origin)];

    if(!empty($unixCluster->default_group_id) && $unixCluster->default_group_id == $groupId) {
      $notes[] = __d('unix_cluster', 'field.UnixClusters.default_group_id');
    }

    // Same usability check as the Unix Cluster Groups index
    $d = $this->UnixClusterGroups->describeGroup($unixClusterGroup, $unixCluster);

    $notes[] = __d('unix_cluster', $d['usable']
                                   ? 'information.UnixClusterGroups.usable'
                                   : 'information.UnixClusterGroups.unusable');

    return [
      'link' => [
        'plugin'     => 'UnixCluster',
        'controller' => 'UnixClusterGroups',
        'action'     => 'index',
        '?'          => ['unix_cluster_id' => $unixCluster->id]
      ],
      'comment' => implode(', ', $notes)
    ];
  }

  /**
   * Obtain the description of the parent Cluster of a Unix Cluster configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return string|null              Cluster description, or null if not available
   */

  public function lookupClusterDescription(UnixCluster $unixCluster): ?string {
    if(!empty($unixCluster->cluster->description)) {
      return $unixCluster->cluster->description;
    }

    if(!empty($unixCluster->cluster_id)) {
      return $this->Clusters->get($unixCluster->cluster_id)->description;
    }

    return null;
  }

  /**
   * Obtain a Person in the Cluster's CO, with Primary Name.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster  Cluster
   * @param  int     $personId Person ID
   * @return Person            Person
   * @throws \RuntimeException
   */

  protected function lookupPerson(Cluster $cluster, int $personId): Person {
    $person = $this->Clusters->Cos->People->find()
                                          ->where([
                                            'People.id'    => $personId,
                                            // This ensures the Person is in the same CO as the Cluster
                                            'People.co_id' => $cluster->co_id
                                          ])
                                          ->contain(['PrimaryName'])
                                          ->first();

    if(empty($person)) {
      throw new \RuntimeException(__d('error', 'notfound', [__d('controller', 'People', [1]) . ' ' . $personId]));
    }

    return $person;
  }

  /**
   * Obtain the display names of the Types configured on a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return array                    Type display names (or null if not set), keyed on TYPE_FIELDS
   */

  protected function lookupTypeNames(UnixCluster $unixCluster): array {
    $typeIds = array_filter(array_map(
      fn($f) => !empty($unixCluster->$f) ? (int)$unixCluster->$f : null,
      array_combine(self::TYPE_FIELDS, self::TYPE_FIELDS)
    ));

    $names = [];

    if(!empty($typeIds)) {
      $names = $this->UsernameTypes->find('list', keyField: 'id', valueField: 'display_name')
                                   ->where(['id IN' => array_values($typeIds)])
                                   ->toArray();
    }

    $ret = [];

    foreach(self::TYPE_FIELDS as $field) {
      $ret[$field] = isset($typeIds[$field]) ? ($names[$typeIds[$field]] ?? null) : null;
    }

    return $ret;
  }

  /**
   * Obtain the Groups mapped as Unix Cluster Groups of a Unix Cluster, suitable
   * for use as the Default Group.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int   $unixClusterId Unix Cluster ID
   * @return array                Array of Group names, keyed on Group ID
   */

  public function mappedGroups(int $unixClusterId): array {
    return $this->DefaultGroups->find('list', keyField: 'id', valueField: 'name')
                               ->where(['DefaultGroups.id IN' => $this->UnixClusterGroups->mappedGroupIds($unixClusterId)])
                               ->orderBy(['DefaultGroups.name' => 'ASC'])
                               ->toArray();
  }

  /**
   * Marshal the Unix Cluster data for provisioning a Person. Only Accounts in
   * Active or Grace Period status are provisioned, along with the usable Unix
   * Cluster Groups the Person is a member of. Nothing is returned if the Person
   * has no such Account. PeopleTable::marshalProvisioningData() injects the result
   * as unix_cluster_accounts and unix_cluster_groups.
   *
   * Example return:
   * <code>
   * [
   *   'UnixClusterAccounts' => [
   *     [
   *       'id' => 39,
   *       'unix_cluster_id' => 19,
   *       'person_id' => 3869,
   *       'sync_mode' => 'F', // UnixClusterSyncModeEnum::Full ('F') or Manual ('M')
   *       'status' => 'A', // UnixClusterAccountStatusEnum::Active ('A') or GracePeriod ('GP')
   *       'username' => 'bb0@myvo.org',
   *       'uid' => 6030,
   *       'gecos' => 'Bob Builder',
   *       'login_shell' => '/bin/zsh',
   *       'home_directory' => '/hpc/b/b/bb0@myvo.org',
   *       'unix_cluster_group_id' => 16,
   *       'valid_from' => null,
   *       'valid_through' => null,
   *       'unix_cluster_group' => [
   *         'id' => 16,
   *         'unix_cluster_id' => 19,
   *         'group_id' => 13081,
   *         'origin' => 'P',
   *         'person_id' => 3869,
   *         'group' => [
   *           'id' => 13081,
   *           'co_id' => 2,
   *           'name' => 'bb0@myvo.org UnixCluster Group',
   *           'status' => 'A',
   *           'identifiers' => [
   *             ['id' => 9101, 'group_id' => 13081, 'type_id' => 31, 'identifier' => 'bb0@myvo.org', 'status' => 'A'], // Group Name Type
   *             ['id' => 9102, 'group_id' => 13081, 'type_id' => 32, 'identifier' => '6030', 'status' => 'A']          // GID Type
   *           ]
   *         ]
   *       ],
   *
   *       // Derived for provisioners
   *       'cluster_id' => 3,         // Core Cluster ID (eg: for the Posix schemas' Unix Cluster selector)
   *       'scope' => 'hpc-cluster',  // See provisioningScope()
   *       'gid_number' => '6030'     // GID Identifier of the Primary Group, or null
   *     ]
   *   ],
   *   'UnixClusterGroups' => [
   *     [
   *       'id' => 14,
   *       'unix_cluster_id' => 19,
   *       'group_id' => 13079,
   *       'origin' => 'M', // UnixClusterGroupOriginEnum::Manual ('M') or Personal ('P')
   *       'person_id' => null, // The owning Person, for origin Personal
   *       'group' => [
   *         'id' => 13079,
   *         'co_id' => 2,
   *         'name' => 'hpc-users',
   *         'status' => 'A',
   *         'identifiers' => [
   *           ['id' => 9110, 'group_id' => 13079, 'type_id' => 31, 'identifier' => 'hpc-users', 'status' => 'A'],
   *           ['id' => 9111, 'group_id' => 13079, 'type_id' => 32, 'identifier' => '30001', 'status' => 'A']
   *         ]
   *       ],
   *
   *       // Derived for provisioners, see UnixClusterGroupsTable::annotateForProvisioning()
   *       'cluster_id' => 3,
   *       'scope' => 'hpc-cluster',
   *       'group_name' => 'hpc-users', // Group Name Identifier
   *       'gid_number' => '30001'      // GID Identifier
   *     ]
   *   ]
   * ]
   * </code>
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster  Cluster
   * @param  int     $personId Person ID
   * @return array             Array of entities to provision, keyed on model name
   */

  public function marshalProvisioningData(Cluster $cluster, int $personId): array {
    $unixCluster = $this->findForCluster($cluster);

    if(empty($unixCluster)) {
      return [];
    }

    $accounts = $this->UnixClusterAccounts->findForPerson(
      $unixCluster->id,
      $personId,
      UnixClusterAccountStatusEnum::provisionableStatuses()
    );

    if(empty($accounts)) {
      return [];
    }

    // Provisioners (eg: the LDAP Posix schemas) don't know the Unix Cluster
    // configuration, so the derived values are added to each entity: scope (the
    // Unix Cluster's label) and gid_number (the GID of the Primary Group) on
    // Accounts, and scope, group_name, gid_number and the core Cluster ID on
    // Unix Cluster Groups.
    $scope = $this->provisioningScope($unixCluster);

    foreach($accounts as $account) {
      $account->set('cluster_id', $unixCluster->cluster_id);
      $account->set('scope', $scope);
      $account->set('gid_number', $this->UnixClusterGroups->groupIdentifierValue(
        $account->unix_cluster_group->group->identifiers ?? [],
        $unixCluster->gid_type_id
      ));
    }

    $unixClusterGroups = $this->UnixClusterGroups->provisionableGroups($unixCluster, $personId);

    foreach($unixClusterGroups as $unixClusterGroup) {
      $this->UnixClusterGroups->annotateForProvisioning($unixClusterGroup, $unixCluster, $scope);
    }

    return [
      'UnixClusterAccounts' => $accounts,
      'UnixClusterGroups'   => $unixClusterGroups
    ];
  }

  /**
   * Marshal the Unix Cluster data for provisioning a Group. This is an opt-in
   * Cluster plugin hook called by GroupsTable::marshalProvisioningData(). Only a
   * Group mapped to this Unix Cluster, active and usable, is returned, with the
   * usernames of its members' Accounts. GroupsTable::marshalProvisioningData()
   * injects the result as unix_cluster_groups.
   *
   * Example return:
   * <code>
   * [
   *   'UnixClusterGroups' => [
   *     [
   *       'id' => 14,
   *       'unix_cluster_id' => 19,
   *       'group_id' => 13079,
   *       'origin' => 'M', // UnixClusterGroupOriginEnum::Manual ('M') or Personal ('P')
   *       'person_id' => null,
   *       'group' => [
   *         'id' => 13079,
   *         'co_id' => 2,
   *         'name' => 'hpc-users',
   *         'status' => 'A',
   *         'identifiers' => [
   *           ['id' => 9110, 'group_id' => 13079, 'type_id' => 31, 'identifier' => 'hpc-users', 'status' => 'A'], // Group Name Type
   *           ['id' => 9111, 'group_id' => 13079, 'type_id' => 32, 'identifier' => '30001', 'status' => 'A']      // GID Type
   *         ]
   *       ],
   *
   *       // Derived for provisioners, see UnixClusterGroupsTable::marshalGroup()
   *       'cluster_id' => 3,
   *       'scope' => 'hpc-cluster',
   *       'group_name' => 'hpc-users',
   *       'gid_number' => '30001',
   *       // Usernames of the Active/Grace Period Accounts in this Unix Cluster of the
   *       // Group's valid members whose Person is Active or in Grace Period
   *       'member_uids' => ['bb0@myvo.org', 'mc0@myvo.org']
   *     ]
   *   ]
   * ]
   * </code>
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster Cluster
   * @param  int     $groupId Group ID
   * @return array            Array of entities to provision, keyed on model name
   */

  public function marshalGroupProvisioningData(Cluster $cluster, int $groupId): array {
    $unixCluster = $this->findForCluster($cluster);

    if(empty($unixCluster)) {
      return [];
    }

    $unixClusterGroup = $this->UnixClusterGroups->marshalGroup(
      $unixCluster,
      $groupId,
      $this->provisioningScope($unixCluster)
    );

    if(empty($unixClusterGroup)) {
      return [];
    }

    return ['UnixClusterGroups' => [$unixClusterGroup]];
  }

  /**
   * Calculate the label used to scope provisioned values to this Unix Cluster
   * (eg: the voPosixAccount scope-* attribute option). The label is derived
   * from the Cluster description, using only lower case letters, digits and
   * hyphens (as permitted in an LDAP attribute option), and falls back to the
   * Cluster ID.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return string                   Label
   */

  public function provisioningScope(UnixCluster $unixCluster): string {
    $label = strtolower((string)$this->lookupClusterDescription($unixCluster));
    $label = trim((string)preg_replace('/[^a-z0-9]+/', '-', $label), '-');

    return $label !== '' ? $label : 'cluster-' . $unixCluster->cluster_id;
  }

  /**
   * Request provisioning for a Group. A failure is logged, but not raised, since
   * the Group has already been committed.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int $groupId Group ID
   */

  protected function provisionGroup(int $groupId): void {
    try {
      $this->DefaultGroups->requestProvisioning(id: $groupId, context: ProvisioningContextEnum::Automatic);
    }
    catch(\Exception $e) {
      $this->llog('error', "Provisioning failed for Group $groupId: " . $e->getMessage());
    }
  }

  /**
   * Request provisioning for a Person. A failure is logged, but not raised, since
   * the Account has already been committed.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int $personId Person ID
   */

  protected function provisionPerson(int $personId): void {
    try {
      $this->Clusters->Cos->People->requestProvisioning(id: $personId, context: ProvisioningContextEnum::Automatic);
    }
    catch(\Exception $e) {
      $this->llog('error', "Provisioning failed for Person $personId: " . $e->getMessage());
    }
  }

  /**
   * Obtain the UID for a new Account from the Person's Identifiers. The UID must
   * exist, must be a positive integer, and must not be in use by another Account
   * in this Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person
   * @return string                   UID
   * @throws \RuntimeException
   */

  protected function requireUid(UnixCluster $unixCluster, Person $person): string {
    $uid = $this->Clusters->Cos->People->Identifiers->lookupForPerson((int)$unixCluster->uid_type_id, $person->id);

    if($uid === null) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.uid.missing', [
        $this->lookupTypeNames($unixCluster)['uid_type_id'] ?? $unixCluster->uid_type_id
      ]));
    }

    // A UID must be a positive integer
    if(!Validation::naturalNumber($uid)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.uid.invalid', [$uid]));
    }

    if($this->UnixClusterAccounts->isInUse($unixCluster->id, 'uid', (int)$uid)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusterAccounts.uid.exists', [$uid]));
    }

    return $uid;
  }

  /**
   * Obtain the username for a new Account from the Person's Identifiers. The
   * username must exist and must not be in use by another Account in this Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person
   * @return string                   Username
   * @throws \RuntimeException
   */

  protected function requireUsername(UnixCluster $unixCluster, Person $person): string {
    $username = $this->Clusters->Cos->People->Identifiers->lookupForPerson((int)$unixCluster->username_type_id, $person->id);

    if($username === null) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.username.missing', [
        $this->lookupTypeNames($unixCluster)['username_type_id'] ?? $unixCluster->username_type_id
      ]));
    }

    $maxLength = $this->UnixClusterAccounts->usernameMaxLength();

    if(mb_strlen($username) > $maxLength) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.username.length', [$username, $maxLength]));
    }

    if($this->UnixClusterAccounts->isInUse($unixCluster->id, 'username', $username)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusterAccounts.username.exists', [$username]));
    }

    return $username;
  }

  /**
   * Determine the Default Group of a new Account, in accordance with the
   * Default Group Mode.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person
   * @param  string      $username    Username of the new Account
   * @param  string      $uid         UID of the new Account
   * @return array                    Array of 'group_id' and 'created' (true if a new Group was created)
   * @throws \RuntimeException
   */

  protected function resolveDefaultGroup(
    UnixCluster $unixCluster,
    Person $person,
    string $username,
    string $uid
  ): array {
    return match($unixCluster->default_group_mode) {
      DefaultGroupModeEnum::Specific => array_merge(
        $this->verifySpecificDefaultGroup($unixCluster, $person),
        ['created' => false]
      ),
      DefaultGroupModeEnum::Personal => $this->UnixClusterGroups->findOrCreatePersonalGroup($unixCluster, $person, $username, $uid),
      default => throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.mode'))
    };
  }

  /**
   * Application Rule to determine if the Default Group is valid. If set, the Default
   * Group Mode must be Specific Group, and the Group must be mapped as one of the
   * Unix Cluster's Unix Cluster Groups. An empty Default Group is permitted (since
   * no Groups can be mapped before the configuration is first saved). That the Group
   * is in the same CO is enforced by the core RuleBuilderEventListener (GMR-2).
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be validated
   * @param  array           $options Application rule options
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleValidDefaultGroup(EntityInterface $entity, array $options): string|bool {
    if(empty($entity->default_group_id)) {
      return true;
    }

    if($entity->default_group_mode != DefaultGroupModeEnum::Specific) {
      return __d('unix_cluster', 'error.UnixClusters.default_group_id.mode');
    }

    if(empty($entity->id)
       || !$this->UnixClusterGroups->isMapped($entity->id, (int)$entity->default_group_id)) {
      return __d('unix_cluster', 'error.UnixClusters.default_group_id.mapped');
    }

    return true;
  }

  /**
   * Application Rule to determine if a configured Type is an active Identifier Type.
   * That the Type is in the same CO is enforced by the core RuleBuilderEventListener
   * (GMR-2).
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be validated
   * @param  array           $options Application rule options, including 'typeField'
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleValidIdentifierType(EntityInterface $entity, array $options): string|bool {
    $field = $options['typeField'];

    if(empty($entity->$field) || !$entity->isDirty($field)) {
      return true;
    }

    $type = $this->UsernameTypes->find()
                                ->where(['UsernameTypes.id' => $entity->$field])
                                ->first();

    if(empty($type)
       || $type->attribute != 'Identifiers.type'
       || $type->status != SuspendableStatusEnum::Active) {
      return __d('unix_cluster', 'error.UnixClusters.type_id');
    }

    return true;
  }

  /**
   * Obtain the status of a Person's Unix Cluster Accounts. The Cluster is Active
   * if any Account is Active or in Grace Period, Locked if otherwise any Account
   * is Suspended, and Expired if all Accounts are Deleted. The comment lists each
   * Account with its status.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster  Cluster
   * @param  int     $personId Person ID
   * @return array             Array with 'status' (ClusterStatusEnum) and 'comment' keys
   */

  public function status(Cluster $cluster, int $personId): array {
    $unixCluster = $this->findForCluster($cluster);

    if(empty($unixCluster)) {
      return [
        'status'  => ClusterStatusEnum::NotCreated,
        'comment' => __d('unix_cluster', 'information.UnixClusters.unconfigured')
      ];
    }

    $accounts = $this->UnixClusterAccounts->findForPerson($unixCluster->id, $personId);

    if(empty($accounts)) {
      return [
        'status'  => ClusterStatusEnum::NotCreated,
        'comment' => __d('unix_cluster', 'information.UnixClusterAccounts.none')
      ];
    }

    $statuses = array_map(fn($a) => $a->status, $accounts);

    $status = match(true) {
      !empty(array_intersect($statuses, UnixClusterAccountStatusEnum::provisionableStatuses()))
        => ClusterStatusEnum::Active,
      in_array(UnixClusterAccountStatusEnum::Suspended, $statuses, true)
        => ClusterStatusEnum::Locked,
      default
        => ClusterStatusEnum::Expired
    };

    $list = array_map(
      fn($a) => $a->username . ' (' . __d('unix_cluster', 'enumeration.UnixClusterAccountStatusEnum.' . $a->status) . ')',
      $accounts
    );

    return [
      'status'  => $status,
      'comment' => __d('unix_cluster', 'information.UnixClusterAccounts.registered', [count($accounts), implode(', ', $list)])
    ];
  }

  /**
   * Verify the Default Group of a new Account in Specific Group mode. A Default
   * Group must be set, must be mapped as a Unix Cluster Group of this Unix Cluster,
   * and the Person must be a member of it.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person
   * @return array                    Array with 'group_id' and 'unix_cluster_group_id'
   * @throws \RuntimeException
   */

  protected function verifySpecificDefaultGroup(UnixCluster $unixCluster, Person $person): array {
    if(empty($unixCluster->default_group_id)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.default_group.none'));
    }

    $groupId = (int)$unixCluster->default_group_id;
    $group = $this->DefaultGroups->find()->where(['DefaultGroups.id' => $groupId])->first();
    $groupName = $group->name ?? (string)$groupId;

    $unixClusterGroup = $this->UnixClusterGroups->find()
                                                ->where([
                                                  'UnixClusterGroups.unix_cluster_id' => $unixCluster->id,
                                                  'UnixClusterGroups.group_id'        => $groupId
                                                ])
                                                ->first();

    if(empty($group) || empty($unixClusterGroup)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.default_group.mapped', [$groupName]));
    }

    if(!$this->DefaultGroups->GroupMembers->isMember($groupId, $person->id)) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.default_group.member', [$groupName]));
    }

    return [
      'group_id'              => $groupId,
      'unix_cluster_group_id' => (int)$unixClusterGroup->id
    ];
  }

  /**
   * Set validation rules.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Validator $validator Validator
   * @return Validator            Validator
   */

  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('cluster_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('cluster_id');

    $validator->add('sync_mode', [
      'content' => ['rule' => ['inList', UnixClusterSyncModeEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('sync_mode');

    foreach(self::TYPE_FIELDS as $field) {
      $validator->add($field, [
        'content' => ['rule' => 'isInteger']
      ]);
      $validator->notEmptyString($field);
    }

    $validator->add('default_shell', [
      'content' => ['rule' => ['inList', UnixShellEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('default_shell');

    $this->registerStringValidation($validator, $schema, 'homedir_prefix', true);
    $validator->add('homedir_prefix', [
      'absolute' => [
        'rule'    => ['custom', '/^\//'],
        'message' => __d('unix_cluster', 'error.UnixClusters.homedir_prefix')
      ]
    ]);

    $validator->add('homedir_subdivisions', [
      'content' => [
        'rule'    => ['naturalNumber', true],
        'message' => __d('unix_cluster', 'error.UnixClusters.homedir_subdivisions')
      ]
    ]);
    $validator->allowEmptyString('homedir_subdivisions');

    $validator->add('default_group_mode', [
      'content' => ['rule' => ['inList', DefaultGroupModeEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('default_group_mode');

    $validator->add('default_group_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('default_group_id');

    return $validator;
  }
}
