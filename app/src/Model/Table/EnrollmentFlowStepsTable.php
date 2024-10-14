<?php
/**
 * COmanage Registry Enrollment Flow Steps Table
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
 * @package       registry
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use App\Lib\Enum\EnrollmentActorEnum;
use App\Lib\Enum\SuspendableStatusEnum;

class EnrollmentFlowStepsTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PluggableModelTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TabTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
    
  /**
   * Perform Cake Model initialization.
   *
   * @since  COmanage Registry v5.0.0
   * @param  array  $config Configuration options passed to constructor
   */
  
  public function initialize(array $config): void {
    // Timestamp behavior handles created/modified updates
    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Orderable');
    $this->addBehavior('Timestamp');
    
    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);
    
    // Define associations
    $this->belongsTo('EnrollmentFlows');
    $this->hasMany('PetitionStepResults');

    $this->setPluginRelations();

    $this->setDisplayField('description');
    
    $this->setPrimaryLink('enrollment_flow_id');
    $this->setRequiresCO(true);
    $this->setRedirectGoal('self');

    $this->setAutoViewVars([
      'actorTypes' => [
        'type'  => 'enum',
        'class' => 'EnrollmentActorEnum'
      ],
      'plugins' => [
        'type'        => 'plugin',
        'pluginType'  => 'enroller'
      ],
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ]
    ]);
    
    $this->setPermissions([
      // Actions that operate over an entity (ie: require an $id)
      'entity' => [
        'configure' =>  ['platformAdmin', 'coAdmin'],
        'delete' =>     ['platformAdmin', 'coAdmin'],
        // We handle dispatch authorization in the Controller
        'edit' =>       ['platformAdmin', 'coAdmin'],
        'view' =>       ['platformAdmin', 'coAdmin']
      ],
      // Actions that operate over a table (ie: do not require an $id)
      'table' => [
        'add' =>      ['platformAdmin', 'coAdmin'],
        'index' =>    ['platformAdmin', 'coAdmin']
      ],
      'related' => [
        'table' => [
          'EnrollmentFlowSteps'
        ]
      ]
    ]);

    $this->setTabsConfig(
      [
        'index' => [
          // Ordered list of Tabs
          'tabs' => ['EnrollmentFlows', 'EnrollmentFlowSteps', 'Petitions'],
          // What actions will inlcude the subnavigation header
          'action' => [
            // If a model renders in a subnavigation mode in edit/view mode, it cannot
            // render in index mode for the same use case/context
            // XXX edit should go first.
            'EnrollmentFlows' => ['edit', 'view'],
            'EnrollmentFlowSteps' => ['index'],
            'Petitions' => ['index'],
          ],
          // What model will have a counter-badge after the tab title
          'counter' => ['EnrollmentFlowSteps', 'Petitions']
        ],
        'edit' => [
          // Ordered list of Tabs
          'tabs' => ['EnrollmentFlowSteps', 'EnrollmentFlowSteps.Plugin', 'EnrollmentFlowSteps.Hierarchy'],
          // What actions will inlcude the subnavigation header
          'action' => [
            // If a model renders in a subnavigation mode in edit/view mode, it cannot
            // render in index mode for the same use case/context
            // XXX edit should go first.
            'EnrollmentFlowSteps' => ['edit', 'view'],
            'EnrollmentFlowSteps.Plugin' => ['edit'],
            // This means that we are looking at the plugins associated model
            // EnrollmentFlowSteps -> plugin -> @plugin
            'EnrollmentFlowSteps.Hierarchy' => ['index']
          ],
          // For whatever reason, we want to skip a tab from rendering. Here we do not render
          // because the configuration has no fields.
          // We do not do this dynamically since it is a very rare use case and the table
          // has metadata fields. This means that we should filter them out.
          'skipTab' => ['EnrollmentFlowSteps.Plugin']
        ]
      ]
    );
  }
  
  /**
   * Define business rules.
   *
   * @since  COmanage Registry v5.0.0
   * @param  RulesChecker $rules RulesChecker object
   * @return RulesChecker
   */
  
  public function buildRules(RulesChecker $rules): RulesChecker {
    // AR-EnrollmentFlowStep-1 Two Enrollment Flow Steps in the same Enrollment Flow
    // cannot have the same order value. This is because we need to deterministically
    // determine the next step (in order to make sure we don't accidentally skip one)
    // and the last step run (in particular for determining the correct authorization
    // for finalize).
    $rules->add($rules->isUnique(['ordr', 'enrollment_flow_id'], __d('error', 'ordr.unique', [__d('controller', 'EnrollmentFlowSteps', [1])])));
    
    return $rules;
  }
  
  /**
   * Set validation rules.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  Validator $validator Validator
   * @return Validator            Validator
   */
  
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('enrollment_flow_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('enrollment_flow_id');

    $this->registerStringValidation($validator, $schema, 'description', true);

    $validator->add('status', [
      'content' => ['rule' => ['inList', SuspendableStatusEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('status');

    $this->registerStringValidation($validator, $schema, 'plugin', true);

    $validator->add('ordr', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('ordr');
    
    $validator->add('actor_type', [
      'content' => ['rule' => ['inList', EnrollmentActorEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('actor_type');

    return $validator; 
  }
}