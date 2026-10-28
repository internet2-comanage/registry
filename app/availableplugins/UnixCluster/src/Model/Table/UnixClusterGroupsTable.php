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

use App\Lib\Enum\SuspendableStatusEnum;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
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
  use \App\Lib\Traits\TableMetaTrait;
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

    $mapped = $this->find()
                   ->select(['group_id'])
                   ->where(['unix_cluster_id' => $unixClusterId]);

    if(!empty($includeGroupId)) {
      $mapped->where(['group_id IS NOT' => $includeGroupId]);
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
    // itself (via the 'trustedOrigin' option), never by a submitted form
    if(empty($options['trustedOrigin'])) {
      unset($data['origin'], $data['person_id']);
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

    $rules->add([$this, 'ruleGroupInCo'],
                'groupInCo',
                ['errorField' => 'group_id']);

    $rules->add([$this, 'rulePersonalGroupUnchanged'],
                'personalGroupUnchanged',
                ['errorField' => 'group_id']);

    $rules->addDelete([$this, 'ruleNotDefaultGroup'],
                      'notDefaultGroup',
                      ['errorField' => 'group_id']);

    return $rules;
  }

  /**
   * Describe how the Unix attributes of a Unix Cluster Group are derived from
   * its CO Group, in accordance with the Unix Cluster configuration.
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
    $gidValid = ($gid !== null && $this->isValidGid($gid));

    return [
      'groupname'     => $groupname,
      'gid'           => $gid,
      'gid_valid'     => $gidValid,
      // A Unix Cluster Group can only be provisioned when both Identifiers are available
      'usable'        => ($groupname !== null && $gidValid),
      // The Group Name Identifier, not the CO Group name, is what gets provisioned
      'name_differs'  => ($groupname !== null && !empty($group->name) && $groupname !== $group->name)
    ];
  }

  /**
   * Generate a display field for the given entity, using the CO Group's name.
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
   * Determine if a value is usable as a Unix GID, ie a positive integer.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $gid Candidate GID
   * @return bool        true if the value is a positive integer, false otherwise
   */

  public function isValidGid(string $gid): bool {
    return (bool)preg_match('/^[1-9][0-9]*$/', $gid);
  }

  /**
   * Obtain the number of members of each Group mapped to a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int   $unixClusterId Unix Cluster ID
   * @return array                Member counts, keyed on Group ID
   */

  public function memberCounts(int $unixClusterId): array {
    $groupIds = $this->find()
                     ->select(['group_id'])
                     ->where(['unix_cluster_id' => $unixClusterId]);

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
   * Application Rule to determine if the Group is in the same CO as the Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be validated
   * @param  array           $options Application rule options
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleGroupInCo(EntityInterface $entity, array $options): string|bool {
    if(empty($entity->group_id) || !$entity->isDirty('group_id')) {
      return true;
    }

    $group = $this->Groups->find()->where(['Groups.id' => $entity->group_id])->first();

    if(empty($group) || $group->co_id != $this->calculateCoForRecord($entity)) {
      return __d('unix_cluster', 'error.UnixClusterGroups.co');
    }

    return true;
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
   * Application Rule to prevent a personal Unix Cluster Group from being
   * pointed at a different CO Group, since it was created for a specific Person.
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
    $validator->allowEmptyString('origin');

    $validator->add('person_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('person_id');

    return $validator;
  }
}
