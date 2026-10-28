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

use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\Cluster;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use UnixCluster\Lib\Enum\DefaultGroupModeEnum;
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

    // Relations from the perspective of Core models, so that Types and Groups
    // in use by a Unix Cluster are protected, and Unix Cluster Groups are
    // removed along with their CO Group (or the Person they were created for).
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
    // A Default Group only applies in Existing Group mode. The UI hides the field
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
      DefaultGroupModeEnum::Existing => empty($unixCluster->default_group_id)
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
                          ? $this->calculateHomeDirectory($unixCluster, $sampleUser)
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
      'group'    => $mode == DefaultGroupModeEnum::Existing
                    ? $this->deriveExistingGroup($unixCluster)
                    : null,
      'personal' => $mode == DefaultGroupModeEnum::Personal
                    ? $this->derivePersonalGroup($unixCluster, $typeNames, $sampleUser, $sampleUid)
                    : null
    ];
  }

  /**
   * Describe the configured Default Group, in Existing Group mode.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration
   * @return array|null               Default Group id and name, or null if not set
   */

  protected function deriveExistingGroup(UnixCluster $unixCluster): ?array {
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
   * Describe how a Group is mapped to the Unix Cluster of a Cluster, for display
   * on the Group's page.
   *
   * @since  COmanage Registry v5.4.0
   * @param  Cluster $cluster Cluster
   * @param  int     $groupId Group ID
   * @return array            Empty if the Group is not mapped, otherwise an array with 'link' (URL array) and 'comment'
   */

  public function groupClusters(Cluster $cluster, int $groupId): array {
    $unixCluster = $this->find()
                        ->where(['UnixClusters.cluster_id' => $cluster->id])
                        ->first();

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

  protected function lookupClusterDescription(UnixCluster $unixCluster): ?string {
    if(!empty($unixCluster->cluster->description)) {
      return $unixCluster->cluster->description;
    }

    if(!empty($unixCluster->cluster_id)) {
      return $this->Clusters->get($unixCluster->cluster_id)->description;
    }

    return null;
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
    $groupIds = $this->UnixClusterGroups->find()
                                        ->select(['group_id'])
                                        ->where(['unix_cluster_id' => $unixClusterId]);

    return $this->DefaultGroups->find('list', keyField: 'id', valueField: 'name')
                               ->where(['DefaultGroups.id IN' => $groupIds])
                               ->orderBy(['DefaultGroups.name' => 'ASC'])
                               ->toArray();
  }

  /**
   * Application Rule to determine if the Default Group is valid. If set, the Default
   * Group Mode must be Existing Group, and the Group must be in the same CO as the
   * Unix Cluster and mapped as one of its Unix Cluster Groups. An empty Default Group
   * is permitted (since no Groups can be mapped before the configuration is first saved).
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

    if($entity->default_group_mode != DefaultGroupModeEnum::Existing) {
      return __d('unix_cluster', 'error.UnixClusters.default_group_id.mode');
    }

    $Groups = TableRegistry::getTableLocator()->get('Groups');

    $group = $Groups->find()->where(['Groups.id' => $entity->default_group_id])->first();

    if(empty($group) || $group->co_id != $this->calculateCoForRecord($entity)) {
      return __d('unix_cluster', 'error.UnixClusters.default_group_id.co');
    }

    if(empty($entity->id)
       || !$this->UnixClusterGroups->exists([
            'unix_cluster_id' => $entity->id,
            'group_id'        => $entity->default_group_id
          ])) {
      return __d('unix_cluster', 'error.UnixClusters.default_group_id.mapped');
    }

    return true;
  }

  /**
   * Application Rule to determine if a configured Type is an active Identifier Type
   * in the same CO as the Unix Cluster.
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
       || $type->status != SuspendableStatusEnum::Active
       || $type->co_id != $this->calculateCoForRecord($entity)) {
      return __d('unix_cluster', 'error.UnixClusters.type_id');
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
