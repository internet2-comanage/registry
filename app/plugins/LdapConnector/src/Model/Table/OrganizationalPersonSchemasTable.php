<?php
/**
 * COmanage Registry LDAP Connector Schema Organizational Person Table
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

class OrganizationalPersonSchemasTable extends Table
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
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void
  {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');
    $this->belongsTo('TelephoneNumberTypes')
      ->setClassName('Types')
      ->setForeignKey('telephone_number_type_id')
      ->setProperty('telephone_number_type');
    $this->belongsTo('FacsimileTelephoneNumberTypes')
      ->setClassName('Types')
      ->setForeignKey('facsimile_telephone_number_type_id')
      ->setProperty('facsimile_telephone_number_type');
    $this->belongsTo('AddressTypes')
      ->setClassName('Types')
      ->setForeignKey('address_type_id')
      ->setProperty('address_type');

    $this->hasManyPlugins([
      'Types' => [
        [
          'alias' => 'OrgPersonTelephoneNumberTypes',
          'targetModel' => 'LdapConnector.OrganizationalPersonSchemas',
          'config' => [
            'foreignKey' => 'telephone_number_type_id'
          ]
        ],
        [
          'alias' => 'OrgPersonFacsimileTelephoneNumberTypes',
          'targetModel' => 'LdapConnector.OrganizationalPersonSchemas',
          'config' => [
            'foreignKey' => 'facsimile_telephone_number_type_id'
          ]
        ],
        [
          'alias' => 'OrgPersonAddressTypes',
          'targetModel' => 'LdapConnector.OrganizationalPersonSchemas',
          'config' => [
            'foreignKey' => 'address_type_id'
          ]
        ]
      ]
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains(['LdapSchemas', 'TelephoneNumberTypes', 'FacsimileTelephoneNumberTypes', 'AddressTypes']);
    $this->setEditContains(['LdapSchemas', 'TelephoneNumberTypes', 'FacsimileTelephoneNumberTypes', 'AddressTypes']);
    $this->setIndexContains(['LdapSchemas']);
    $this->setRedirectGoal('self');
    $this->setRedirectGoal(action: 'delete', goal: 'deleted');

    $this->setAutoViewVars([
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ],
      'telephoneNumberTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type'
      ],
      'facsimileTelephoneNumberTypes' => [
        'type' => 'type',
        'attribute' => 'TelephoneNumbers.type'
      ],
      'addressTypes' => [
        'type' => 'type',
        'attribute' => 'Addresses.type'
      ]
    ]);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin'],
      ],
      'table' => [
        'add'     => ['platformAdmin', 'coAdmin'],
        'index'   => ['platformAdmin', 'coAdmin'],
        'deleted' => ['platformAdmin', 'coAdmin'],
      ],
    ]);
  }

  /**
   * Generates a display field for the given entity.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string
  {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Define the LDAP Schema attributes for OrganizationalPerson.
   *
   * @return array
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array
  {
    // Resolve database-backed default type IDs, if we have a CO context.
    // Many Registry tables rely on $this->curCoId (populated by CoIdEventListener).
    $coId = !empty($this->curCoId) ? (int)$this->curCoId : null;

    $officeTelTypeId = null;
    $faxTelTypeId = null;
    $officeAddrTypeId = null;

    if (!empty($coId)) {
      $Types = TableRegistry::getTableLocator()->get('Types');

      $officeTelTypeId  = $Types->getTypeId($coId, 'TelephoneNumbers.type', 'office');
      $faxTelTypeId     = $Types->getTypeId($coId, 'TelephoneNumbers.type', 'fax');
      $officeAddrTypeId = $Types->getTypeId($coId, 'Addresses.type', 'office');
    }

    return [
      'organizationalPerson' => [
        'objectclass' => [
          'required' => true,
        ],
        'attributes' => [
          'title' => [
            'required' => false,
            'multiple' => true,
          ],
          'ou' => [
            'required' => false,
            'multiple' => true,
          ],
          'telephoneNumber' => [
            'required'         => false,
            'multiple'         => true,
            'default_type_id'  => $officeTelTypeId,
          ],
          'facsimileTelephoneNumber' => [
            'required'         => false,
            'multiple'         => true,
            'default_type_id'  => $faxTelTypeId,
          ],
          'street' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'l' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'st' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
          'postalCode' => [
            'required'  => false,
            'grouping'  => 'address',
          ],
        ],
        'groupings' => [
          'address' => [
            'label'            => 'Address',
            'multiple'         => true,
            'default_type_id'  => $officeAddrTypeId,
          ],
        ],
      ],
    ];
  }

  /**
   * Hook to assemble LDAP attributes for this schema.
   *
   * @note TODO: Data provisioning needs attention following schema migration from ldap_schema_attributes to direct columns on this table.
   *
   * This method is called during provisioning while building the outbound LDAP
   * attribute set for an entry. Schema-specific implementations should:
   * - return only attributes that are enabled for export in the schema instance
   *   configuration (required OR export),
   * - optionally emit empty arrays (`attr => []`) on modify/rename to request
   *   attribute removal (deletion semantics depend on the caller).
   *
   * Stub behavior:
   * - Returns an empty array (no attributes contributed by this schema).
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target being processed.
   * @param string $className Provisioned model name (eg: People, Groups).
   * @param object $data Provisioned entity (eg: Person or Group).
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> LDAP attributes contributed by this schema.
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

    if ($className !== 'People') {
      return $ret;
    }

    $roles = $data->person_roles ?? null;

    $rolesEmpty = (
      $roles === null
      || is_scalar($roles)
      || ($roles instanceof \Countable && count($roles) === 0)
    );

    if ($rolesEmpty) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.OrganizationalPersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];
    $attropts = $this->attributeOptionsEnabled($provisioningTarget);

    $enabled = fn(string $attr): bool => $this->ldapSchemaAttributeEnabled($cfgByAttr[$attr] ?? null);

    $titleEnabled  = $enabled('title');
    $ouEnabled     = $enabled('ou');
    $telEnabled    = $enabled('telephoneNumber');
    $faxEnabled    = $enabled('facsimileTelephoneNumber');
    $streetEnabled = $enabled('street');
    $lEnabled      = $enabled('l');
    $stEnabled     = $enabled('st');
    $pcEnabled     = $enabled('postalCode');

    if (
      !$titleEnabled && !$ouEnabled && !$telEnabled && !$faxEnabled
      && !$streetEnabled && !$lEnabled && !$stEnabled && !$pcEnabled
    ) {
      return $ret;
    }

    if ($titleEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedRoleField(
          person: $data,
          baseAttr: 'title',
          fieldCandidates: ['title'],
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($ouEnabled) {
      // v4 had a dedicated "ou" role field; in v5 we fall back to department if "ou" is not present.
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedRoleField(
          person: $data,
          baseAttr: 'ou',
          // tho 'ou' is mapped to the cou object internally, we need to use the field name here
          fieldCandidates: ['cou', 'department'],
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($telEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedTelephones(
          person: $data,
          baseAttr: 'telephoneNumber',
          targetTypeId: $this->configuredTypeId($cfgByAttr, 'telephoneNumber'),
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($faxEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedTelephones(
          person: $data,
          baseAttr: 'facsimileTelephoneNumber',
          targetTypeId: $this->configuredTypeId($cfgByAttr, 'facsimileTelephoneNumber'),
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    $addressTypeId = $this->configuredAddressTypeId($cfgByAttr);

    if ($streetEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedAddresses(
          person: $data,
          baseAttr: 'street',
          entityField: 'street',
          targetTypeId: $addressTypeId,
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($lEnabled) {
      // LDAP "l" is Address.locality in Registry
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedAddresses(
          person: $data,
          baseAttr: 'l',
          entityField: 'locality',
          targetTypeId: $addressTypeId,
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($stEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedAddresses(
          person: $data,
          baseAttr: 'st',
          entityField: 'state',
          targetTypeId: $addressTypeId,
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if ($pcEnabled) {
      $this->mergeAttributeMap(
        $ret,
        $this->assembleRoleScopedAddresses(
          person: $data,
          baseAttr: 'postalCode',
          entityField: 'postal_code',
          targetTypeId: $addressTypeId,
          attropts: $attropts,
          isModifyLike: $isModifyLike
        )
      );
    }

    if (!empty($ret)) {
      $this->ensureSchemaObjectClass($ret);
    }

    return $ret;
  }

  /**
   * @param array<string,array<string,mixed>> $cfgByAttr
   * @since COmanage Registry v5.3.0
   */
  private function configuredTypeId(array $cfgByAttr, string $attr): ?int
  {
    $v = $cfgByAttr[$attr]['type_id'] ?? null;
    $v = ($v !== null && $v !== '') ? (int)$v : null;

    return (!empty($v) ? $v : null);
  }

  /**
   * "address" is a grouping in v4; in v5 we approximate by taking the first configured type_id
   * among the address attributes.
   *
   * @param array<string,array<string,mixed>> $cfgByAttr
   * @since COmanage Registry v5.3.0
   */
  private function configuredAddressTypeId(array $cfgByAttr): ?int
  {
    foreach (['street', 'l', 'st', 'postalCode'] as $a) {
      $tid = $this->configuredTypeId($cfgByAttr, $a);
      if (!empty($tid)) {
        return $tid;
      }
    }

    return null;
  }

  /**
   * Assemble a role-scoped attribute from a field on PersonRole (eg title/ou).
   *
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function assembleRoleScopedRoleField(
    Person $person,
    string $baseAttr,
    array $fieldCandidates,
    bool $attropts,
    bool $isModifyLike
  ): array {
    $out = [];
    $found = false;

    foreach (($person->person_roles ?? []) as $pr) {
      if (!is_object($pr) || empty($pr->id)) {
        continue;
      }

      $val = $this->roleFieldValue($pr, $fieldCandidates);

      if ($val === null) {
        continue;
      }

      $attrKey = $this->roleScopedAttrKey($baseAttr, (int)$pr->id, $attropts, null);
      $out[$attrKey][] = $val;
      $found = true;
    }

    $out = $this->normalizeAttributeMap($out);

    if (!$found && $isModifyLike) {
      $out[$baseAttr] = [];
    }

    return $out;
  }

  /**
   * Extract the value from a role using the ordered list of candidate fields.
   *
   * Supports:
   * - scalar/Stringable fields (eg "title", "department")
   * - object fields where we prefer ->name, then ->description (eg "cou")
   *
   * @param object $role PersonRole-like object
   * @param array<int,string> $fieldCandidates
   * @return string|null
   * @since COmanage Registry v5.3.0
   */
  private function roleFieldValue(object $role, array $fieldCandidates): ?string
  {
    foreach ($fieldCandidates as $f) {
      if (!isset($role->$f)) {
        continue;
      }

      $candidate = $role->$f;

      // Plain scalar or Stringable -> string
      if (is_scalar($candidate)) {
        $s = trim((string)$candidate);
        if ($s !== '') {
          return $s;
        }
        continue;
      }

      // Object -> prefer name, then description
      if (is_object($candidate)) {
        foreach (['name', 'description'] as $prop) {
          if (isset($candidate->$prop)) {
            $s = trim((string)$candidate->$prop);
            if ($s !== '') {
              return $s;
            }
          }
        }
      }
    }

    return null;
  }

  /**
   * Assemble a role-scoped telephone attribute (telephoneNumber, facsimileTelephoneNumber).
   *
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function assembleRoleScopedTelephones(
    Person $person,
    string $baseAttr,
    ?int $targetTypeId,
    bool $attropts,
    bool $isModifyLike
  ): array {
    $out = [];
    $found = false;

    foreach (($person->person_roles ?? []) as $pr) {
      if (!is_object($pr) || empty($pr->id)) {
        continue;
      }

      foreach (($pr->telephone_numbers ?? []) as $tn) {
        if (!is_object($tn)) {
          continue;
        }

        if ($tn->type_id != $targetTypeId) {
          continue;
        }

        $val = $this->telephoneExportValue($tn);
        if ($val === null || $val === '') {
          continue;
        }

        $lang = (!empty($tn->language) ? (string)$tn->language : null);
        $attrKey = $this->roleScopedAttrKey($baseAttr, (int)$pr->id, $attropts, $lang);

        $out[$attrKey][] = $val;
        $found = true;
      }
    }

    $out = $this->normalizeAttributeMap($out);

    if (!$found && $isModifyLike) {
      $out[$baseAttr] = [];
    }

    return $out;
  }

  /**
   * Assemble a role-scoped address attribute (street/l/st/postalCode).
   *
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function assembleRoleScopedAddresses(
    Person $person,
    string $baseAttr,
    string $entityField,
    ?int $targetTypeId,
    bool $attropts,
    bool $isModifyLike
  ): array {
    $out = [];
    $found = false;

    foreach (($person->person_roles ?? []) as $pr) {
      if (!is_object($pr) || empty($pr->id)) {
        continue;
      }

      foreach (($pr->addresses ?? []) as $addr) {
        if (!is_object($addr)) {
          continue;
        }

        if ($addr->type_id != $targetTypeId) {
          continue;
        }

        $val = (string)($addr->$entityField ?? '');
        if ($val === '') {
          continue;
        }

        $lang = (!empty($addr->language) ? (string)$addr->language : null);
        $attrKey = $this->roleScopedAttrKey($baseAttr, (int)$pr->id, $attropts, $lang);

        $out[$attrKey][] = $val;
        $found = true;
      }
    }

    $out = $this->normalizeAttributeMap($out);

    if (!$found && $isModifyLike) {
      $out[$baseAttr] = [];
    }

    return $out;
  }

  /**
   * Build an attribute key honoring attribute options (v4 parity):
   * - baseAttr
   * - optionally ;role-{id}
   * - optionally ;lang-{code}
   *
   * @since COmanage Registry v5.3.0
   */
  private function roleScopedAttrKey(string $baseAttr, int $roleId, bool $attropts, ?string $lang): string
  {
    if (!$attropts) {
      return $baseAttr;
    }

    $k = $baseAttr . ';role-' . $roleId;

    $lang = ($lang !== null) ? trim($lang) : null;
    if (!empty($lang)) {
      $k .= ';lang-' . $lang;
    }

    return $k;
  }

  /**
   * Telephone export uses the entity virtual formatted_number when available (v4 formatTelephone parity).
   *
   * @since COmanage Registry v5.3.0
   */
  private function telephoneExportValue(object $tn): ?string
  {
    if (isset($tn->formatted_number) && (string)$tn->formatted_number !== '') {
      return (string)$tn->formatted_number;
    }

    if (isset($tn->number) && (string)$tn->number !== '') {
      return (string)$tn->number;
    }

    return null;
  }

  /**
   * Normalize per-attribute arrays (dedupe, remove empty strings).
   *
   * @param array<string,mixed> $attrMap
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function normalizeAttributeMap(array $attrMap): array
  {
    foreach (array_keys($attrMap) as $k) {
      if (!is_array($attrMap[$k])) {
        continue;
      }

      $vals = array_map(static fn($v) => (string)$v, $attrMap[$k]);
      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      $attrMap[$k] = $vals;
    }

    // Drop any empty arrays here; callers may re-add baseAttr => [] for modify-like clearing.
    foreach (array_keys($attrMap) as $k) {
      if (is_array($attrMap[$k]) && empty($attrMap[$k])) {
        unset($attrMap[$k]);
      }
    }

    return $attrMap;
  }

  /**
   * Merge attribute maps while preserving existing values.
   *
   * @param array<string,mixed> $into
   * @param array<string,mixed> $from
   * @return void
   * @since COmanage Registry v5.3.0
   */
  private function mergeAttributeMap(array &$into, array $from): void
  {
    foreach ($from as $k => $v) {
      if (!array_key_exists($k, $into)) {
        $into[$k] = $v;
        continue;
      }

      if (is_array($into[$k]) && is_array($v)) {
        $into[$k] = array_values(array_unique(array_merge($into[$k], $v)));
      } else {
        $into[$k] = $v;
      }
    }
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance.
   * @return Validator
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $schema = $this->getSchema();

    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('status', [
      'content' => ['rule' => ['inList', \App\Lib\Enum\SuspendableStatusEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('status');

    foreach (['title', 'ou', 'street', 'l', 'st', 'postal_code'] as $f) {
      $validator->add($f, [
        'content' => ['rule' => 'boolean']
      ]);
      $validator->allowEmptyString($f);
    }

    foreach (['telephone_number_type_id', 'facsimile_telephone_number_type_id', 'address_type_id'] as $f) {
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
   * @param RulesChecker $rules Rules checker.
   * @return RulesChecker
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id'],
        'Duplicate Organizational Person Schema definition for this LDAP Schema'
      ),
      'uniqueOrgPersonSchemaPerSchema',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string
   * @since  COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string
  {
    return 'organizationalPerson';
  }
}
