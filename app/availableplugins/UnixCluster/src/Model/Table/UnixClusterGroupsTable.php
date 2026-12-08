<?php
/**
 * COmanage Registry Unix Cluster Groups Table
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

use App\Lib\Enum\GroupTypeEnum;
use App\Lib\Enum\ProvisioningContextEnum;
use App\Lib\Enum\StatusEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\Person;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validation;
use Cake\Validation\Validator;
use UnixCluster\Lib\Enum\UnixClusterAccountStatusEnum;
use UnixCluster\Lib\Enum\UnixClusterGroupOriginEnum;
use UnixCluster\Model\Entity\UnixCluster;
use UnixCluster\Model\Entity\UnixClusterGroup;

class UnixClusterGroupsTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\SearchFilterTrait;
  use \App\Lib\Traits\TableMetaTrait {
    filterMetadataFields as protected tableMetaFilterMetadataFields;
  }
  use \App\Lib\Traits\ValidationTrait;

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
    $this->belongsTo('UnixCluster.UnixClusters');
    $this->belongsTo('Groups');
    $this->belongsTo('People');
    $this->hasMany('UnixClusterAccounts', [
      'className' => 'UnixCluster.UnixClusterAccounts',
      'foreignKey' => 'unix_cluster_group_id'
    ]);

    $this->setDisplayField('id');

    $this->setPrimaryLink(['UnixCluster.unix_cluster_id']);
    $this->setRequiresCO(true);

    $this->setAutoViewVars([
      'origins' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixClusterGroupOriginEnum'
      ]
      // groups is set by the controller, since only Groups not already
      // mapped to the current Unix Cluster may be selected
    ]);

    // The index derives Group Name and GID from the Group's Identifiers, and
    // names the Person a personal Group was created for
    $this->setIndexContains([
      'Groups' => ['Identifiers'],
      'People' => ['PrimaryName']
    ]);
    $this->setEditContains(['Groups']);
    $this->setViewContains([
      'Groups' => ['Identifiers'],
      'People' => ['PrimaryName']
    ]);

    // The index can be filtered on the Group, in addition to the table's own
    // columns (eg: origin). group_id is a metadata field, so it is listed here to
    // be offered as a filter. It is an exact match on the column, and it is
    // rendered as a select of the Unix Cluster's mapped Groups, which the
    // controller sets as the groups view var.
    $this->setFilterConfig([
      'group_id' => [
        'type' => 'select',
        'model' => null,
        'active' => true,
        'order' => 1
      ]
    ]);

    $this->setPermissions([
      'ui' => [
        // Actions that operate over an entity (ie: require an $id)
        'entity' => [
          'delete' =>   ['platformAdmin', 'coAdmin'],
          'edit' =>     ['platformAdmin', 'coAdmin'],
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
   * Add the derived values provisioners need to a Unix Cluster Group, so that
   * they don't have to know the Unix Cluster configuration: group_name (the
   * Group Name Identifier), gid_number (the GID Identifier), scope (the Unix
   * Cluster's label, see UnixClustersTable::provisioningScope()), cluster_id (the
   * core Cluster ID), and, if given, member_uids (the usernames of the Accounts
   * of the Group's members).
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterGroup $unixClusterGroup Unix Cluster Group, with Group and Group Identifiers
   * @param  UnixCluster      $unixCluster      Unix Cluster configuration
   * @param  string           $scope            Unix Cluster label
   * @param  array|null       $memberUids       Usernames of the members, or null to not set member_uids
   * @return UnixClusterGroup                   Unix Cluster Group, with the derived values set
   */

  public function annotateForProvisioning(
    UnixClusterGroup $unixClusterGroup,
    UnixCluster $unixCluster,
    string $scope,
    ?array $memberUids=null
  ): UnixClusterGroup {
    $d = $this->describeGroup($unixClusterGroup, $unixCluster);

    $unixClusterGroup->set('group_name', $d['groupname']);
    $unixClusterGroup->set('gid_number', $d['gid']);
    $unixClusterGroup->set('scope', $scope);
    $unixClusterGroup->set('cluster_id', $unixCluster->cluster_id);

    if($memberUids !== null) {
      $unixClusterGroup->set('member_uids', $memberUids);
    }

    return $unixClusterGroup;
  }

  /**
   * Obtain the Groups that may be mapped to a Unix Cluster, ie active Groups in
   * the same CO that are not already mapped to it.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int      $unixClusterId  Unix Cluster ID
   * @param  int|null $includeGroupId Group ID to include even though it is mapped (eg: when editing)
   * @return array                    Array of Group names, keyed on Group ID
   */

  public function availableGroups(int $unixClusterId, ?int $includeGroupId=null): array {
    $unixCluster = $this->UnixClusters->get($unixClusterId, contain: ['Clusters']);

    $mapped = $this->mappedGroupIds($unixClusterId);

    if(!empty($includeGroupId)) {
      $mapped->where(['UnixClusterGroups.group_id IS NOT' => $includeGroupId]);
    }

    return $this->Groups->find('list', keyField: 'id', valueField: 'name')
                        ->where([
                          'Groups.co_id'      => $unixCluster->cluster->co_id,
                          'Groups.status'     => SuspendableStatusEnum::Active,
                          'Groups.id NOT IN'  => $mapped
                        ])
                        ->orderBy(['Groups.name' => 'ASC'])
                        ->toArray();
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
    // Origin and the Person a personal Group belongs to are set by the plugin
    // itself (via the 'trustedOrigin' option), never by a submitted form.
    // For manual additions, default origin to Manual so it satisfies validation.
    if(empty($options['trustedOrigin'])) {
      unset($data['person_id']);
      if(empty($data['id'])) {
        $data['origin'] = UnixClusterGroupOriginEnum::Manual;
      } else {
        unset($data['origin']);
      }
    }
  }

  /**
   * Callback before an entity is saved.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface  $event   beforeSave event
   * @param  EntityInterface $entity  Entity to be saved
   * @param  ArrayObject     $options Callback options
   */

  public function beforeSave(EventInterface $event, EntityInterface $entity, ArrayObject $options) {
    // Anything not explicitly created as a personal Group was linked manually
    if($entity->isNew() && empty($entity->origin)) {
      $entity->origin = UnixClusterGroupOriginEnum::Manual;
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
    $rules->add($rules->isUnique(
                  ['unix_cluster_id', 'group_id'],
                  __d('unix_cluster', 'error.UnixClusterGroups.already')
                ),
                'uniqueGroupPerUnixCluster',
                ['errorField' => 'group_id']);

    $rules->add([$this, 'rulePersonalGroupUnchanged'],
                'personalGroupUnchanged',
                ['errorField' => 'group_id']);

    $rules->addDelete([$this, 'ruleNotDefaultGroup'],
                      'notDefaultGroup',
                      ['errorField' => 'group_id']);

    $rules->addDelete([$this, 'ruleNotAccountPrimaryGroup'],
                      'notAccountPrimaryGroup',
                      ['errorField' => 'group_id']);

    return $rules;
  }

  /**
   * Create a personal Group for a Person: the Group itself, its Group Name and GID
   * Identifiers, the Person's membership and ownership, and its mapping as a
   * Unix Cluster Group. The caller is expected to manage the transaction.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person the Group is created for
   * @param  string      $username    Username, used as the Group Name Identifier
   * @param  string      $uid         UID, used as the GID Identifier
   * @return array                    Array of group_id and unix_cluster_group_id
   * @throws \RuntimeException
   */

  protected function createPersonalGroup(
    UnixCluster $unixCluster,
    Person $person,
    string $username,
    string $uid
  ): array {
    $Groups = $this->Groups->getTarget();

    $group = $Groups->newEntity([
      'co_id'       => $person->co_id,
      'cou_id'      => null,
      'name'        => __d('unix_cluster', 'information.UnixClusters.personal_group.name', [$username]),
      'description' => __d('unix_cluster', 'information.UnixClusters.personal_group.desc', [
                         $username,
                         $this->UnixClusters->lookupClusterDescription($unixCluster)
                       ]),
      'open'        => false,
      'status'      => SuspendableStatusEnum::Active,
      'group_type'  => GroupTypeEnum::Standard
    ]);

    // Saving a new Group also creates its Owners Group
    $Groups->saveOrFail($group);

    foreach([
      [$unixCluster->groupname_type_id, $username],
      [$unixCluster->gid_type_id, $uid]
    ] as [$typeId, $value]) {
      $identifier = $Groups->Identifiers->newEntity([
        'group_id'   => $group->id,
        'identifier' => $value,
        'type_id'    => $typeId,
        'login'      => false,
        'status'     => SuspendableStatusEnum::Active
      ]);

      $Groups->Identifiers->saveOrFail($identifier);
    }

    // The Person is a member of the Group, and an owner via its Owners Group
    foreach(array_filter([$group->id, $group->owners_group_id]) as $memberGroupId) {
      $membership = $Groups->GroupMembers->newEntity([
        'group_id'  => $memberGroupId,
        'person_id' => $person->id
      ]);

      $Groups->GroupMembers->saveOrFail($membership);
    }

    $unixClusterGroup = $this->mapPersonalGroup($unixCluster, $group->id, $person->id);

    return [
      'group_id'              => $group->id,
      'unix_cluster_group_id' => $unixClusterGroup->id
    ];
  }

  /**
   * Describe how the Unix attributes of a Unix Cluster Group are derived from
   * its Group, in accordance with the Unix Cluster configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterGroup $unixClusterGroup Unix Cluster Group, with Group and Group Identifiers
   * @param  UnixCluster      $unixCluster      Unix Cluster configuration
   * @return array                              Derived attributes and their status
   */

  public function describeGroup(UnixClusterGroup $unixClusterGroup, UnixCluster $unixCluster): array {
    $group = $unixClusterGroup->group ?? null;

    $groupname = $this->groupIdentifierValue($group->identifiers ?? [], $unixCluster->groupname_type_id);
    $gid = $this->groupIdentifierValue($group->identifiers ?? [], $unixCluster->gid_type_id);
    // A GID must be a positive integer
    $gidValid = ($gid !== null && Validation::naturalNumber($gid));

    return [
      'groupname'     => $groupname,
      'gid'           => $gid,
      'gid_valid'     => $gidValid,
      // A Unix Cluster Group can only be provisioned when both Identifiers are available
      'usable'        => ($groupname !== null && $gidValid),
      // The Group Name Identifier, not the Group name, is what gets provisioned
      'name_differs'  => ($groupname !== null && !empty($group->name) && $groupname !== $group->name)
    ];
  }

  /**
   * Find the Group with an active Identifier of the given type and value.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int    $typeId     Identifier Type ID
   * @param  string $identifier Identifier value
   * @return int|null           Group ID, or null if not found
   */

  protected function findGroupByIdentifier(int $typeId, string $identifier): ?int {
    try {
      return $this->Groups->Identifiers->lookupGroup($typeId, $identifier);
    }
    catch(RecordNotFoundException $e) {
      return null;
    }
  }

  /**
   * Find or create the personal Group to use as the Default Group of a new Account.
   * A Group with an Identifier of the Group Name Type matching the username is used
   * if one exists (and mapped to the Unix Cluster if it isn't already), otherwise a
   * new Group is created. The caller is expected to manage the transaction.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  Person      $person      Person
   * @param  string      $username    Username of the new Account
   * @param  string      $uid         UID of the new Account
   * @return array                    Array of 'group_id', 'unix_cluster_group_id', and 'created' (true if a new Group was created)
   * @throws \RuntimeException
   */

  public function findOrCreatePersonalGroup(
    UnixCluster $unixCluster,
    Person $person,
    string $username,
    string $uid
  ): array {
    $groupId = $this->findGroupByIdentifier($unixCluster->groupname_type_id, $username);

    if(!empty($groupId)) {
      // Make sure the existing Group is available to this Unix Cluster
      $unixClusterGroup = $this->find()
                               ->where([
                                 'UnixClusterGroups.unix_cluster_id' => $unixCluster->id,
                                 'UnixClusterGroups.group_id'        => $groupId
                               ])
                               ->first();

      if(empty($unixClusterGroup)) {
        $unixClusterGroup = $this->mapPersonalGroup($unixCluster, $groupId, $person->id);
      }

      return [
        'group_id'              => $groupId,
        'unix_cluster_group_id' => (int)$unixClusterGroup->id,
        'created'               => false
      ];
    }

    // The new Group's GID is the Account's UID, so it must not already be in use
    $gidGroupId = $this->findGroupByIdentifier($unixCluster->gid_type_id, $uid);

    if(!empty($gidGroupId)) {
      $gidGroup = $this->Groups->get($gidGroupId);

      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.gid.exists', [$uid, $gidGroup->name]));
    }

    try {
      $result = $this->createPersonalGroup($unixCluster, $person, $username, $uid);
    }
    catch(\Exception $e) {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.assign.personal_group', [$e->getMessage()]));
    }

    return [
      'group_id'              => $result['group_id'],
      'unix_cluster_group_id' => $result['unix_cluster_group_id'],
      'created'               => true
    ];
  }

  /**
   * Generate a display field for the given entity, using the Group's name.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity Unix Cluster Group entity
   * @return string|null             Display field, or null if not available
   */

  public function generateDisplayField(EntityInterface $entity): ?string {
    if(!empty($entity->group->name)) {
      return (string)$entity->group->name;
    }

    if(!empty($entity->group_id)) {
      $group = $this->Groups->find()->where(['Groups.id' => $entity->group_id])->first();

      return $group->name ?? null;
    }

    return null;
  }

  /**
   * Obtain the value of the active Identifier of the given type.
   *
   * @since  COmanage Registry v5.4.0
   * @param  iterable $identifiers Identifiers to search
   * @param  int|null $typeId      Identifier Type ID
   * @return string|null           Identifier value, or null if not found
   */

  public function groupIdentifierValue(iterable $identifiers, ?int $typeId): ?string {
    if(empty($typeId)) {
      return null;
    }

    foreach($identifiers as $identifier) {
      if($identifier->type_id == $typeId
         && $identifier->status == SuspendableStatusEnum::Active
         && $identifier->identifier !== null
         && $identifier->identifier !== '') {
        return (string)$identifier->identifier;
      }
    }

    return null;
  }

  /**
   * Filter metadata fields. The Unix Cluster foreign key is the primary link, so
   * it is treated as metadata and not offered as an index filter.
   *
   * @since  COmanage Registry v5.4.0
   * @return array An array of columns distinguished in metadata and non-metadata
   */

  protected function filterMetadataFields() {
    $fields = $this->tableMetaFilterMetadataFields();

    if(isset($fields['unix_cluster_id'])) {
      $fields['meta']['unix_cluster_id'] = $fields['unix_cluster_id'];
      unset($fields['unix_cluster_id']);
    }

    return $fields;
  }

  /**
   * Determine if a Group is mapped as a Unix Cluster Group of a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int  $unixClusterId Unix Cluster ID
   * @param  int  $groupId       Group ID
   * @return bool                true if the Group is mapped, false otherwise
   */

  public function isMapped(int $unixClusterId, int $groupId): bool {
    return $this->exists([
      'UnixClusterGroups.unix_cluster_id' => $unixClusterId,
      'UnixClusterGroups.group_id'        => $groupId
    ]);
  }

  /**
   * Marshal a Unix Cluster Group for provisioning its Group. Only an active,
   * usable Group is provisioned. The usernames of the Active or Grace Period
   * Accounts (in this Unix Cluster) of valid members whose People are Active or
   * in Grace Period are set as member_uids.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  int         $groupId     Group ID
   * @param  string      $scope       Unix Cluster label
   * @return UnixClusterGroup|null    Annotated Unix Cluster Group, or null if the Group is not provisioned
   */

  public function marshalGroup(UnixCluster $unixCluster, int $groupId, string $scope): ?UnixClusterGroup {
    $unixClusterGroup = $this->find()
                             ->where([
                               'UnixClusterGroups.unix_cluster_id' => $unixCluster->id,
                               'UnixClusterGroups.group_id'        => $groupId
                             ])
                             ->contain(['Groups' => ['Identifiers']])
                             ->first();

    if(empty($unixClusterGroup)
       || empty($unixClusterGroup->group)
       || $unixClusterGroup->group->status != SuspendableStatusEnum::Active
       || !$this->describeGroup($unixClusterGroup, $unixCluster)['usable']) {
      return null;
    }

    $personIds = [];

    foreach($this->Groups->GroupMembers->find()
                                       ->where(['GroupMembers.group_id' => $groupId])
                                       ->contain(['People'])
                                       ->all() as $groupMember) {
      if($groupMember->isValid()
         && in_array($groupMember->person->status ?? null, [StatusEnum::Active, StatusEnum::GracePeriod], true)) {
        $personIds[] = (int)$groupMember->person_id;
      }
    }

    $memberUids = [];

    if(!empty($personIds)) {
      $memberUids = $this->UnixClusters->UnixClusterAccounts->find()
                         ->select(['username'])
                         ->where([
                           'UnixClusterAccounts.unix_cluster_id' => $unixCluster->id,
                           'UnixClusterAccounts.person_id IN'    => array_unique($personIds),
                           'UnixClusterAccounts.status IN'       => UnixClusterAccountStatusEnum::provisionableStatuses()
                         ])
                         ->orderBy(['UnixClusterAccounts.username' => 'ASC'])
                         ->all()
                         ->extract('username')
                         ->toList();
    }

    return $this->annotateForProvisioning($unixClusterGroup, $unixCluster, $scope, $memberUids);
  }

  /**
   * Map a Group as the personal Unix Cluster Group of a Person.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  int         $groupId     Group ID
   * @param  int         $personId    ID of the Person the Group belongs to
   * @return UnixClusterGroup         Created Unix Cluster Group entity
   * @throws \RuntimeException
   */

  protected function mapPersonalGroup(UnixCluster $unixCluster, int $groupId, int $personId): UnixClusterGroup {
    // Origin and Person are only accepted with the trustedOrigin option
    $unixClusterGroup = $this->newEntity([
      'unix_cluster_id' => $unixCluster->id,
      'group_id'        => $groupId,
      'origin'          => UnixClusterGroupOriginEnum::Personal,
      'person_id'       => $personId
    ], ['trustedOrigin' => true]);

    $this->saveOrFail($unixClusterGroup);

    return $unixClusterGroup;
  }

  /**
   * Obtain a query for the IDs of the Groups mapped to a Unix Cluster, suitable
   * for use as a subquery.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int         $unixClusterId Unix Cluster ID
   * @return SelectQuery                Query selecting group_id
   */

  public function mappedGroupIds(int $unixClusterId): SelectQuery {
    return $this->find()
                ->select(['UnixClusterGroups.group_id'])
                ->where(['UnixClusterGroups.unix_cluster_id' => $unixClusterId]);
  }

  /**
   * Obtain the Groups mapped to a Unix Cluster, keyed on Unix Cluster Group ID
   * with the Group name as value.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int   $unixClusterId Unix Cluster ID
   * @return array                Array of Group names, keyed on Unix Cluster Group ID
   */

  public function mappedGroupList(int $unixClusterId): array {
    return $this->find()
                ->contain(['Groups'])
                ->where(['UnixClusterGroups.unix_cluster_id' => $unixClusterId])
                ->orderBy(['Groups.name' => 'ASC'])
                ->all()
                ->combine('id', 'group.name')
                ->toArray();
  }

  /**
   * Obtain the number of members of each Group mapped to a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int   $unixClusterId Unix Cluster ID
   * @return array                Member counts, keyed on Group ID
   */

  public function memberCounts(int $unixClusterId): array {
    $groupIds = $this->mappedGroupIds($unixClusterId);

    $GroupMembers = $this->Groups->GroupMembers;

    $query = $GroupMembers->find();

    return $query->select([
                   'group_id',
                   'members' => $query->func()->count('DISTINCT ' . $GroupMembers->aliasField('person_id'))
                 ])
                 ->where([$GroupMembers->aliasField('group_id') . ' IN' => $groupIds])
                 ->groupBy([$GroupMembers->aliasField('group_id')])
                 ->all()
                 ->combine('group_id', 'members')
                 ->toArray();
  }

  /**
   * Obtain the Unix Cluster Groups to provision for a Person, ie those mapped to
   * an active Group the Person is a member of, and usable (with both a Group
   * Name and a valid GID).
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  int         $personId    Person ID
   * @return array                    Array of Unix Cluster Groups, with Group and Group Identifiers
   */

  public function provisionableGroups(UnixCluster $unixCluster, int $personId): array {
    $unixClusterGroups = $this->find()
                              ->where(['UnixClusterGroups.unix_cluster_id' => $unixCluster->id])
                              ->contain(['Groups' => ['Identifiers']])
                              ->all();

    $ret = [];

    foreach($unixClusterGroups as $unixClusterGroup) {
      if(empty($unixClusterGroup->group)
         || $unixClusterGroup->group->status != SuspendableStatusEnum::Active
         || !$this->describeGroup($unixClusterGroup, $unixCluster)['usable']
         || !$this->Groups->GroupMembers->isMember((int)$unixClusterGroup->group_id, $personId)) {
        continue;
      }

      $ret[] = $unixClusterGroup;
    }

    return $ret;
  }

  /**
   * Request provisioning for the Groups mapped to a Unix Cluster that a Person
   * is a member of. The usernames of a Person's Accounts are provisioned as Group
   * members (eg: memberUid), so these Groups need to be reprovisioned when an
   * Account is added, changed or removed. A failure is logged, but not raised.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int $unixClusterId Unix Cluster ID
   * @param  int $personId      Person ID
   */

  public function requestMemberGroupsProvisioning(int $unixClusterId, int $personId): void {
    $groupIds = $this->find()
                     ->select(['group_id'])
                     ->where(['UnixClusterGroups.unix_cluster_id' => $unixClusterId])
                     ->all()
                     ->extract('group_id')
                     ->toList();

    foreach(array_unique($groupIds) as $groupId) {
      try {
        if($this->Groups->GroupMembers->isMember((int)$groupId, $personId)) {
          $this->Groups->requestProvisioning(id: (int)$groupId, context: ProvisioningContextEnum::Automatic);
        }
      }
      catch(\Exception $e) {
        $this->llog('error', "Provisioning failed for Group $groupId: " . $e->getMessage());
      }
    }
  }

  /**
   * Perform a keyword search on the names of the Groups mapped to the
   * Unix Clusters of a CO.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int    $coId  CO ID to constrain search to
   * @param  string $q     String to search for
   * @param  int    $limit Search limit
   * @return iterable      Unix Cluster Groups, with Group and Unix Cluster (and Cluster)
   */

  public function search(int $coId, string $q, int $limit): iterable {
    $whereClause = [];

    foreach(explode(" ", $q) as $t) {
      $whereClause['AND'][] = [
        'LOWER(Groups.name) LIKE' => '%' . strtolower($t) . '%'
      ];
    }

    return $this->find()
                ->where($whereClause)
                ->andWhere(['Clusters.co_id' => $coId])
                ->orderBy(['Groups.name'])
                ->limit($limit)
                ->contain(['Groups', 'UnixClusters' => ['Clusters']])
                ->all();
  }

  /**
   * Application Rule to prevent removal of the Unix Cluster Group that is
   * currently used as the Unix Cluster's Default Group. This only applies to
   * a direct deletion, and not to a deletion cascading from a parent record.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be deleted
   * @param  array           $options Application rule options
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleNotDefaultGroup(EntityInterface $entity, array $options): string|bool {
    if(isset($options['_primary']) && $options['_primary'] === false) {
      return true;
    }

    if($this->UnixClusters->exists([
         'UnixClusters.id'               => $entity->unix_cluster_id,
         'UnixClusters.default_group_id' => $entity->group_id
       ])) {
      return __d('unix_cluster', 'error.UnixClusterGroups.default');
    }

    return true;
  }

  /**
   * Application Rule to prevent removal of a Unix Cluster Group that is
   * currently used as the Primary Group of any Unix Cluster Account.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be deleted
   * @param  array           $options Application rule options
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleNotAccountPrimaryGroup(EntityInterface $entity, array $options): string|bool {
    if(isset($options['_primary']) && $options['_primary'] === false) {
      return true;
    }

    if($this->UnixClusterAccounts->exists([
         'UnixClusterAccounts.unix_cluster_group_id' => $entity->id
       ])) {
      return __d('unix_cluster', 'error.UnixClusterGroups.primary_group');
    }

    return true;
  }

  /**
   * Application Rule to prevent a personal Unix Cluster Group from being
   * pointed at a different Group, since it was created for a specific Person.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be validated
   * @param  array           $options Application rule options
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function rulePersonalGroupUnchanged(EntityInterface $entity, array $options): string|bool {
    if(!$entity->isNew()
       && $entity->isDirty('group_id')
       && $entity->getOriginal('origin') == UnixClusterGroupOriginEnum::Personal) {
      return __d('unix_cluster', 'error.UnixClusterGroups.personal');
    }

    return true;
  }

  /**
   * Set validation rules.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Validator $validator Validator
   * @return Validator            Validator
   */

  public function validationDefault(Validator $validator): Validator {
    $validator->add('unix_cluster_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('unix_cluster_id');

    $validator->add('group_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('group_id');

    $validator->add('origin', [
      'content' => ['rule' => ['inList', UnixClusterGroupOriginEnum::getConstValues()]]
    ]);
    $validator->requirePresence('origin', 'create')
              ->notEmptyString('origin');

    $validator->add('person_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('person_id');

    return $validator;
  }
}
