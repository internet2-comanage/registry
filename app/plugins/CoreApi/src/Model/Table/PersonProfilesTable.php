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

use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use CoreApi\Lib\Enum\ResponseTypesEnum;
use CoreApi\Lib\Utils\ContainGraphBuilder;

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
   * Associations that must never be included in Person Profile contain graphs.
   *
   * This blacklist is applied when dynamically including "owned" associations (hasOne/hasMany)
   * from People and certain child tables.
   *
   * @var array<int,string>
   * @since COmanage Registry v5.3.0
   */
  protected const PERSON_PROFILE_CONTAIN_BLACKLIST = [
    'ActorNotifications',
    'AuthenticatorStatuses',
    'PrimaryName',
    'HistoryRecords',
    'ExtIdentitySourceRecords',
    'JobHistoryRecords',
    'ResolverNotifications',
    'ApplicationStates',
    'Petitions',
    'ProvisioningHistoryRecords',
    'SubjectNotifications',
  ];

  /**
   * Perform Cake Model initialization.
   *
   * @param array $config Configuration options passed to constructor
   * @return void
   * @since COmanage Registry v5.3.0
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
    $this->belongsTo('IdentifierTypes')
      ->setClassName('Types')
      ->setForeignKey('identifier_type_id')
      ->setProperty('identifier_type');

    $this->setDisplayField('api_id');

    // This is an Entry Point Model under the Api (pluggable) config
    $this->setPrimaryLink('api_id');
    $this->setRequiresCO(true);
    $this->setRedirectGoal('self');

    $this->setEditContains([
      'Apis' => ['ApiUsers'],
      'IdentifierTypes'
    ]);

    $this->setViewContains([
      'Apis' => ['ApiUsers'],
      'IdentifierTypes'
    ]);

    // Identifier Type configuration:
    // - The column is identifier_type_id (FK -> types.id)
    // - The type selector should be constrained to the Identifiers.type type family
    $this->setAutoViewVars([
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'indexResponseTypes' => [
        'type' => 'enum',
        'class' => 'CoreApi.ResponseTypesEnum'
      ]
    ]);

    $this->setPermissions([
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
    ]);
  }

  /**
   * Find a Person record scoped to CO, including all associations required to build
   * a Person Profile message.
   *
   * @param int $coId CO ID (scope constraint)
   * @param int $personId People.id
   * @return EntityInterface Person entity (PeopleTable) with contain graph loaded
   * @since COmanage Registry v5.3.0
   */
  public function findPersonWithProfileContain(int $coId, int $personId): EntityInterface
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = TableRegistry::getTableLocator()->get('People');

    $contain = $this->getPersonProfileContain();

    return $People->find()
      ->where(['People.id' => $personId, 'People.co_id' => $coId])
      ->contain($contain)
      ->firstOrFail();
  }

  /**
   * Build the contain graph for Person Profile reads from PeopleTable associations.
   *
   * Rules:
   * - include all People hasOne/hasMany associations except blacklist
   * - for a few "container" relations (eg PersonRoles), include one additional level
   * - add minimal glue contain where needed (eg GroupMembers -> Groups)
   *
   * @return array CakePHP contain graph suitable for Query::contain()
   * @since COmanage Registry v5.3.0
   */
  public function getPersonProfileContain(): array
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = TableRegistry::getTableLocator()->get('People');

    $contain = ContainGraphBuilder::getOwnedAssociationNames($People, self::PERSON_PROFILE_CONTAIN_BLACKLIST);

    // GroupMembers is not very useful without the Group record
    if (in_array('GroupMembers', $contain, true) && $People->associations()->has('GroupMembers')) {
      $contain = ContainGraphBuilder::replaceContainEntry($contain, 'GroupMembers', ['Groups']);
    }

    // Add one level of children for key "container" relations.
    // IMPORTANT: $People->PersonRoles is an Association object, not a Table,
    // so always resolve to the target table via associations()->get(...)->getTarget().
    if ($People->associations()->has('PersonRoles')) {
      $personRolesTarget = $People->associations()->get('PersonRoles')->getTarget();

      $personRolesContain = ContainGraphBuilder::getOwnedAssociationNames(
        $personRolesTarget,
        self::PERSON_PROFILE_CONTAIN_BLACKLIST
      );

      $contain = ContainGraphBuilder::replaceContainEntry($contain, 'PersonRoles', $personRolesContain);
    }

    // ExternalIdentities are included as a nested subtree built by ContainGraphBuilder
    if ($People->associations()->has('ExternalIdentities')) {
      $externalIdentitiesTarget = $People->associations()->get('ExternalIdentities')->getTarget();

      $externalIdentitiesContain = ContainGraphBuilder::buildExternalIdentityContain($externalIdentitiesTarget);

      $contain = ContainGraphBuilder::replaceContainEntry($contain, 'ExternalIdentities', $externalIdentitiesContain);
    }

    return $contain;
  }

  /**
   * Table specific logic to generate a display field.
   *
   * @param \CoreApi\Model\Entity\PersonProfile $entity Entity to generate display field for
   * @return string Display field
   * @since COmanage Registry v5.3.0
   */
  public function generateDisplayField(\CoreApi\Model\Entity\PersonProfile $entity): string
  {
    return $entity->api->description;
  }

  /**
   * Set validation rules.
   *
   * @param Validator $validator Validator
   * @return Validator Validator
   * @since COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('api_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('api_id');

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
