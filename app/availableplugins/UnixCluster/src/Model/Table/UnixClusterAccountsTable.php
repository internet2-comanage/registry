<?php
/**
 * COmanage Registry Unix Cluster Accounts Table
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

use App\Lib\Enum\ActionEnum;
use App\Lib\Enum\ProvisioningContextEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\Job;
use App\Model\Entity\Name;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validation;
use Cake\Validation\Validator;
use UnixCluster\Lib\Enum\UnixClusterAccountStatusEnum;
use UnixCluster\Lib\Enum\UnixClusterGroupOriginEnum;
use UnixCluster\Lib\Enum\UnixClusterSyncModeEnum;
use UnixCluster\Lib\Enum\UnixShellEnum;
use UnixCluster\Model\Entity\UnixCluster;
use UnixCluster\Model\Entity\UnixClusterAccount;

class UnixClusterAccountsTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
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

    // Accounts are attached to a Person, like other Person attributes
    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Secondary);

    // Define associations
    $this->belongsTo('UnixCluster.UnixClusters');
    $this->belongsTo('People');
    $this->belongsTo('UnixClusterGroups')
         ->setClassName('UnixCluster.UnixClusterGroups')
         ->setForeignKey('unix_cluster_group_id')
         ->setProperty('unix_cluster_group');

    $this->setDisplayField('username');

    $this->setPrimaryLink(['UnixCluster.unix_cluster_id']);
    // deleteWithGroup is a POST without the primary link in its body, so the
    // Unix Cluster is looked up via the Account ID
    $this->setAllowLookupPrimaryLink(['deleteWithGroup']);
    $this->setRequiresCO(true);
    // Return to the Unix Cluster's Accounts for the same Person, see
    // UnixClusterAccountsController::calculateRedirectTarget()
    $this->setRedirectGoal('special');

    $this->setAutoViewVars([
      'statuses' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixClusterAccountStatusEnum'
      ],
      'syncModes' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixClusterSyncModeEnum'
      ],
      'loginShells' => [
        'type' => 'enum',
        'class' => 'UnixCluster.UnixShellEnum'
      ]
    ]);

    // The Person's Identifiers and the Primary Group's Identifiers are used to
    // show where the username, UID and GID are derived from
    $this->setIndexContains([
      'People' => ['PrimaryName', 'Identifiers'],
      'UnixClusterGroups' => ['Groups' => ['Identifiers']]
    ]);
    $this->setEditContains([
      'People' => ['PrimaryName'],
      'UnixClusterGroups' => ['Groups']
    ]);
    $this->setViewContains([
      'People' => ['PrimaryName'],
      'UnixClusterGroups' => ['Groups']
    ]);

    // The Unix Cluster's Accounts can be limited to one Person, as linked from
    // the Cluster Status page (via UnixClustersController::manage()). The primary
    // link (unix_cluster_id) already limits the index to the Unix Cluster's CO.
    $this->setIndexFilter(function (\Cake\Http\ServerRequest $r): ?array {
      $personId = $r->getQuery('person_id');

      if(!empty($personId)) {
        return ['UnixClusterAccounts.person_id' => (int)$personId];
      }

      return null;
    });

    $this->setPermissions([
      'ui' => [
        // Actions that operate over an entity (ie: require an $id)
        'entity' => [
          'delete' =>   ['platformAdmin', 'coAdmin'],
          // Delete the Account together with its personal Group,
          // see UnixClusterAccountsController::deleteWithGroup()
          'deleteWithGroup' => ['platformAdmin', 'coAdmin'],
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
   * Callback before data is marshaled into an entity.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event   beforeMarshal event
   * @param  ArrayObject    $data    Entity data
   * @param  ArrayObject    $options Callback options
   */

  public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options) {
    // New Accounts default to Active. Manually created Accounts apply no derivation
    // rules, but take their login shell and sync mode from the Unix Cluster if
    // not otherwise provided.
    if(!empty($data['id'])) {
      return;
    }

    if(empty($data['status'])) {
      $data['status'] = UnixClusterAccountStatusEnum::Active;
    }

    if(!empty($data['unix_cluster_id'])
       && (empty($data['login_shell']) || empty($data['sync_mode']))) {
      $unixCluster = $this->UnixClusters->find()
                                        ->where(['UnixClusters.id' => (int)$data['unix_cluster_id']])
                                        ->first();

      if(!empty($unixCluster)) {
        if(empty($data['login_shell'])) {
          $data['login_shell'] = $unixCluster->default_shell;
        }

        if(empty($data['sync_mode'])) {
          $data['sync_mode'] = $unixCluster->sync_mode;
        }
      }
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
    // Usernames and UIDs must be unique within a Unix Cluster
    $rules->add([$this, 'ruleUniqueInUnixCluster'],
                'uniqueUsername',
                ['errorField' => 'username']);

    $rules->add([$this, 'ruleUniqueInUnixCluster'],
                'uniqueUid',
                ['errorField' => 'uid']);

    return $rules;
  }

  /**
   * Obtain the usernames of a Unix Cluster's Accounts, grouped by Person.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int   $unixClusterId Unix Cluster ID
   * @param  array $personIds     If not empty, only return Accounts of these People
   * @return array                Array keyed on Person ID, of arrays of usernames keyed on Account ID
   */

  public function accountsByPerson(int $unixClusterId, array $personIds=[]): array {
    $conditions = ['UnixClusterAccounts.unix_cluster_id' => $unixClusterId];

    if(!empty($personIds)) {
      $conditions['UnixClusterAccounts.person_id IN'] = $personIds;
    }

    $ret = [];

    $accounts = $this->find()
                     ->select(['id', 'person_id', 'username'])
                     ->where($conditions)
                     ->orderBy(['UnixClusterAccounts.username' => 'ASC'])
                     ->all();

    foreach($accounts as $account) {
      $ret[$account->person_id][$account->id] = $account->username;
    }

    return $ret;
  }

  /**
   * Calculate the GECOS value for a Unix Cluster Account from a Person's Primary Name.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Name|null $name Primary Name
   * @return string          GECOS value
   * @throws \RuntimeException
   */

  public function calculateGecos(?Name $name): string {
    $fullName = !empty($name) ? trim((string)$name->full_name) : '';

    if($fullName === '') {
      throw new \RuntimeException(__d('unix_cluster', 'error.UnixClusters.gecos.name'));
    }

    // Colons separate passwd fields and control characters are not permitted
    $gecos = preg_replace('/[:\x00-\x1F\x7F]/u', '', $fullName);

    $maxLength = $this->getSchema()->getColumn('gecos')['length'] ?? 80;

    return mb_substr($gecos, 0, (int)$maxLength);
  }

  /**
   * Calculate the home directory for a username, in accordance with the
   * Unix Cluster configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @param  string      $username    Username to use as basis for home directory
   * @return string                   Home Directory
   */

  public function calculateHomeDirectory(UnixCluster $unixCluster, string $username): string {
    $affix = $username;
    $subdivisions = (int)($unixCluster->homedir_subdivisions ?? 0);

    if($subdivisions > 0) {
      $infix = "";

      // Don't fail if the username is shorter than the number of subdivisions
      $levels = min($subdivisions, mb_strlen($username));

      for($i = 0;$i < $levels;$i++) {
        $infix .= mb_substr($username, $i, 1) . "/";
      }

      $affix = $infix . $affix;
    }

    // Avoid a double slash if the prefix was configured with a trailing slash (or is "/")
    return rtrim((string)$unixCluster->homedir_prefix, "/") . "/" . $affix;
  }

  /**
   * Obtain a Person's Accounts in a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int        $unixClusterId Unix Cluster ID
   * @param  int        $personId      Person ID
   * @param  array|null $statuses      If set, only return Accounts in one of these statuses
   * @return array                     Array of Unix Cluster Accounts, with Primary Group and its Identifiers
   */

  public function findForPerson(int $unixClusterId, int $personId, ?array $statuses=null): array {
    $conditions = [
      'UnixClusterAccounts.unix_cluster_id' => $unixClusterId,
      'UnixClusterAccounts.person_id'       => $personId
    ];

    if($statuses !== null) {
      $conditions['UnixClusterAccounts.status IN'] = $statuses;
    }

    return $this->find()
                ->where($conditions)
                ->contain(['UnixClusterGroups' => ['Groups' => ['Identifiers']]])
                ->orderBy(['UnixClusterAccounts.username' => 'ASC'])
                ->all()
                ->toList();
  }

  /**
   * Determine the personal Group that may be deleted together with an Account.
   * This is the Account's Primary Group, but only if it is mapped to the Account's
   * Unix Cluster as the personal Group of the Account's Person, and no other
   * Account (in any Unix Cluster) uses it as its Primary Group. A manually mapped
   * or shared Group is never returned.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterAccount $account Unix Cluster Account
   * @return int|null                    Group ID, or null if there is no such Group
   */

  public function deletablePersonalGroupId(UnixClusterAccount $account): ?int {
    if(empty($account->unix_cluster_group_id) || empty($account->person_id)) {
      return null;
    }

    $UnixClusterGroups = $this->UnixClusters->UnixClusterGroups;

    $unixClusterGroup = $UnixClusterGroups->find()
                                          ->where([
                                            'UnixClusterGroups.id'        => $account->unix_cluster_group_id,
                                            'UnixClusterGroups.origin'    => UnixClusterGroupOriginEnum::Personal,
                                            'UnixClusterGroups.person_id' => $account->person_id
                                          ])
                                          ->first();

    if(empty($unixClusterGroup)) {
      return null;
    }

    $isShared = $this->exists([
      'UnixClusterAccounts.unix_cluster_group_id' => $account->unix_cluster_group_id,
      'UnixClusterAccounts.id IS NOT'             => $account->id
    ]);

    return $isShared ? null : (int)$unixClusterGroup->group_id;
  }

  /**
   * Filter metadata fields. The Unix Cluster foreign key (the primary link) and
   * the Primary Group foreign key are treated as metadata, and not offered as
   * index filters.
   *
   * @since  COmanage Registry v5.4.0
   * @return array An array of columns distinguished in metadata and non-metadata
   */

  protected function filterMetadataFields() {
    $fields = $this->tableMetaFilterMetadataFields();

    foreach(['unix_cluster_id', 'unix_cluster_group_id'] as $column) {
      if(isset($fields[$column])) {
        $fields['meta'][$column] = $fields[$column];
        unset($fields[$column]);
      }
    }

    return $fields;
  }

  /**
   * Generate a display field for the given entity.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity Unix Cluster Account entity
   * @return string|null             Display field, or null if not available
   */

  public function generateDisplayField(EntityInterface $entity): ?string {
    return !empty($entity->username) ? (string)$entity->username : null;
  }

  /**
   * Determine if a username or UID is already in use by an Account in a Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int        $unixClusterId Unix Cluster ID
   * @param  string     $field         Field to check, 'username' or 'uid'
   * @param  string|int $value         Value to check for
   * @param  int|null   $excludeId     ID of an Account to ignore (ie: the Account being updated)
   * @return bool                      true if the value is in use, false otherwise
   */

  public function isInUse(int $unixClusterId, string $field, string|int $value, ?int $excludeId=null): bool {
    $conditions = [
      'UnixClusterAccounts.unix_cluster_id' => $unixClusterId,
      'UnixClusterAccounts.' . $field       => $value
    ];

    if(!empty($excludeId)) {
      $conditions['UnixClusterAccounts.id IS NOT'] = $excludeId;
    }

    return $this->exists($conditions);
  }

  /**
   * Callback after model save. Every add, edit and delete of an Account is
   * recorded in the Person's history.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface  $event   Event
   * @param  EntityInterface $entity  Unix Cluster Account
   * @param  ArrayObject     $options Save options, optionally with 'historyComment'
   * @return bool                     True on success
   */

  public function localAfterSave(EventInterface $event, EntityInterface $entity, ArrayObject $options): bool {
    if(!empty($options['historyComment'])) {
      // The caller (eg: UnixClustersTable::assign()) provides its own comment
      $this->recordHistory($entity, null, $options['historyComment']);

      return true;
    }

    $unixCluster = $this->UnixClusters->find()
                                      ->where(['UnixClusters.id' => $entity->unix_cluster_id])
                                      ->contain(['Clusters'])
                                      ->first();

    $clusterName = !empty($unixCluster) ? (string)$this->UnixClusters->lookupClusterDescription($unixCluster) : '';

    $langKey = 'result.UnixClusterAccounts.edited';

    if($entity->isNew()) {
      $langKey = 'result.UnixClusterAccounts.added';
    } elseif($entity->deleted) {
      // ChangelogBehavior turns a delete into an update
      $langKey = 'result.UnixClusterAccounts.deleted';
    }

    $comment = __d('unix_cluster', $langKey, [
      $entity->username,
      $entity->uid,
      $clusterName
    ]);

    if($langKey == 'result.UnixClusterAccounts.edited') {
      $changes = $this->changesToString($entity);

      if($changes !== '') {
        $comment .= ' (' . $changes . ')';
      }
    }

    $this->recordHistory($entity, null, $comment);

    return true;
  }

  /**
   * Request provisioning for an Account. Accounts are provisioned as part of
   * their Person, so provisioning is requested for the Person instead.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int        $id                   Unix Cluster Account ID
   * @param  string     $context              Context in which provisioning is being requested
   * @param  int|null   $provisioningTargetId If set, the Provisioning Target ID to request provisioning for (otherwise all)
   * @param  Job|null   $job                  If called from a Job, the current Job entity
   * @param  array|null $passThroughData      Additional data to merge into the marshalled provisioning data
   */

  public function requestProvisioning(
    int     $id,
    string  $context,
    ?int    $provisioningTargetId=null,
    ?Job    $job=null,
    ?array  $passThroughData=null
  ): void {
    // A deleted Account is archived, but still points to its Person
    $account = $this->find()
                    ->applyOptions(['archived' => true])
                    ->where(['UnixClusterAccounts.id' => $id])
                    ->firstOrFail();

    $this->People->requestProvisioning(
      id: (int)$account->person_id,
      context: $context,
      provisioningTargetId: $provisioningTargetId,
      job: $job,
      passThroughData: $passThroughData
    );

    // The Account's username is a member (eg: memberUid) of the Unix Cluster
    // Groups its Person belongs to, so those Groups are reprovisioned as well
    if($provisioningTargetId === null) {
      $this->UnixClusters->UnixClusterGroups->requestMemberGroupsProvisioning(
        (int)$account->unix_cluster_id,
        (int)$account->person_id
      );
    }
  }

  /**
   * Application Rule to determine if a username or UID is not already in use
   * by another Account in the same Unix Cluster.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity to be validated
   * @param  array           $options Application rule options, including 'errorField'
   * @return string|bool              true if the Rule check passes, an error string otherwise
   */

  public function ruleUniqueInUnixCluster(EntityInterface $entity, array $options): string|bool {
    $field = $options['errorField'];

    if($entity->$field === null || $entity->$field === '' || !$entity->isDirty($field)) {
      return true;
    }

    if($this->isInUse(
         (int)$entity->unix_cluster_id,
         $field,
         $entity->$field,
         $entity->isNew() ? null : (int)$entity->id
       )) {
      return __d('unix_cluster', 'error.UnixClusterAccounts.' . $field . '.exists', [$entity->$field]);
    }

    return true;
  }

  /**
   * Perform a keyword search on the username, GECOS and UID of the Accounts
   * in the Unix Clusters of a CO.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int    $coId  CO ID to constrain search to
   * @param  string $q     String to search for
   * @param  int    $limit Search limit
   * @return iterable      Unix Cluster Accounts, with Person (and Primary Name) and Unix Cluster (and Cluster)
   */

  public function search(int $coId, string $q, int $limit): iterable {
    $whereClause = [];

    foreach(explode(" ", $q) as $t) {
      $or = [
        'LOWER(UnixClusterAccounts.username) LIKE' => '%' . strtolower($t) . '%',
        'LOWER(UnixClusterAccounts.gecos) LIKE'    => '%' . strtolower($t) . '%'
      ];

      // The UID is an integer column, so it is only compared to numeric tokens
      if(ctype_digit($t)) {
        $or['UnixClusterAccounts.uid'] = (int)$t;
      }

      $whereClause['AND'][] = ['OR' => $or];
    }

    return $this->find()
                ->where($whereClause)
                ->andWhere(['Clusters.co_id' => $coId])
                ->orderBy(['UnixClusterAccounts.username'])
                ->limit($limit)
                ->contain([
                  'People' => ['PrimaryName'],
                  'UnixClusters' => ['Clusters']
                ])
                ->all();
  }

  /**
   * Update the Accounts of a Person that track Person attributes (Sync Mode
   * Full, as copied onto the Account when it was created) after a Person
   * Identifier or the Primary Name was saved. Accounts are updated whatever
   * their status (except Deleted), see UnixClusterListener.
   *
   * - Primary Name: GECOS
   * - Identifier of the UID Type: UID, and the personal Group's GID Identifier if
   *   it still equals the old UID
   * - Identifier of the Username Type: username and home directory, and the
   *   personal Group's Group Name Identifier, name and description if they still
   *   equal the values derived from the old username
   *
   * Conflicts (eg: the new username or UID is already used in the Unix Cluster,
   * or the new GID by another Group) are checked before anything is written. A
   * conflicting update is not applied, and is recorded in the Person's history.
   * The save that triggered the update is never failed, and no transaction is
   * opened, since the caller may already be in one.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string          $source Source table, 'Identifiers' or 'Names'
   * @param  EntityInterface $entity Saved Identifier or Name, attached to a Person
   */

  public function syncFromPerson(string $source, EntityInterface $entity): void {
    $accounts = $this->find()
                     ->where([
                       'UnixClusterAccounts.person_id'     => (int)$entity->person_id,
                       'UnixClusterAccounts.sync_mode'     => UnixClusterSyncModeEnum::Full,
                       'UnixClusterAccounts.status IS NOT' => UnixClusterAccountStatusEnum::Deleted
                     ])
                     ->contain([
                       'UnixClusters' => ['Clusters'],
                       'UnixClusterGroups' => ['Groups' => ['Identifiers']]
                     ])
                     ->all();

    foreach($accounts as $account) {
      try {
        $this->syncAccount($account, $source, $entity);
      }
      catch(\Exception $e) {
        // Never fail the save of the Person attribute
        $this->llog('error', 'Unix Cluster Account ' . $account->id . ' sync failed: ' . $e->getMessage());
      }
    }
  }

  /**
   * Calculate and apply the updates of one Account (and its personal Group), see
   * syncFromPerson().
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterAccount $account Account, with Unix Cluster (and Cluster) and Primary Group (and Identifiers)
   * @param  string             $source  Source table, 'Identifiers' or 'Names'
   * @param  EntityInterface    $entity  Saved Identifier or Name
   */

  protected function syncAccount(UnixClusterAccount $account, string $source, EntityInterface $entity): void {
    $unixCluster = $account->unix_cluster;

    if(empty($unixCluster)) {
      return;
    }

    $clusterName = (string)$this->UnixClusters->lookupClusterDescription($unixCluster);

    // Account field => new value
    $changes = [];
    $conflicts = [];

    if($source == 'Names') {
      try {
        $gecos = $this->calculateGecos($entity instanceof Name ? $entity : null);
      }
      catch(\RuntimeException $e) {
        return;
      }

      if($gecos !== (string)$account->gecos) {
        $changes['gecos'] = $gecos;
      }
    } else {
      $value = trim((string)$entity->identifier);

      if($value !== '' && $entity->type_id == $unixCluster->uid_type_id && $value !== (string)$account->uid) {
        if(!Validation::naturalNumber($value)) {
          $conflicts[] = __d('unix_cluster', 'error.UnixClusterAccounts.uid.invalid');
        } elseif($this->isInUse((int)$unixCluster->id, 'uid', (int)$value, (int)$account->id)) {
          $conflicts[] = __d('unix_cluster', 'error.UnixClusterAccounts.uid.exists', [$value]);
        } else {
          $changes['uid'] = (int)$value;
        }
      }

      if($value !== '' && $entity->type_id == $unixCluster->username_type_id && $value !== (string)$account->username) {
        if(mb_strlen($value) > $this->usernameMaxLength()) {
          $conflicts[] = __d('unix_cluster', 'error.UnixClusterAccounts.username.length', [$value, $this->usernameMaxLength()]);
        } elseif($this->isInUse((int)$unixCluster->id, 'username', $value, (int)$account->id)) {
          $conflicts[] = __d('unix_cluster', 'error.UnixClusterAccounts.username.exists', [$value]);
        } else {
          $changes['username'] = $value;
          $changes['home_directory'] = $this->calculateHomeDirectory($unixCluster, $value);
        }
      }
    }

    if(empty($changes) && empty($conflicts)) {
      return;
    }

    // The personal Group is only updated where it still reflects the old values
    $groupPlan = empty($conflicts)
                 ? $this->planPersonalGroupSync($account, $changes, $clusterName, $conflicts)
                 : null;

    if(!empty($conflicts)) {
      // Nothing is written, so there are no partial updates
      $this->recordSyncHistory($account, ActionEnum::MVEAEdited, __d('unix_cluster', 'error.UnixClusterAccounts.sync', [
        $account->username,
        $clusterName,
        implode(', ', $conflicts)
      ]));

      return;
    }

    $old = [];

    foreach(array_keys($changes) as $field) {
      $old[$field] = $account->$field;
    }

    $this->patchEntity($account, $changes, ['validate' => false]);

    $summary = [];

    foreach($changes as $field => $new) {
      $summary[] = $field . ': ' . $old[$field] . ' > ' . $new;
    }

    if(!$this->save($account, [
         // Don't also save the contained Unix Cluster and Primary Group
         'associated'     => false,
         'historyComment' => __d('unix_cluster', 'result.UnixClusterAccounts.synced', [
           $account->username,
           $clusterName,
           implode('; ', $summary)
         ])
       ])) {
      $errors = [];

      foreach($account->getErrors() as $field => $fieldErrors) {
        $errors[] = $field . ': ' . implode(', ', $fieldErrors);
      }

      $this->recordSyncHistory($account, ActionEnum::MVEAEdited, __d('unix_cluster', 'error.UnixClusterAccounts.sync', [
        $old['username'] ?? $account->username,
        $clusterName,
        implode('; ', $errors)
      ]));

      return;
    }

    if(!empty($groupPlan)) {
      $this->applyPersonalGroupSync($account, $groupPlan, $clusterName);
    }

    if(isset($changes['username'])) {
      // The username is a member (eg: memberUid) of the Person's Unix Cluster Groups
      $this->UnixClusters->UnixClusterGroups->requestMemberGroupsProvisioning(
        (int)$unixCluster->id,
        (int)$account->person_id
      );
    }
  }

  /**
   * Determine the updates to the personal Group of an Account. The Account's
   * Primary Group must be mapped to the Unix Cluster as the personal Group of the
   * Account's Person. Each value is only updated if it still equals the value
   * derived from the old UID or username. A new GID already used by another Group
   * is added to $conflicts.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterAccount $account     Account, before the changes are applied
   * @param  array              $changes     Account changes, keyed on field
   * @param  string             $clusterName Cluster description
   * @param  array              $conflicts   Conflicts, added to by reference
   * @return array|null                      Planned updates, or null if there are none
   */

  protected function planPersonalGroupSync(
    UnixClusterAccount $account,
    array $changes,
    string $clusterName,
    array &$conflicts
  ): ?array {
    $group = $account->unix_cluster_group->group ?? null;
    $unixClusterGroup = $account->unix_cluster_group ?? null;
    $unixCluster = $account->unix_cluster;

    if(empty($group)
       || empty($unixClusterGroup)
       || (!isset($changes['uid']) && !isset($changes['username']))
       || $unixClusterGroup->origin !== UnixClusterGroupOriginEnum::Personal
       || (int)$unixClusterGroup->person_id !== (int)$account->person_id
       || (int)$unixClusterGroup->unix_cluster_id !== (int)$unixCluster->id) {
      return null;
    }

    $plan = ['identifiers' => [], 'group' => []];
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    foreach($group->identifiers ?? [] as $identifier) {
      if($identifier->status != SuspendableStatusEnum::Active) {
        continue;
      }

      if(isset($changes['uid'])
         && $identifier->type_id == $unixCluster->gid_type_id
         && (string)$identifier->identifier === (string)$account->uid) {
        $newGid = (string)$changes['uid'];

        if($Identifiers->exists([
             'Identifiers.type_id'          => $unixCluster->gid_type_id,
             'Identifiers.identifier'       => $newGid,
             'Identifiers.group_id IS NOT'  => null,
             'Identifiers.id IS NOT'        => $identifier->id
           ])) {
          $conflicts[] = __d('unix_cluster', 'error.UnixClusterGroups.gid.exists', [$newGid]);
        } else {
          $plan['identifiers'][] = [$identifier, $newGid];
        }
      }

      if(isset($changes['username'])
         && $identifier->type_id == $unixCluster->groupname_type_id
         && (string)$identifier->identifier === (string)$account->username) {
        $plan['identifiers'][] = [$identifier, (string)$changes['username']];
      }
    }

    if(isset($changes['username'])) {
      $oldName = __d('unix_cluster', 'information.UnixClusters.personal_group.name', [$account->username]);
      $oldDesc = __d('unix_cluster', 'information.UnixClusters.personal_group.desc', [$account->username, $clusterName]);

      if($group->name === $oldName) {
        $plan['group']['name'] = __d('unix_cluster', 'information.UnixClusters.personal_group.name', [$changes['username']]);
      }

      if($group->description === $oldDesc) {
        $plan['group']['description'] = __d('unix_cluster', 'information.UnixClusters.personal_group.desc', [$changes['username'], $clusterName]);
      }
    }

    return (empty($plan['identifiers']) && empty($plan['group'])) ? null : $plan;
  }

  /**
   * Apply the planned updates to the personal Group of an Account, record them in
   * the Group's history, and request provisioning for the Group.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterAccount $account     Account, with Primary Group
   * @param  array              $plan        Planned updates, see planPersonalGroupSync()
   * @param  string             $clusterName Cluster description
   */

  protected function applyPersonalGroupSync(UnixClusterAccount $account, array $plan, string $clusterName): void {
    $group = $account->unix_cluster_group->group;
    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    $summary = [];
    $errors = [];

    foreach($plan['identifiers'] as [$identifier, $newValue]) {
      $oldValue = $identifier->identifier;

      $identifier = $Identifiers->patchEntity($identifier, ['identifier' => $newValue]);

      if($Identifiers->save($identifier)) {
        $summary[] = $oldValue . ' > ' . $newValue;
      } else {
        $errors[] = $oldValue . ' > ' . $newValue;
      }
    }

    if(!empty($plan['group'])) {
      $Groups = TableRegistry::getTableLocator()->get('Groups');

      $groupEntity = $Groups->get($group->id);
      $old = $groupEntity->extract(array_keys($plan['group']));

      $groupEntity = $Groups->patchEntity($groupEntity, $plan['group']);

      $entries = [];

      foreach($plan['group'] as $field => $newValue) {
        $entries[] = $field . ': ' . $old[$field] . ' > ' . $newValue;
      }

      if($Groups->save($groupEntity)) {
        $summary = array_merge($summary, $entries);
      } else {
        $errors = array_merge($errors, $entries);
      }
    }

    $HistoryRecords = TableRegistry::getTableLocator()->get('HistoryRecords');

    if(!empty($summary)) {
      $HistoryRecords->recordForGroup(
        (int)$group->id,
        ActionEnum::GroupEdited,
        __d('unix_cluster', 'result.UnixClusterGroups.synced', [$account->username, $clusterName, implode('; ', $summary)]),
        (int)$account->person_id
      );
    }

    if(!empty($errors)) {
      $this->llog('error', 'Personal Group ' . $group->id . ' sync failed: ' . implode('; ', $errors));

      $HistoryRecords->recordForGroup(
        (int)$group->id,
        ActionEnum::GroupEdited,
        __d('unix_cluster', 'error.UnixClusterGroups.sync', [$account->username, $clusterName, implode('; ', $errors)]),
        (int)$account->person_id
      );
    }

    try {
      $Groups = TableRegistry::getTableLocator()->get('Groups');
      $Groups->requestProvisioning(id: (int)$group->id, context: ProvisioningContextEnum::Automatic);
    }
    catch(\Exception $e) {
      $this->llog('error', 'Provisioning failed for Group ' . $group->id . ': ' . $e->getMessage());
    }
  }

  /**
   * Record a sync result in the history of an Account's Person.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixClusterAccount $account Account
   * @param  string             $action  ActionEnum
   * @param  string             $comment Comment
   */

  protected function recordSyncHistory(UnixClusterAccount $account, string $action, string $comment): void {
    $this->llog('info', $comment);

    TableRegistry::getTableLocator()->get('HistoryRecords')->recordForPerson(
      (int)$account->person_id,
      $action,
      $comment
    );
  }

  /**
   * Obtain the maximum length of a Unix Cluster Account username.
   *
   * @since  COmanage Registry v5.4.0
   * @return int Maximum length, from the username column definition
   */

  public function usernameMaxLength(): int {
    return (int)($this->getSchema()->getColumn('username')['length'] ?? 32);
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

    $validator->add('unix_cluster_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('unix_cluster_id');

    $validator->add('person_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('person_id');

    $validator->add('sync_mode', [
      'content' => ['rule' => ['inList', UnixClusterSyncModeEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('sync_mode');

    $validator->add('status', [
      'content' => ['rule' => ['inList', UnixClusterAccountStatusEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('status');

    $this->registerStringValidation($validator, $schema, 'username', true);

    $validator->add('uid', [
      'content' => [
        'rule'    => ['naturalNumber', false],
        'message' => __d('unix_cluster', 'error.UnixClusterAccounts.uid.invalid')
      ]
    ]);
    $validator->notEmptyString('uid');

    $this->registerStringValidation($validator, $schema, 'gecos', false);

    $validator->add('login_shell', [
      'content' => ['rule' => ['inList', UnixShellEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('login_shell');

    $this->registerStringValidation($validator, $schema, 'home_directory', true);

    $validator->add('unix_cluster_group_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('unix_cluster_group_id');

    $validator->add('valid_from', [
      'content' => ['rule' => 'dateTime']
    ]);
    $validator->allowEmptyString('valid_from');

    $validator->add('valid_through', [
      'content' => ['rule' => 'dateTime']
    ]);
    $validator->allowEmptyString('valid_through');

    return $validator;
  }
}
