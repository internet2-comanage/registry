<?php
/**
 * COmanage Registry Person Profiles Table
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

namespace CoreApi\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;
use CoreApi\Lib\Enum\ResponseTypesEnum;

class PersonProfilesTable extends Table
{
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
   * @since  COmanage Registry v5.3.0
   * @param  array  $config Configuration options passed to constructor
   */

  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    // Define associations
    $this->belongsTo('Apis');
    $this->belongsTo('ApiUsers');
    $this->belongsTo('IdentifierTypes')
      ->setClassName('Types')
      ->setForeignKey('identifier_type_id')
      ->setProperty('identifier_type');

    $this->setDisplayField('api_user_id');

    // This is an Entry Point Model under the Api (pluggable) config
    $this->setPrimaryLink('api_id');
    $this->setRequiresCO(true);
    $this->setRedirectGoal('self');

    $this->setEditContains([
      'Apis',
      'ApiUsers',
      'IdentifierTypes'
    ]);

    $this->setViewContains([
      'Apis',
      'ApiUsers',
      'IdentifierTypes'
    ]);

    // Identifier Type configuration:
    // - The column is identifier_type_id (FK -> types.id)
    // - The type selector should be constrained to the Identifiers.type type family
    $this->setAutoViewVars([
      'apiUsers' => [
        'type' => 'select',
        'model' => 'ApiUsers'
      ],
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'statuses' => [
        'type' => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
      'indexResponseTypes' => [
        'type' => 'enum',
        'class' => 'CoreApi.ResponseTypesEnum'
      ]
    ]);

    $this->setPermissions([
      // Actions that operate over an entity (ie: require an $id)
      'entity' => [
        'delete' =>   false, // Delete the pluggable object instead
        'edit' =>     ['platformAdmin', 'coAdmin'],
        'view' =>     ['platformAdmin', 'coAdmin']
      ],
      // Actions that operate over a table (ie: do not require an $id)
      'table' => [
        'add' =>      false,
        'index' =>    ['platformAdmin', 'coAdmin']
      ]
    ]);
  }

  /**
   * Table specific logic to generate a display field.
   *
   * @since  COmanage Registry v5.2.0
   * @param \CoreApi\Model\Entity\PersonProfile $entity Entity to generate display field for
   * @return string         Display field
   */
  public function generateDisplayField(\CoreApi\Model\Entity\PersonProfile $entity): string {
    return  $entity->api->description;
  }

  /**
   * Set validation rules.
   *
   * @since  COmanage Registry v5.3.0
   * @param  Validator $validator Validator
   * @return Validator            Validator
   */

  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('api_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('api_id');

    $this->registerStringValidation($validator, $this->getSchema(), 'status', true);

    $validator->add('api_user_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('api_user_id');

    $validator->add('identifier_type_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->allowEmptyString('identifier_type_id');

    $validator->add('index_response_type', [
      'content' => ['rule' => ['inList', ResponseTypesEnum::getConstValues()]]
    ]);

    $validator->add('expunge_on_delete', [
      'content' => ['rule' => ['boolean']]
    ]);
    $validator->allowEmptyString('expunge_on_delete');

    return $validator;
  }
}
