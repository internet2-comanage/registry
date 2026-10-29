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

use App\Model\Entity\Name;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use UnixCluster\Lib\Enum\UnixClusterAccountStatusEnum;
use UnixCluster\Lib\Enum\UnixClusterSyncModeEnum;
use UnixCluster\Lib\Enum\UnixShellEnum;
use UnixCluster\Model\Entity\UnixCluster;

class UnixClusterAccountsTable extends Table {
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

    // Accounts are attached to a Person, like other Person attributes
    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Secondary);

    // Define associations
    $this->belongsTo('UnixCluster.UnixClusters');
    $this->belongsTo('People');
    $this->belongsTo('PrimaryGroups')
         ->setClassName('Groups')
         ->setForeignKey('primary_group_id')
         ->setProperty('primary_group');

    $this->setDisplayField('username');

    $this->setPrimaryLink(['UnixCluster.unix_cluster_id']);
    $this->setRequiresCO(true);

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

    $this->setIndexContains([
      'People' => ['PrimaryName'],
      'PrimaryGroups'
    ]);
    $this->setViewContains([
      'People' => ['PrimaryName'],
      'PrimaryGroups'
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

    $validator->add('primary_group_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('primary_group_id');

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
