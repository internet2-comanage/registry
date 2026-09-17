<?php
/**
 * COmanage Registry LDAP Connector Schema eduPerson Table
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

namespace LdapConnector\Model\Table;

use App\Model\Entity\Person;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class EduPersonSchemasTable extends Table
{
  use \App\Lib\Traits\AutoViewVarsTrait;
  use \App\Lib\Traits\ChangelogBehaviorTrait;
  use \App\Lib\Traits\CoLinkTrait;
  use \App\Lib\Traits\HistoryTrait;
  use \App\Lib\Traits\LabeledLogTrait;
  use \App\Lib\Traits\LayoutTrait;
  use \App\Lib\Traits\PermissionsTrait;
  use \App\Lib\Traits\PrimaryLinkTrait;
  use \App\Lib\Traits\QueryModificationTrait;
  use \App\Lib\Traits\TableMetaTrait;
  use \App\Lib\Traits\ValidationTrait;
  use \LdapConnector\Lib\Traits\LdapObjectClassSchemaTrait;
  use \LdapConnector\Lib\Traits\LdapSchemaProvisioningConfigTrait;

  /**
   * Perform Cake model initialization.
   *
   * Sets up behaviors, associations, primary link, default contains, view vars for type pickers,
   * and permissions for eduPerson schema.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');
    $this->belongsTo('EduPersonAffiliationTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_affiliation_type_id')
      ->setProperty('edu_person_affiliation_type');
    $this->belongsTo('EduPersonNicknameTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_nickname_type_id')
      ->setProperty('edu_person_nickname_type');
    $this->belongsTo('EduPersonPrincipalNameTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_principal_name_type_id')
      ->setProperty('edu_person_principal_name_type');
    $this->belongsTo('EduPersonPrincipalNamePriorTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_principal_name_prior_type_id')
      ->setProperty('edu_person_principal_name_prior_type');
    $this->belongsTo('EduPersonScopedAffiliationTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_scoped_affiliation_type_id')
      ->setProperty('edu_person_scoped_affiliation_type');
    $this->belongsTo('EduPersonUniqueIdTypes')
      ->setClassName('Types')
      ->setForeignKey('edu_person_unique_id_type_id')
      ->setProperty('edu_person_unique_id_type');

    $this->hasManyPlugins([
      'Types' => [
        [
          'alias' => 'EduPersonAffiliationTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_affiliation_type_id'
          ]
        ],
        [
          'alias' => 'EduPersonNicknameTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_nickname_type_id'
          ]
        ],
        [
          'alias' => 'EduPersonPrincipalNameTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_principal_name_type_id'
          ]
        ],
        [
          'alias' => 'EduPersonPrincipalNamePriorTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_principal_name_prior_type_id'
          ]
        ],
        [
          'alias' => 'EduPersonScopedAffiliationTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_scoped_affiliation_type_id'
          ]
        ],
        [
          'alias' => 'EduPersonUniqueIdTypes',
          'targetModel' => 'LdapConnector.EduPersonSchemas',
          'config' => [
            'foreignKey' => 'edu_person_unique_id_type_id'
          ]
        ]
      ]
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains([
      'LdapSchemas',
      'EduPersonAffiliationTypes',
      'EduPersonNicknameTypes',
      'EduPersonPrincipalNameTypes',
      'EduPersonPrincipalNamePriorTypes',
      'EduPersonScopedAffiliationTypes',
      'EduPersonUniqueIdTypes'
    ]);
    $this->setEditContains([
      'LdapSchemas',
      'EduPersonAffiliationTypes',
      'EduPersonNicknameTypes',
      'EduPersonPrincipalNameTypes',
      'EduPersonPrincipalNamePriorTypes',
      'EduPersonScopedAffiliationTypes',
      'EduPersonUniqueIdTypes'
    ]);
    $this->setIndexContains(['LdapSchemas']);
    $this->setRedirectGoal('self');
    $this->setRedirectGoal(action: 'delete', goal: 'deleted');

    // View vars for type pickers (Types-backed)
    $this->setAutoViewVars([
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
      'eduPersonAffiliationTypes' => [
        'type' => 'type',
        'attribute' => 'PersonRoles.affiliation_type'
      ],
      'eduPersonNicknameTypes' => [
        'type' => 'type',
        'attribute' => 'Names.type'
      ],
      'eduPersonPrincipalNameTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'eduPersonPrincipalNamePriorTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'eduPersonScopedAffiliationTypes' => [
        'type' => 'type',
        'attribute' => 'PersonRoles.affiliation_type'
      ],
      'eduPersonUniqueIdTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type'
      ],
      'nameTypes' => [
        'type' => 'type',
        'attribute' => 'Names.type'
      ],
      'affiliationTypes' => [
        'type' => 'type',
        'attribute' => 'PersonRoles.affiliation_type'
      ],
    ]);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin']
      ],
      'table' => [
        'add'     => ['platformAdmin', 'coAdmin'],
        'index'   => ['platformAdmin', 'coAdmin'],
        'deleted' => ['platformAdmin', 'coAdmin'],
      ]
    ]);
  }

  /**
   * Generates a display field for the given entity.
   *
   * This method retrieves a description from the parent LDAP Schema
   * if available and uses it as the display field.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since COmanage Registry v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string
  {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Default schema values for eduPerson.
   *
   * @param int|null $coId CO ID for resolving default Types
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(?int $coId = null): array
  {
    $coId = $coId ?? (!empty($this->curCoId) ? (int)$this->curCoId : null);
    $defaults = [];

    $defaults['edu_person_nickname_type_id']             = $this->resolveDefaultTypeId($coId, 'Names.type', 'preferred');
    $defaults['edu_person_principal_name_type_id']       = $this->resolveDefaultTypeId($coId, 'Identifiers.type', 'eppn');
    $defaults['edu_person_principal_name_prior_type_id'] = $this->resolveDefaultTypeId($coId, 'Identifiers.type', 'eppn');
    $defaults['edu_person_unique_id_type_id']            = $this->resolveDefaultTypeId($coId, 'Identifiers.type', 'enterprise');

    return array_filter($defaults, static fn($v) => $v !== null);
  }

  /**
   * Hook to assemble LDAP attributes for the eduPerson schema.
   *
   * The eduPerson schema defines attributes for Higher Education and Research identity
   * management (People only). Attributes are exported based on the direct column configuration
   * of the schema entity:
   *
   * Supported attributes and rationale:
   * - eduPersonAffiliation:
   *   - Multi-valued. Enabled when `edu_person_affiliation_type_id` is configured.
   *   - Derived from valid Person Roles matching the selected affiliation type.
   *     Prefers the associated Type's `edupersonaffiliation` mapping; otherwise falls back to `value`.
   *     Included to describe the person's relationship to the institution (eg 'faculty', 'staff', 'student').
   * - eduPersonScopedAffiliation:
   *   - Multi-valued. Enabled when `edu_person_scoped_affiliation_type_id` is configured.
   *   - Derived from valid Person Roles matching the selected affiliation type, formatted with the
   *     target scope suffix appended (eg 'staff@example.org').
   *     Included to provide domain-scoped affiliation suitable for cross-realm federated access.
   * - eduPersonEntitlement:
   *   - Multi-valued. Enabled via boolean flag `edu_person_entitlement`.
   *   - Derived from the Person's active, valid group memberships (eg 'CO:members:active').
   *     Included to assert memberships and entitlements for federated authorization.
   * - eduPersonNickname:
   *   - Multi-valued. Enabled when `edu_person_nickname_type_id` is configured.
   *   - Derived from Name records matching the selected name type (eg 'preferred'), rendered as
   *     a common-name-like string (eg 'John Doe'). Included for preferred/informal name display.
   * - eduPersonOrcid:
   *   - Multi-valued. Enabled via boolean flag `edu_person_orcid`.
   *   - Derived from Identifier records of type 'orcid' (eg 'https://orcid.org/0000-0002-1825-0097').
   *     Included to link researcher identity with scholarly persistent identifiers.
   * - eduPersonPrincipalName:
   *   - Single-valued. Enabled when `edu_person_principal_name_type_id` is configured.
   *   - Derived from the primary matching Identifier record (eg 'eppn', formatted as 'user@scope').
   *     Included as the primary persistent, scoped identifier for federated authentication.
   * - eduPersonPrincipalNamePrior:
   *   - Multi-valued. Enabled when `edu_person_principal_name_prior_type_id` is configured.
   *   - Derived from Identifier records matching the configured type.
   *     Included to retain historical or superseded principal identifiers across account renames.
   * - eduPersonUniqueId:
   *   - Single-valued. Enabled when `edu_person_unique_id_type_id` is configured.
   *   - Derived from the primary matching Identifier record (eg 'enterprise'), formatted with the
   *     scope suffix appended. Included to provide an opaque, non-reassignable unique identifier.
   *
   * Operation semantics:
   * - On add ($op = 'add'): emits only attributes that have populated values.
   * - On modify or rename ($op = 'modify' | 'rename'): for any enabled attribute that cannot be
   *   populated (e.g. nickname removed, affiliation expired), emits an empty array (`attr => []`)
   *   to request attribute removal/clearing in LDAP.
   * - Whenever attributes are contributed, ensures the `eduPerson` objectclass is present in `objectClass`.
   *
   * Example (typical add for a Person with scope "example.org"):
   * <code>
   * [
   *   'objectClass'                 => ['eduPerson'],
   *   'eduPersonAffiliation'        => ['staff', 'member'],
   *   'eduPersonScopedAffiliation'  => ['staff@example.org', 'member@example.org'],
   *   'eduPersonEntitlement'        => ['CO:members:active', 'CO:COU:Faculty:members:active'],
   *   'eduPersonNickname'           => ['John Doe'],
   *   'eduPersonOrcid'              => ['https://orcid.org/0000-0002-1825-0097'],
   *   'eduPersonPrincipalName'      => 'jdoe@example.org',
   *   'eduPersonPrincipalNamePrior' => ['john.doe@example.org'],
   *   'eduPersonUniqueId'           => '12345678@example.org'
   * ]
   * </code>
   *
   * Example (modify/rename where previously set values are now absent and must be cleared in LDAP):
   * <code>
   * [
   *   'objectClass'                 => ['eduPerson'],
   *   'eduPersonNickname'           => [],
   *   'eduPersonOrcid'              => [],
   *   'eduPersonPrincipalNamePrior' => []
   * ]
   * </code>
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned ('People' or 'Groups').
   * @param object $data Provisioned entity (eg: Person).
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> LDAP attributes contributed by this schema (wire attribute names).
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function assemblePluginAttributes(
    ProvisioningTarget $provisioningTarget,
    string $className,
    object $data,
    ?string $op = null
  ): array {
    $ret = [];

    // eduPerson only applies to People provisions
    if ($className !== 'People' || !($data instanceof Person)) {
      return $ret;
    }

    $schema = $this->resolveSchemaRecordForProvisioningTarget($provisioningTarget);
    if (empty($schema)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');
    $coId = !empty($data->co_id) ? (int)$data->co_id : null;

    $scopeSuffix = $this->resolveScopeSuffix($provisioningTarget);
    $scope = (!empty($scopeSuffix) ? ('@' . $scopeSuffix) : '');

    if (!empty($schema->edu_person_affiliation_type_id)) {
      $val = $this->assembleEduPersonAffiliation($data, (int)$schema->edu_person_affiliation_type_id, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonAffiliation'] = $val;
      }
    }

    if (!empty($schema->edu_person_scoped_affiliation_type_id)) {
      $val = $this->assembleEduPersonScopedAffiliation($data, (int)$schema->edu_person_scoped_affiliation_type_id, $scope, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonScopedAffiliation'] = $val;
      }
    }

    if (!empty($schema->edu_person_entitlement)) {
      $val = $this->assembleEduPersonEntitlement($data, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonEntitlement'] = $val;
      }
    }

    if (!empty($schema->edu_person_nickname_type_id)) {
      $val = $this->assembleEduPersonNickname($data, (int)$schema->edu_person_nickname_type_id, $coId, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonNickname'] = $val;
      }
    }

    if (!empty($schema->edu_person_orcid)) {
      $val = $this->assembleEduPersonOrcid($data, $coId, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonOrcid'] = $val;
      }
    }

    if (!empty($schema->edu_person_principal_name_type_id)) {
      $val = $this->assembleEduPersonPrincipalName($data, (int)$schema->edu_person_principal_name_type_id, $coId, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonPrincipalName'] = $val;
      }
    }

    if (!empty($schema->edu_person_principal_name_prior_type_id)) {
      $val = $this->assembleEduPersonPrincipalNamePrior($data, (int)$schema->edu_person_principal_name_prior_type_id, $coId, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonPrincipalNamePrior'] = $val;
      }
    }

    if (!empty($schema->edu_person_unique_id_type_id)) {
      $val = $this->assembleEduPersonUniqueId($data, (int)$schema->edu_person_unique_id_type_id, $scope, $coId, $isModifyLike);
      if ($val !== null) {
        $ret['eduPersonUniqueId'] = $val;
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Assemble eduPersonAffiliation attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Affiliation type ID.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonAffiliation(Person $person, ?int $targetTypeId, bool $isModifyLike): ?array
  {
    $vals = [];

    foreach (($person->person_roles ?? []) as $pr) {
      if (!is_object($pr)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $prTypeId = !empty($pr->affiliation_type_id) ? (int)$pr->affiliation_type_id : null;
        if (empty($prTypeId) || $prTypeId !== $targetTypeId) {
          continue;
        }
      }

      $v = null;

      if (!empty($pr->affiliation_type) && is_object($pr->affiliation_type)) {
        if (!empty($pr->affiliation_type->edupersonaffiliation)) {
          $v = (string)$pr->affiliation_type->edupersonaffiliation;
        } elseif (!empty($pr->affiliation_type->value)) {
          $v = (string)$pr->affiliation_type->value;
        }
      }

      if ($v !== null && $v !== '') {
        $vals[] = $v;
      }
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonScopedAffiliation attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Affiliation type ID.
   * @param string $scope Configured scope suffix with "@" prefix.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonScopedAffiliation(Person $person, ?int $targetTypeId, string $scope, bool $isModifyLike): ?array
  {
    $vals = [];

    if (!empty($scope)) {
      foreach (($person->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $prTypeId = !empty($pr->affiliation_type_id) ? (int)$pr->affiliation_type_id : null;
          if (empty($prTypeId) || $prTypeId !== $targetTypeId) {
            continue;
          }
        }

        $v = null;

        if (!empty($pr->affiliation_type) && is_object($pr->affiliation_type)) {
          if (!empty($pr->affiliation_type->edupersonaffiliation)) {
            $v = (string)$pr->affiliation_type->edupersonaffiliation;
          } elseif (!empty($pr->affiliation_type->value)) {
            $v = (string)$pr->affiliation_type->value;
          }
        }

        if ($v !== null && $v !== '') {
          $vals[] = $v . $scope;
        }
      }
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonEntitlement attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonEntitlement(Person $person, bool $isModifyLike): ?array
  {
    $vals = [];

    foreach (($person->group_members ?? []) as $gm) {
      if (!is_object($gm)) {
        continue;
      }

      if (!empty($gm->group) && is_object($gm->group) && !empty($gm->group->name)) {
        $vals[] = (string)$gm->group->name;
      }
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonNickname attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Name type ID.
   * @param int|null $coId CO ID for fallback type resolution.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonNickname(Person $person, ?int $targetTypeId, ?int $coId, bool $isModifyLike): ?array
  {
    if (empty($targetTypeId)) {
      $targetTypeId = $this->resolveTypeId($coId, 'Names.type', 'preferred');
    }

    $vals = [];

    foreach (($person->names ?? []) as $n) {
      if (!is_object($n)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $nTypeId = (!empty($n->type_id) ? (int)$n->type_id : null);
        if (empty($nTypeId) || $nTypeId !== $targetTypeId) {
          continue;
        }
      }

      $rendered = $this->renderName($n);
      if ($rendered !== '') {
        $vals[] = $rendered;
      }
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonOrcid attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $coId CO ID for fallback type resolution.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonOrcid(Person $person, ?int $coId, bool $isModifyLike): ?array
  {
    $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'orcid');

    $vals = [];

    foreach (($person->identifiers ?? []) as $id) {
      if (!is_object($id) || empty($id->identifier)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
        if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
          continue;
        }
      }

      $vals[] = (string)$id->identifier;
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonPrincipalName attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Identifier type ID.
   * @param int|null $coId CO ID for fallback type resolution.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return string|array<mixed>|null
   */
  protected function assembleEduPersonPrincipalName(Person $person, ?int $targetTypeId, ?int $coId, bool $isModifyLike): string|array|null
  {
    if (empty($targetTypeId)) {
      $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'eppn');
    }

    $val = null;

    foreach (($person->identifiers ?? []) as $id) {
      if (!is_object($id) || empty($id->identifier)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
        if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
          continue;
        }
      }

      $val = (string)$id->identifier;
      break;
    }

    if (!empty($val)) {
      return $val;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonPrincipalNamePrior attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Identifier type ID.
   * @param int|null $coId CO ID for fallback type resolution.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null
   */
  protected function assembleEduPersonPrincipalNamePrior(Person $person, ?int $targetTypeId, ?int $coId, bool $isModifyLike): ?array
  {
    if (empty($targetTypeId)) {
      $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'eppn');
    }

    $vals = [];

    foreach (($person->identifiers ?? []) as $id) {
      if (!is_object($id) || empty($id->identifier)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
        if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
          continue;
        }
      }

      $vals[] = (string)$id->identifier;
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    if (!empty($vals)) {
      return $vals;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble eduPersonUniqueId attribute.
   *
   * @param Person $person Provisioned Person entity.
   * @param int|null $targetTypeId Target Identifier type ID.
   * @param string $scope Configured scope suffix with "@" prefix.
   * @param int|null $coId CO ID for fallback type resolution.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return string|array<mixed>|null
   */
  protected function assembleEduPersonUniqueId(Person $person, ?int $targetTypeId, string $scope, ?int $coId, bool $isModifyLike): string|array|null
  {
    if (empty($targetTypeId)) {
      $targetTypeId = $this->resolveTypeId($coId, 'Identifiers.type', 'enterprise');
    }

    $val = null;

    foreach (($person->identifiers ?? []) as $id) {
      if (!is_object($id) || empty($id->identifier)) {
        continue;
      }

      if (!empty($targetTypeId)) {
        $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
        if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
          continue;
        }
      }

      $identifierValue = trim((string)$id->identifier);
      if ($identifierValue === '') {
        continue;
      }

      // If the identifier already includes a scope (contains "@"), use it as-is.
      if (str_contains($identifierValue, '@')) {
        $val = $identifierValue;
        break;
      }

      // Otherwise, append the configured scope (if available).
      if (!empty($scope)) {
        $val = $identifierValue . $scope;
        break;
      }

      // No scope available and none embedded in the identifier -> cannot emit.
      break;
    }

    if (!empty($val)) {
      return $val;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Helper: resolve default Types.id for a type "value".
   *
   * @param int|null $coId
   * @param string $attribute Eg: 'Identifiers.type'
   * @param string $value Eg: 'eppn'
   * @return int|null
   */
  protected function resolveTypeId(?int $coId, string $attribute, string $value): ?int
  {
    if (empty($coId)) {
      return null;
    }

    try {
      $Types = TableRegistry::getTableLocator()->get('Types');
      $id = $Types->getTypeId($coId, $attribute, $value);

      return (!empty($id) ? (int)$id : null);
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * Helper: render a "CN-like" string from a Name(-like) entity.
   *
   * @param object $name
   * @return string
   */
  protected function renderName(object $name): string
  {
    if (isset($name->full_name) && (string)$name->full_name !== '') {
      return (string)$name->full_name;
    }

    $given  = !empty($name->given) ? (string)$name->given : '';
    $middle = !empty($name->middle) ? (string)$name->middle : '';
    $family = !empty($name->family) ? (string)$name->family : '';

    $s = trim($given . ' ' . $middle . ' ' . $family);

    $collapsed = ($s !== '' ? preg_replace('/\s+/', ' ', $s) : '.');
    return ($collapsed !== null ? $collapsed : '.');
  }

  /**
   * Helper: resolve scope suffix for scoped eduPerson attributes (if configured).
   *
   * @param ProvisioningTarget $provisioningTarget
   * @return string|null Scope suffix (without leading "@"), or null if not configured.
   */
  protected function resolveScopeSuffix(ProvisioningTarget $provisioningTarget): ?string
  {
    if (!empty($provisioningTarget->ldap_provisioner) && is_object($provisioningTarget->ldap_provisioner)) {
      $v = $provisioningTarget->ldap_provisioner->scope_suffix ?? null;

      $v = ($v !== null ? trim((string)$v) : '');
      return ($v !== '' ? $v : null);
    }

    return null;
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $schema = $this->getSchema();

    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('status', [
      'content' => ['rule' => ['inList', \App\Lib\Enum\SuspendableStatusEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('status');

    foreach ([
      'edu_person_entitlement',
      'edu_person_orcid'
    ] as $f) {
      $validator->add($f, [
        'content' => ['rule' => 'boolean']
      ]);
      $validator->allowEmptyString($f);
    }

    foreach ([
      'edu_person_affiliation_type_id',
      'edu_person_nickname_type_id',
      'edu_person_principal_name_type_id',
      'edu_person_principal_name_prior_type_id',
      'edu_person_scoped_affiliation_type_id',
      'edu_person_unique_id_type_id'
    ] as $f) {
      $validator->add($f, [
        'content' => ['rule' => 'isInteger']
      ]);
      $validator->allowEmptyString($f);
    }

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate eduPerson Schema definitions for a given LDAP Schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id'],
        'Duplicate eduPerson Schema definition for this LDAP Schema'
      ),
      'uniqueEduPersonSchemaPerSchema',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string Objectclass name managed by this schema.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string
  {
    return 'eduPerson';
  }
}
