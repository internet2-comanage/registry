<?php
/**
 * COmanage Registry Attribute Collectors Table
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
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreEnroller\Model\Table;

use App\Lib\Enum\PetitionActionEnum;
use App\Lib\Enum\StatusEnum;
use App\Lib\Exception\ValidationException;
use App\Model\Entity\Person;
use App\Model\Entity\PersonRole;
use Cake\Collection\Collection;
use Cake\Database\Connection;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\I18n\FrozenTime;
use Cake\ORM\Query;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use Cake\Utility\Inflector;
use Cake\Validation\Validator;

class AttributeCollectorsTable extends Table {
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;

  // Person Role created per Petition during finalization (Petition ID => PersonRole),
  // so all Attribute Collectors of a Petition add to the same single Role
  private array $petitionRoles = [];

  /**
   * Perform Cake Model initialization.
   *
   * @since  COmanage Registry v5.0.0
   * @param  array  $config Configuration options passed to constructor
   */

  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->setTableType(\App\Lib\Enum\TableTypeEnum::Configuration);

    // Define associations
    $this->belongsTo('EnrollmentFlowSteps');

    $this->hasMany('CoreEnroller.EnrollmentAttributes')
         ->setDependent(true)
         ->setCascadeCallbacks(true);

    $this->hasManyPlugins([
      'Petitions' => [
        [
          'targetModel' => 'CoreEnroller.PetitionAttributes',
          'config' => [
            'dependent' => true,
            'cascadeCallbacks' => true
          ]
        ]
      ],
      'Types' => [
        [
          'alias' => 'EnrollmentAttributeType',
          'targetModel' => 'CoreEnroller.EnrollmentAttributes',
          'config' => [
            // XXX this should be attribute_type_id
            'foreignKey' => 'attribute_type'
          ]
        ]
      ]
    ]);

    $this->setDisplayField('id');

    $this->setPrimaryLink('enrollment_flow_step_id');
    $this->setRequiresCO(true);
    $this->setAllowLookupPrimaryLink(['dispatch', 'display']);

    $this->setPermissions([
      'ui' => [
        // Actions that operate over an entity (ie: require an $id)
        'entity' => [
          'delete' =>   false, // Delete the pluggable object instead
          'dispatch' => true,
          'display' =>  true,
          'edit' =>     ['platformAdmin', 'coAdmin'],
          'view' =>     ['platformAdmin', 'coAdmin']
        ],
        // Actions that operate over a table (ie: do not require an $id)
        'table' => [
          'add' =>      false, // This is added by the parent model
          'index' =>    ['platformAdmin', 'coAdmin']
        ],
        'related' => [
          'table' => [
            'CoreEnroller.EnrollmentAttributes'
          ]
        ]
      ]
    ]);
  }

  /**
   * Obtain a name (as a string) for the Enrollee associated with the specified Petition.
   *
   * Not all Petitions will have Enrollee Names, and some Petitions could have more than one
   * Name. This function will try to find a suitable Name, but no guarantees can be made as
   * to the result; different values can be returned across subsequent calls, especially if
   * the Petition state changes.
   *
   * @since  COmanage Registry v5.2.0
   * @param  EntityInterface  $config       Configuration entity for this plugin
   * @param  int              $petitionId   Petition ID
   * @return string|null                    Name, or null if there is no name data
   */
  public function enrolleeName(
    EntityInterface $config,
    int $petitionId
  ): ?string {
    // Identify active "name" EnrollmentAttributes for this collector (in configured order)
    $nameEnrollmentAttributeIds = $this->EnrollmentAttributes
      ->find()
      ->select(['id'])
      ->where([
        'attribute_collector_id' => $config->id,
        'attribute'              => 'name',
        'status'                 => StatusEnum::Active,
      ])
      ->orderBy(['ordr' => 'ASC'])
      ->all()
      ->extract('id')
      ->toList();

    if (empty($nameEnrollmentAttributeIds)) {
      return null;
    }

    // Pull all PetitionAttributes rows for those EnrollmentAttributes
    $rows = $this->EnrollmentAttributes
      ->PetitionAttributes
      ->find()
      ->where(['petition_id' => $petitionId])
      ->where(fn(QueryExpression $exp, Query $q) => $exp->in('enrollment_attribute_id', $nameEnrollmentAttributeIds))
      ->orderBy(['enrollment_attribute_id' => 'ASC', 'id' => 'ASC'])
      ->toArray();

    if (empty($rows)) {
      return null;
    }

    // Choose the first EnrollmentAttribute (by ordr) that has any stored rows
    $rowsByEnrollmentAttributeId = [];
    foreach ($rows as $r) {
      $rowsByEnrollmentAttributeId[$r->enrollment_attribute_id][] = $r;
    }

    $chosenEnrollmentAttributeId = null;
    foreach ($nameEnrollmentAttributeIds as $eaId) {
      if (!empty($rowsByEnrollmentAttributeId[$eaId])) {
        $chosenEnrollmentAttributeId = $eaId;
        break;
      }
    }

    if ($chosenEnrollmentAttributeId === null) {
      return null;
    }

    // Map PetitionAttributes.column_name => PetitionAttributes.value into Name fields
    $allowedColumns = ['honorific', 'given', 'middle', 'family', 'suffix'];
    $nameData = [];

    foreach ($rowsByEnrollmentAttributeId[$chosenEnrollmentAttributeId] as $r) {
      $column = $r->column_name ?? '';
      if ($column !== '' && in_array($column, $allowedColumns, true) && !empty($r->value)) {
        $nameData[$column] = $r->value;
      }
    }

    if (empty($nameData)) {
      return null;
    }

    // Construct a throw-away Name entity so we can use its full_name virtual field
    $Names = TableRegistry::getTableLocator()->get('Names');
    $name = $Names->newEntity($nameData);

    return !empty($name->full_name) ? $name->full_name : null;
  }

  /**
   * Perform steps necessary to hydrate the Person record as part of Petition finalization.
   *
   * @param int $id Attribute Collector ID
   * @param \App\Model\Entity\Petition $petition
   * @return bool                 true on success
   * @since  COmanage Registry v5.1.0
   */

  public function hydrate(int $id, \App\Model\Entity\Petition $petition): bool
  {
    $cfg = $this->get($id);

    if(empty($petition->enrollee_person_id)) {
      throw new \InvalidArgumentException(__d('error', 'Petitions.enrollee.notfound', [$petition->id]));
    }

    // I will get the model from the supported attributes.
    $supportedAttributes = $this->EnrollmentAttributes->supportedAttributes();

    $People = TableRegistry::getTableLocator()->get('People');

    $person = $People->get($petition->enrollee_person_id);
    $role = null;

    $attributes = $this->EnrollmentAttributes
      ->PetitionAttributes
      ->find()
      ->where(['PetitionAttributes.petition_id' => $petition->id])
      ->matching('EnrollmentAttributes', function($q) use ($id) {
        return $q->where(['EnrollmentAttributes.attribute_collector_id' => $id]);
      })
      ->contain(
        ['EnrollmentAttributes' => ['AttributeTypes']]
      )->toArray();

    // A multi-valued attribute (email, phone, ad hoc, ...) collected again by a later
    // Attribute Collector of this Petition is superseded by the later value, so that
    // finalization creates only one record. The Petition Attributes in the database
    // are the shared state between the per-step hydrate() calls.
    $attributes = $this->removeSupersededMveaAttributes($cfg, $petition, $attributes);

    // Get the collection object
    $attributesCollection = new Collection($attributes);

    /*********** PERSON ROLE  ***************/
    // Filter the Person Role Attributes and keep the field name
    $personRoleAttributes = (new Collection($supportedAttributes))->filter(function($attr, $key) {
      return isset($attr['model']) && $attr['model'] == 'PersonRole';
    })->toArray();
    $personRoleAttributes = array_keys($personRoleAttributes);

    // Get all the fields/values required to build the PersonRole
    $fieldsForPersonRole = $attributesCollection->filter(function($attr, $key) use ($personRoleAttributes) {
      return in_array($attr['enrollment_attribute']['attribute'], $personRoleAttributes);
    })->toArray();

    // Start a Transaction
    $cxn = $this->getConnection();
    $cxn->begin();

    // Save the Person Role only if we collected something meaningful for it,
    if(!empty($fieldsForPersonRole)) {
      $now = FrozenTime::now();
      foreach($fieldsForPersonRole as $fld) {
        $attrName = $fld->enrollment_attribute->attribute ?? null;
        if($attrName === 'valid_from' || $attrName === 'valid_through') {
          $fld->value = $this->EnrollmentAttributes->resolveValidityDate(
            $attrName,
            $fld->value,
            $fld->enrollment_attribute,
            $now
          );
        }
      }

      // Petition.cou_id may have been set by another step (eg the COU Selector), so read
      // it from the database. If set, it overrides the collected COU.
      $petitionCouId = TableRegistry::getTableLocator()->get('Petitions')
                                    ->get($petition->id)->cou_id;

      $personRoleObj = TableRegistry::getTableLocator()->get('PersonRoles');
      $role = $personRoleObj->saveAttributeCollectorPetitionAttributes(
        (int)$person->id,
        $fieldsForPersonRole,
        $this->petitionRoles[(int)$petition->id] ?? null,
        !empty($petitionCouId) ? (int)$petitionCouId : null
      );
      // Remember the Role so later Attribute Collectors of this Petition add to it
      $this->petitionRoles[(int)$petition->id] = $role;
    } else {
      // Only a Role created for this Petition by an earlier Attribute Collector
      $role = $this->petitionRoles[(int)$petition->id] ?? null;
    }

    /*********  MVEAS **************/
    // Filter the MVEAS Attributes and keep the field name
    $mveaAttributes = (new Collection($supportedAttributes))->filter(function($attr, $key) {
      return isset($attr['mveaModel']);
    })->toArray();
    $mveaAttributes = array_keys($mveaAttributes);

    // MVEAs for Person
    $this->handleMveaAttributes(
      $person,
      $role,
      'Person',
      $mveaAttributes,
      $attributes,
      $cxn
    );

    // MVEAs for Role
    // Save the MVEAs for the PersonRole only if we collected something meaningful for it, and the role was created
    if(!empty($role)) {
      $this->handleMveaAttributes(
        $person,
        $role,
        'PersonRole',
        $mveaAttributes,
        $attributes,
        $cxn
      );
    }

    /****** PERSON ******/
    // Keep the person attributes
    $personAttributes = (new Collection($supportedAttributes))->filter(function($attr, $key) {
      return isset($attr['model']) && $attr['model'] == 'Person';
    })->toArray();
    $personAttributes = array_keys($personAttributes);

    // Get all the fields/values required to build the PersonRole
    $fieldsForPerson = $attributesCollection->filter(function($attr, $key) use ($personAttributes) {
      return in_array($attr['enrollment_attribute']['attribute'], $personAttributes);
    })->toArray();

    $People->saveAttributeCollectorPetitionAttributes($person->id, $fieldsForPerson);

    /****** GROUP ******/
    // Filter the MVEAS Attributes and keep the field name
    $groupAttributes = (new Collection($supportedAttributes))->filter(function($attr, $key) {
      return isset($attr['model']) && $attr['model'] == 'Group';
    })->toArray();
    $groupAttributes = array_keys($groupAttributes);

    // Get all the fields/values required to build the PrersonRole
    $fieldsForGroup = $attributesCollection->filter(function($attr, $key) use ($groupAttributes) {
      return in_array($attr['enrollment_attribute']['attribute'], $groupAttributes);
    })->toArray();

    if (!empty($fieldsForGroup)) {
      $groupMemberObj = TableRegistry::getTableLocator()->get('GroupMembers');
      $groupMemberObj->saveAttributeCollectorPetitionAttributes($person->id, $fieldsForGroup);
    }
    // Save the Date Of Birth. This is the only one that is single valued
    // and goes under the Person

    $cxn->commit();

    return true;
  }

  /**
   * Remove the multi-valued Petition Attributes of an Attribute Collector that are
   * superseded by the same kind of attribute (attribute, type, parent, tag, language)
   * collected by a later Attribute Collector (by Enrollment Flow Step order) of the Petition.
   *
   * @since  COmanage Registry v5.3.0
   * @param  \CoreEnroller\Model\Entity\AttributeCollector $cfg  Current Attribute Collector
   * @param  \App\Model\Entity\Petition $petition                Petition
   * @param  array                       $attributes              Petition Attributes of the current collector
   * @return array                                                Remaining Petition Attributes
   */

  protected function removeSupersededMveaAttributes($cfg, \App\Model\Entity\Petition $petition, array $attributes): array {
    $mveaAttributes = array_keys(array_filter(
      $this->EnrollmentAttributes->supportedAttributes(),
      fn($a) => isset($a['mveaModel'])
    ));

    $keyOf = function($ea) {
      return implode('|', [
        $ea->attribute,
        $ea->attribute_type,
        $ea->attribute_mvea_parent,
        $ea->attribute_tag,
        $ea->attribute_language
      ]);
    };

    // Order of every Attribute Collector in the flow
    $order = [];
    $collectors = $this->find()
                       ->contain(['EnrollmentFlowSteps'])
                       ->where(['EnrollmentFlowSteps.enrollment_flow_id' => $this->EnrollmentFlowSteps->get($cfg->enrollment_flow_step_id)->enrollment_flow_id])
                       ->toArray();
    foreach($collectors as $c) {
      $order[(int)$c->id] = [(int)$c->enrollment_flow_step->ordr, (int)$c->id];
    }

    if(!isset($order[(int)$cfg->id])) {
      return $attributes;
    }

    // Keys collected by later Attribute Collectors
    $others = $this->EnrollmentAttributes
                   ->PetitionAttributes
                   ->find()
                   ->where(['PetitionAttributes.petition_id' => $petition->id])
                   ->matching('EnrollmentAttributes', function($q) use ($cfg) {
                     return $q->where(['EnrollmentAttributes.attribute_collector_id !=' => $cfg->id]);
                   })
                   ->contain(['EnrollmentAttributes'])
                   ->toArray();

    $later = [];
    foreach($others as $pa) {
      $ea = $pa->enrollment_attribute;
      $acId = (int)$ea->attribute_collector_id;

      if(!in_array($ea->attribute, $mveaAttributes, true) || !isset($order[$acId])) {
        continue;
      }

      if($order[$acId] > $order[(int)$cfg->id]) {
        $later[$keyOf($ea)] = true;
      }
    }

    if(empty($later)) {
      return $attributes;
    }

    return array_values(array_filter($attributes, function($pa) use ($later, $keyOf, $mveaAttributes) {
      $ea = $pa->enrollment_attribute;

      return !(in_array($ea->attribute, $mveaAttributes, true) && isset($later[$keyOf($ea)]));
    }));
  }

  /**
   * Handle MVEA (Multi-Valued Enrollment Attributes) for a model.
   *
   * This method processes and saves Multi-Valued Enrollment Attributes associated
   * with a specific model (e.g., Person, PersonRole) for the given person and role.
   *
   * @param Person|null $person The person entity involved.
   * @param PersonRole|null $role The person role entity involved.
   * @param string $mveaParent
   * @param array $mveaAttributes
   * @param array $attributes Collection of petition attributes to filter and process.
   * @param Connection $cxn Database connection used for transactions.
   * @return void
   * @since  COmanage Registry v5.1.0
   */
  protected function handleMveaAttributes(
    Person|null $person,
    PersonRole|null $role,
    string $mveaParent,
    array $mveaAttributes,
    array $attributes,
    Connection $cxn
  ): void {
    $attributesCollection = new Collection($attributes);
    // MVEAs for the requested model
    $fieldsForMveaModel = $attributesCollection->filter(function($attr, $key) use ($mveaAttributes, $mveaParent) {
      return in_array($attr['enrollment_attribute']['attribute'], $mveaAttributes)
        && $attr['enrollment_attribute']['attribute_mvea_parent'] == $mveaParent;
    })->toArray();

    if(empty($fieldsForMveaModel)) {
      return;
    }

    $enrollmentAttributes = Hash::combine(
      $fieldsForMveaModel,
      '{n}.enrollment_attribute_id', '{n}.enrollment_attribute.attribute',
    );


    foreach ($enrollmentAttributes as $attribute_id => $attribute) {
      // Get all the fields for this enrollment_attribute_id
      $fieldsForAttribute = $attributesCollection->filter(function($attr, $key) use ($attribute_id) {
        return $attr['enrollment_attribute_id'] == $attribute_id;
      })->toArray();

      // Do not create a model record for a completely empty optional MVEA.
      $firstField = reset($fieldsForAttribute);
      $hasValue = !empty(array_filter($fieldsForAttribute, function($field) {
        return $field['value'] !== null
          && (!is_string($field['value']) || trim($field['value']) !== '');
      }));
      if(empty($firstField['enrollment_attribute']['required']) && !$hasValue) {
        continue;
      }

      $supportedAttributes = $this->EnrollmentAttributes->supportedAttributes();
      $mveaModel = $supportedAttributes[$attribute]['mveaModel'];

      $modelObj = TableRegistry::getTableLocator()->get($mveaModel);
      $modelObj->saveAttributeCollectorPetitionAttributes((int)$person->id, $role?->id, $mveaParent, $fieldsForAttribute);
    }
  }

  /**
   * Obtain the COU that is locked for the Attribute Collector, ie the COU attached to the
   * Petition when the Enrollment Flow also contains a COU Selector step.
   *
   * Collecting a COU in an Attribute Collector next to a COU Selector is an Enrollment Flow
   * misconfiguration: the COU Selector owns Petition.cou_id, and the Attribute Collector must
   * ignore any COU it collects and use the one on the Petition (the same Actor rule applies
   * regardless of who runs the step). Deciding this from the Enrollment Flow configuration,
   * rather than by comparing Petition.cou_id with the values collected so far, is
   * deterministic: it does not depend on step order, reruns, or on the selector and the
   * collector happening to pick the same COU. Without a COU Selector, the Attribute
   * Collector fully owns the COU, so nothing is locked and the latest step wins.
   *
   * @since  COmanage Registry v5.3.0
   * @param  int       $petitionId  Petition ID
   * @return int|null               Locked COU ID, or null if the COU can be collected
   */

  public function lockedCouId(int $petitionId): ?int {
    $petition = TableRegistry::getTableLocator()->get('Petitions')->get($petitionId);

    if(empty($petition->cou_id)) {
      return null;
    }

    $hasCouSelector = TableRegistry::getTableLocator()->get('CoreEnroller.CouSelectors')
                                   ->find()
                                   ->contain(['EnrollmentFlowSteps'])
                                   ->where(['EnrollmentFlowSteps.enrollment_flow_id' => $petition->enrollment_flow_id])
                                   ->count() > 0;

    return $hasCouSelector ? (int)$petition->cou_id : null;
  }

  /**
   * Enforce the COU of the Petition on the submitted COU fields, to prevent form tampering.
   *
   * If a COU was attached to the Petition by another component (eg the COU Selector), it
   * overrides any submitted COU. Otherwise a submitted COU must belong to the CO of the
   * Petition, since Petition.cou_id selects the approvers.
   *
   * @since  COmanage Registry v5.3.0
   * @param  int    $id           Attribute Collector ID
   * @param  int    $petitionId   Petition ID
   * @param  array  $attributes   Submitted form fields
   * @return array                Form fields with the COU enforced
   * @throws \InvalidArgumentException
   */

  protected function enforceCouAttributes(int $id, int $petitionId, array $attributes): array {
    $couAttributeIds = $this->EnrollmentAttributes
                            ->find('list', keyField: 'id', valueField: 'id')
                            ->where([
                              'attribute_collector_id' => $id,
                              'attribute'              => 'cou_id'
                            ])
                            ->toArray();

    if(empty($couAttributeIds)) {
      return $attributes;
    }

    $coId = TableRegistry::getTableLocator()->get('Petitions')->findCoForRecord($petitionId);
    $lockedCouId = $this->lockedCouId($petitionId);

    foreach($attributes as $label => $value) {
      $parts = explode('-', (string)$label);
      $eaId = (int)array_pop($parts);

      if(!isset($couAttributeIds[$eaId])) {
        continue;
      }

      if(!empty($lockedCouId)) {
        $attributes[$label] = (string)$lockedCouId;
        continue;
      }

      if($value === null || $value === '') {
        continue;
      }

      $valid = TableRegistry::getTableLocator()->get('Cous')->exists([
        'Cous.id'    => (int)$value,
        'Cous.co_id' => $coId
      ]);

      if(!$valid) {
        throw new \InvalidArgumentException(__d('error', 'notfound', [__d('controller', 'Cous', [1])]));
      }
    }

    return $attributes;
  }

  /**
   * Parse the submitted dispatch form fields into Enrollment Attribute values.
   * Form keys are either field-<eaId> (single valued attributes) or
   * field-<column>-<eaId> (multi valued attributes, eg Names or Addresses).
   *
   * @since  COmanage Registry v5.4.0
   * @param  array  $attributes   Submitted form fields
   * @return array                Values, keyed on Enrollment Attribute ID and then column name ('' for single valued attributes)
   */

  protected function parseFormAttributes(array $attributes): array {
    $parsed = [];

    foreach($attributes as $enrollmentAttributeLabel => $value) {
      // Remove field- prefix from the form field name
      $fieldToParts = explode('-', (string)$enrollmentAttributeLabel);
      // MVAs have multiple columns. For example a name has:
      // given, surname, prefix, ...
      $columnName = '';
      if (count($fieldToParts) > 2) {
        // There is a type ID in the middle
        $columnName = $fieldToParts[1];
      }
      // The enrollment Attribute ID is the last part
      $enrollmentAttributeId = (int)array_pop($fieldToParts);

      // The people picker will send a complex string and not just the id. We need to extract it ourselves.
      $re = '/^.*\(ID: (\d+)\)$/m';
      preg_match_all($re, (string)$value, $matches, PREG_SET_ORDER, 0);
      if(!empty($matches)) {
        $value = $matches[0][1];
      }

      $parsed[$enrollmentAttributeId][$columnName] = $value;
    }

    return $parsed;
  }

  /**
   * Insert or update a set of Petition Attributes.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  int    $id           Attribute Collector ID
   * @param  int    $petitionId   Petition ID
   * @param  array  $attributes   Petition Attributes
   * @return bool                 true on success
   * @throws PersistenceFailedException
   */

  public function upsert(int $id, int $petitionId, array $attributes) {
    $attributeCollector = $this->get($id);

    // Enforce the COU server side, before anything is stored
    $attributes = $this->enforceCouAttributes($id, $petitionId, $attributes);

    // Validate the submitted values against the target models, before anything is stored
    $this->validateAttributes($id, $petitionId, $attributes);

    // Do we have existing attributes for this petition? Note this will pull
    // _all_ attributes for the Petition, not just those associated with this
    // particular Attribute Collector; however we'll only look at the attributes
    // we need below. Multi valued attributes (eg Names or Telephone Numbers) have
    // one Petition Attribute per column, so these are keyed on Enrollment Attribute
    // ID and then column name ('' for single valued attributes).
    $currentAttributes = [];

    $existing = $this->EnrollmentAttributes
                     ->PetitionAttributes->find()
                                         ->select(['id', 'enrollment_attribute_id', 'column_name'])
                                         ->where(['petition_id' => $petitionId])
                                         ->all();

    foreach($existing as $pa) {
      $currentAttributes[(int)$pa->enrollment_attribute_id][(string)($pa->column_name ?? '')] = (int)$pa->id;
    }

    $petitionAttributes = [];

    foreach($this->parseFormAttributes($attributes) as $enrollmentAttributeId => $columns) {
      foreach($columns as $column => $value) {
        // An empty column key means a single valued attribute
        $columnName = ($column === '') ? null : (string)$column;

        $newAttribute = [
          'petition_id'             => $petitionId,
          'enrollment_attribute_id' => $enrollmentAttributeId,
          'value'                   => $value,
          // This is the column name for the attributes that consist of multiple fields, like the name or the address
          'column_name'             => $columnName,
        ];

        if(isset($currentAttributes[$enrollmentAttributeId][(string)$column])) {
          // This is an update of an existing attribute

          $newAttribute['id'] = $currentAttributes[$enrollmentAttributeId][(string)$column];

          $entity = $this->EnrollmentAttributes
                         ->PetitionAttributes->get($newAttribute['id']);

          // We don't bother with patch entity since the only thing we support
          // changing is value

          $entity->value = $value;

          $this->EnrollmentAttributes->PetitionAttributes->saveOrFail($entity);
// XXX we could record petition history that this specific attribute was updated
        } else {
          // This is a new attribute
          $petitionAttributes[] = $newAttribute;
        }
      }
    }

    if(!empty($petitionAttributes)) {
      $entities = $this->EnrollmentAttributes->PetitionAttributes->newEntities($petitionAttributes);

      $this->EnrollmentAttributes->PetitionAttributes->saveManyOrFail($entities);
    }

    // Record Petition History

    $PetitionHistoryRecords = TableRegistry::getTableLocator()->get('PetitionHistoryRecords');

    $PetitionHistoryRecords->record(
      petitionId:           $petitionId, 
      enrollmentFlowStepId: $attributeCollector->enrollment_flow_step_id,
      action:               PetitionActionEnum::AttributesUpdated,
      comment:              __d('core_enroller', 'result.attr.saved')
// We don't have $actorPersonId yet...
//    ?int $actorPersonId=null
    );

    return true;
  }

  /**
   * Validate the submitted dispatch form fields against the validation rules of the
   * models they will be saved to at finalization (eg Telephone Numbers or Person Roles),
   * so that invalid values can be corrected before the step completes.
   *
   * @since  COmanage Registry v5.4.0
   * @param  int    $id           Attribute Collector ID
   * @param  int    $petitionId   Petition ID
   * @param  array  $attributes   Submitted form fields
   * @throws ValidationException
   */

  public function validateAttributes(int $id, int $petitionId, array $attributes): void {
    $parsed = $this->parseFormAttributes($attributes);

    if(empty($parsed)) {
      return;
    }

    $enrollmentAttributes = $this->EnrollmentAttributes
                                 ->find()
                                 ->where([
                                   'attribute_collector_id' => $id,
                                   'status'                 => StatusEnum::Active
                                 ])
                                 ->where(fn(QueryExpression $exp, Query $q) => $exp->in('id', array_keys($parsed)))
                                 ->orderBy(['ordr' => 'ASC'])
                                 ->toArray();

    if(empty($enrollmentAttributes)) {
      return;
    }

    $supportedAttributes = $this->EnrollmentAttributes->supportedAttributes();
    $coId = (int)TableRegistry::getTableLocator()->get('Petitions')->findCoForRecord($petitionId);
    $now = FrozenTime::now();

    // Single valued MVEAs are stored in this column of the MVEA model
    $valueColumns = [
      'adHocAttribute' => 'value',
      'emailAddress'   => 'mail',
      'identifier'     => 'identifier',
      'pronoun'        => 'pronouns',
      'url'            => 'url'
    ];

    // Single valued Person and Person Role attributes are combined into one record each,
    // the same way hydrate() saves them
    $combined = [
      'Person'     => ['table' => 'People',      'data' => [], 'labels' => []],
      'PersonRole' => ['table' => 'PersonRoles', 'data' => [], 'labels' => []]
    ];

    $errors = [];

    foreach($enrollmentAttributes as $ea) {
      $attr = $supportedAttributes[$ea->attribute] ?? null;

      if(empty($attr)) {
        continue;
      }

      $label = !empty($ea->label) ? $ea->label : $attr['label'];
      $values = $parsed[(int)$ea->id];

      if(!empty($attr['mveaModel'])) {
        $data = [];

        foreach($values as $column => $value) {
          if($column === '') {
            if(!isset($valueColumns[$ea->attribute])) {
              continue;
            }
            $column = $valueColumns[$ea->attribute];
          }
          $data[(string)$column] = $value;
        }

        $isEmpty = empty(array_filter($data, fn($v) => $v !== null && trim((string)$v) !== ''));

        // Optional MVEAs left empty are skipped, as they are not saved at finalization
        if(empty($data) || ($isEmpty && !$ea->required)) {
          continue;
        }

        if($ea->attribute === 'adHocAttribute') {
          if(!$ea->required && ($ea->attribute_tag === null || trim((string)$ea->attribute_tag) === '')) {
            continue;
          }
          $data['tag'] = $ea->attribute_tag;
        } else {
          $data['type_id'] = $ea->attribute_type;
        }

        if(in_array($ea->attribute, ['name', 'pronoun'], true) && !empty($ea->attribute_language)) {
          $data['language'] = $ea->attribute_language;
        }

        $this->collectValidationErrors($attr['mveaModel'], $coId, $data, $label, $errors);
      } elseif(($attr['model'] ?? null) === 'Group') {
        // Each Group Membership is saved as its own record
        $value = $values[''] ?? reset($values);

        if($value === null || $value === '') {
          continue;
        }

        $this->collectValidationErrors('GroupMembers', $coId, [$ea->attribute => $value], $label, $errors);
      } elseif(isset($combined[$attr['model'] ?? ''])) {
        $value = $values[''] ?? reset($values);

        if($ea->attribute === 'valid_from' || $ea->attribute === 'valid_through') {
          try {
            $value = $this->EnrollmentAttributes->resolveValidityDate($ea->attribute, $value, $ea, $now);
          } catch(\Exception $e) {
            $errors[$this->validationErrorLabel($label, $ea->attribute)] = [
              'content' => __d('error', 'invalid', [(string)$value])
            ];
            continue;
          }
        }

        $combined[$attr['model']]['data'][$ea->attribute] = $value;
        $combined[$attr['model']]['labels'][$ea->attribute] = $label;
      }
      // Petition attributes are only stored in the Petition, so there is nothing to validate
    }

    foreach($combined as $c) {
      if(!empty($c['data'])) {
        $this->collectValidationErrors($c['table'], $coId, $c['data'], $c['labels'], $errors);
      }
    }

    if(!empty($errors)) {
      throw new ValidationException($errors);
    }
  }

  /**
   * Validate a record against the default validator of a target model, and collect
   * the errors on the validated fields.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string        $tableName   Target table name (eg TelephoneNumbers)
   * @param  int           $coId        CO ID, used for CO Settings dependent validation rules
   * @param  array         $data        Record to validate
   * @param  string|array  $label       Attribute label, or array of field => Attribute label
   * @param  array         $errors      Collected errors, keyed on "<Attribute label> (<Field label>)"
   */

  protected function collectValidationErrors(
    string $tableName,
    int $coId,
    array $data,
    string|array $label,
    array &$errors
  ): void {
    $table = TableRegistry::getTableLocator()->get($tableName);

    // Some validators (eg Telephone Numbers) depend on CO Settings, so the CO must
    // be known before the validator is built
    if(!empty($coId) && method_exists($table, 'setCurCoId')) {
      $table->setCurCoId($coId);
    }

    // Foreign keys to the Person, Person Role or Group are only known at finalization
    $ignore = ['person_id', 'person_role_id', 'group_id'];
    if(method_exists($table, 'getPrimaryLinks')) {
      $ignore = array_merge($ignore, $table->getPrimaryLinks());
    }
    // ... unless the key is the collected value itself (eg the Group of a Group Membership)
    $ignore = array_diff($ignore, array_keys($data));

    $result = $table->getValidator()->validate($data, true);

    foreach($result as $field => $fieldErrors) {
      if(in_array($field, $ignore, true) || !array_key_exists($field, $data)) {
        continue;
      }

      $attrLabel = is_array($label) ? ($label[$field] ?? $field) : $label;

      $errors[$this->validationErrorLabel($attrLabel, (string)$field)] = $fieldErrors;
    }
  }

  /**
   * Construct the label used to report a validation error.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $attrLabel  Enrollment Attribute label
   * @param  string $field      Field name
   * @return string             Label, as "<Attribute label> (<Field label>)"
   */

  protected function validationErrorLabel(string $attrLabel, string $field): string {
    $fieldLabel = __d('field', $field);

    if($fieldLabel === $field) {
      $fieldLabel = Inflector::humanize($field);
    }

    return $attrLabel . ' (' . $fieldLabel . ')';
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

    $validator->add('enrollment_flow_step_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('enrollment_flow_step_id');

    $this->registerStringValidation($validator, $schema, 'description', true);
    
    return $validator;
  }

  /**
   * Obtain the set of Email Addresses known to this plugin that are eligible for
   * verification.
   *
   * @since  COmanage Registry v5.1.0
   * @param  EntityInterface  $config       Configuration entity for this plugin
   * @param  int              $petitionId   Petition ID
   * @return array                          Array of Email Addrsses that are eligible for verification
   */

  public function verifiableEmailAddresses(
    EntityInterface $config,
    int $petitionId
  ): array {
    // First get the Enrollment Attributes for this petition
    $vv_enrollment_attributes = $this->EnrollmentAttributes->find('list',
      keyField: 'id',
      valueField: 'attribute_type',
    )->where([
        'attribute_collector_id' => $config->id,
        'attribute' => 'emailAddress',
        'status' => StatusEnum::Active,
      ])
      ->orderBy(['ordr' => 'ASC'])
      ->toArray();

    if (empty($vv_enrollment_attributes)) {
      return [];
    }

    $set = $this->EnrollmentAttributes
      ->PetitionAttributes
      ->find()
      ->where(['petition_id' => $petitionId])
      ->where(fn(QueryExpression $exp, Query $q) => $exp->in('enrollment_attribute_id', array_keys($vv_enrollment_attributes)))
      ->toArray();

    $verifiableEmailAddressesArray = [];
    if (!empty($set)) {
      $emalAddresses = Hash::extract($set, '{n}.value');
      $verifiableEmailAddressesArray = array_fill_keys($emalAddresses, false);
    }

    return $verifiableEmailAddressesArray;
  }
}
