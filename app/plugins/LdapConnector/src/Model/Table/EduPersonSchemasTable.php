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
   * Define the LDAP Schema attributes for eduPerson.
   *
   * Resolves database-backed default type IDs (where available) based on the current CO context.
   *
   * @return array Array of supported attributes and metadata for UI/configuration.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function getAttributes(): array
  {
    $coId = !empty($this->curCoId) ? (int)$this->curCoId : null;

    $Types = null;
    if (!empty($coId)) {
      $Types = TableRegistry::getTableLocator()->get('Types');
    }

    $preferredNameTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Names.type', 'preferred') : null);

    $eppnIdentifierTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Identifiers.type', 'eppn') : null);
    $enterpriseIdentifierTypeId = (!empty($Types) ? $Types->getTypeId($coId, 'Identifiers.type', 'enterprise') : null);

    return [
      'eduPerson' => [
        'objectclass' => [
          'required' => false
        ],
        'attributes' => [
          'eduPersonAffiliation' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'PersonRoles.affiliation_type'
          ],
          'eduPersonEntitlement' => [
            'required' => false,
            'multiple' => true
          ],
          'eduPersonNickname' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'Names.type',
            'default_type_id' => $preferredNameTypeId
          ],
          'eduPersonOrcid' => [
            'required'      => false,
            'multiple'      => true,
            'alloworgvalue' => true
          ],
          'eduPersonPrincipalName' => [
            'required'        => false,
            'multiple'        => false,
            'alloworgvalue'   => true,
            'type_attribute'  => 'Identifiers.type',
            'default_type_id' => $eppnIdentifierTypeId
          ],
          'eduPersonPrincipalNamePrior' => [
            'required'        => false,
            'multiple'        => true,
            'type_attribute'  => 'Identifiers.type',
            'default_type_id' => $eppnIdentifierTypeId
          ],
          'eduPersonScopedAffiliation' => [
            'required'       => false,
            'multiple'       => true,
            'requirescope'   => true,
            'type_attribute' => 'PersonRoles.affiliation_type'
          ],
          'eduPersonUniqueId' => [
            'required'        => false,
            'multiple'        => false,
            'requirescope'    => true,
            'type_attribute'  => 'Identifiers.type',
            'default_type_id' => $enterpriseIdentifierTypeId
          ]
        ]
      ]
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema (eduPerson).
   *
   * @note TODO: Data provisioning needs attention following schema migration from ldap_schema_attributes to direct columns on this table.
   *
   * This method is invoked by the LDAP provisioning pipeline while building the outbound
   * LDAP attribute set for an entry. It returns a plain PHP array suitable for passing
   * to the LDAP server add/modify operations (eg `ldap_add` / `ldap_mod_replace`-style payloads).
   *
   * Contract:
   * - Only return attributes that are enabled for export in the schema instance configuration
   *   (ie: the corresponding `ldap_schema_attributes` row is `required` OR `export`).
   * - If this schema contributes any attributes, it MUST also ensure the schema objectclass
   *   (`eduPerson`) is present in `objectClass` (see ensureSchemaObjectClass()).
   *
   * Operation semantics:
   * - On {@see $op} = 'add': emit only attributes that have values.
   * - On {@see $op} = 'modify' or 'rename': for any enabled attribute that cannot be populated,
   *   emit an empty array (`attr => []`) to request removal of any previously provisioned values.
   *   (Deletion semantics depend on the caller/LDAP server implementation.)
   *
   * Mapping summary (People only, eduPerson):
   * - eduPersonAffiliation:
   *   - From Person Roles affiliation type (best-effort). If the contained affiliation Type entity
   *     provides an eduPerson mapping, that value is preferred; otherwise the Type's `value` is used.
   * - eduPersonScopedAffiliation:
   *   - Same as eduPersonAffiliation, but with a scope suffix appended (eg `staff@example.org`).
   *   - Only emitted when a scope suffix is configured/available; on modify/rename may be cleared.
   * - eduPersonEntitlement:
   *   - Best-effort derived from group memberships (eg contained Group names) unless a dedicated
   *     entitlement mapping service is available upstream.
   * - eduPersonNickname:
   *   - From Name records filtered by configured `type_id` (default: preferred), rendered as a
   *     CN-like string (eg "John Doe").
   * - eduPersonOrcid:
   *   - From Identifier records of configured `type_id` (default: ORCID), optionally preferring
   *     organizational identity values when `use_org_value` is enabled.
   * - eduPersonPrincipalName:
   *   - Single-valued identifier (default: eppn), optionally preferring organizational identity
   *     values when `use_org_value` is enabled.
   * - eduPersonPrincipalNamePrior:
   *   - Multi-valued identifiers (default: eppn), optionally preferring organizational identity
   *     values when `use_org_value` is enabled.
   * - eduPersonUniqueId:
   *   - Single-valued identifier (default: enterprise) with scope suffix appended; requires scope.
   *
   * Example (typical add for "John Doe" with scope "example.org"):
   * <code>
   * [
   *   'objectClass'                 => ['eduPerson'],
   *   'eduPersonAffiliation'        => ['staff', 'member'],
   *   'eduPersonScopedAffiliation'  => ['staff@example.org', 'member@example.org'],
   *   'eduPersonEntitlement'        => ['CO:members:active', 'Some Service Group'],
   *   'eduPersonNickname'           => ['John Doe'],
   *   'eduPersonOrcid'              => ['https://orcid.org/0000-0002-1825-0097'],
   *   'eduPersonPrincipalName'      => 'jdoe@example.org',
   *   'eduPersonPrincipalNamePrior' => ['john.doe@example.org'],
   *   'eduPersonUniqueId'           => '12345678@example.org'
   * ]
   * </code>
   *
   * Example (modify/rename where enabled attributes are now absent and should be cleared):
   * <code>
   * [
   *   'objectClass'                 => ['eduPerson'],
   *   'eduPersonOrcid'              => [],
   *   'eduPersonPrincipalNamePrior' => [],
   *   'eduPersonNickname'           => []
   * ]
   * </code>
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (eg: Person or Group).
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

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    // Resolve per-schema attribute export config (required OR export)
    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.EduPersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $enabled = function (string $attr) use ($cfgByAttr): bool {
      return $this->ldapSchemaAttributeEnabled($cfgByAttr[$attr] ?? null);
    };

    $affiliationEnabled       = $enabled('eduPersonAffiliation');
    $entitlementEnabled       = $enabled('eduPersonEntitlement');
    $nicknameEnabled          = $enabled('eduPersonNickname');
    $orcidEnabled             = $enabled('eduPersonOrcid');
    $eppnEnabled              = $enabled('eduPersonPrincipalName');
    $eppnPriorEnabled         = $enabled('eduPersonPrincipalNamePrior');
    $scopedAffiliationEnabled = $enabled('eduPersonScopedAffiliation');
    $uniqueIdEnabled          = $enabled('eduPersonUniqueId');

    if (
      !$affiliationEnabled
      && !$entitlementEnabled
      && !$nicknameEnabled
      && !$orcidEnabled
      && !$eppnEnabled
      && !$eppnPriorEnabled
      && !$scopedAffiliationEnabled
      && !$uniqueIdEnabled
    ) {
      return $ret;
    }

    $coId = !empty($data->co_id) ? (int)$data->co_id : null;

    // Scope handling for scoped eduPerson attributes:
    // - If a scope suffix is configured, we build it as "@{scopeSuffix}" and append it to values.
    // - If no scope suffix is configured, scoped attributes that require it will not be populated
    //   (and on modify/rename will be emitted as [] to request clearing any previously set values).
    $scopeSuffix = $this->resolveScopeSuffix($provisioningTarget);
    $scope = (!empty($scopeSuffix) ? ('@' . $scopeSuffix) : '');

    // eduPersonAffiliation
    if ($affiliationEnabled) {
      $vals = [];

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }

        $v = null;

        if (!empty($pr->affiliation_type) && is_object($pr->affiliation_type)) {
          // Prefer explicit edupersonaffiliation mapping if present on Type, else use value.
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
        $ret['eduPersonAffiliation'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonAffiliation'] = [];
      }
    }

    // eduPersonScopedAffiliation
    if ($scopedAffiliationEnabled) {
      $vals = [];

      if (!empty($scope)) {
        foreach (($data->person_roles ?? []) as $pr) {
          if (!is_object($pr)) {
            continue;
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
        $ret['eduPersonScopedAffiliation'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonScopedAffiliation'] = [];
      }
    }

    // eduPersonEntitlement
    if ($entitlementEnabled) {
      $vals = [];

      foreach (($data->group_members ?? []) as $gm) {
        if (!is_object($gm)) {
          continue;
        }

        // If Group is contained on the GroupMember, use its name as a fallback entitlement-like value.
        // (If you have a v5 entitlement mapping service, this is the place to call it.)
        if (!empty($gm->group) && is_object($gm->group) && !empty($gm->group->name)) {
          $vals[] = (string)$gm->group->name;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['eduPersonEntitlement'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonEntitlement'] = [];
      }
    }

    // eduPersonNickname
    if ($nicknameEnabled) {
      $targetTypeId = $this->resolveAttributeTypeId(
        cfgByAttr: $cfgByAttr,
        attrName: 'eduPersonNickname',
        coId: $coId,
        typeAttribute: 'Names.type',
        defaultTypeValue: 'preferred'
      );

      $vals = [];

      foreach (($data->names ?? []) as $n) {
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
        $ret['eduPersonNickname'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonNickname'] = [];
      }
    }

    // eduPersonOrcid
    if ($orcidEnabled) {
      $useOrgValue = !empty($cfgByAttr['eduPersonOrcid']['use_org_value']);

      $targetTypeId = $this->resolveAttributeTypeId(
        cfgByAttr: $cfgByAttr,
        attrName: 'eduPersonOrcid',
        coId: $coId,
        typeAttribute: 'Identifiers.type',
        defaultTypeValue: 'orcid'
      );

      $vals = [];

      $consumeIdentifierList = static function (array $idents) use (&$vals, $targetTypeId): void {
        foreach ($idents as $id) {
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
      };

      if ($useOrgValue) {
        foreach (($data->org_identity_links ?? []) as $lnk) {
          if (!is_object($lnk) || empty($lnk->org_identity) || !is_object($lnk->org_identity)) {
            continue;
          }
          $consumeIdentifierList((array)($lnk->org_identity->identifiers ?? []));
        }
      }

      if (empty($vals)) {
        $consumeIdentifierList((array)($data->identifiers ?? []));
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['eduPersonOrcid'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonOrcid'] = [];
      }
    }

    // eduPersonPrincipalName
    if ($eppnEnabled) {
      $useOrgValue = !empty($cfgByAttr['eduPersonPrincipalName']['use_org_value']);

      $targetTypeId = $this->resolveAttributeTypeId(
        cfgByAttr: $cfgByAttr,
        attrName: 'eduPersonPrincipalName',
        coId: $coId,
        typeAttribute: 'Identifiers.type',
        defaultTypeValue: 'eppn'
      );

      $val = null;

      $findFirstIdentifier = static function (array $idents) use ($targetTypeId): ?string {
        foreach ($idents as $id) {
          if (!is_object($id) || empty($id->identifier)) {
            continue;
          }

          if (!empty($targetTypeId)) {
            $idTypeId = (!empty($id->type_id) ? (int)$id->type_id : null);
            if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
              continue;
            }
          }

          return (string)$id->identifier;
        }

        return null;
      };

      if ($useOrgValue) {
        foreach (($data->org_identity_links ?? []) as $lnk) {
          if (!is_object($lnk) || empty($lnk->org_identity) || !is_object($lnk->org_identity)) {
            continue;
          }

          $val = $findFirstIdentifier((array)($lnk->org_identity->identifiers ?? []));
          if (!empty($val)) {
            break;
          }
        }
      }

      if (empty($val)) {
        $val = $findFirstIdentifier((array)($data->identifiers ?? []));
      }

      if (!empty($val)) {
        $ret['eduPersonPrincipalName'] = $val;
      } elseif ($isModifyLike) {
        $ret['eduPersonPrincipalName'] = [];
      }
    }

    // eduPersonPrincipalNamePrior
    if ($eppnPriorEnabled) {
      $useOrgValue = !empty($cfgByAttr['eduPersonPrincipalNamePrior']['use_org_value']);

      $targetTypeId = $this->resolveAttributeTypeId(
        cfgByAttr: $cfgByAttr,
        attrName: 'eduPersonPrincipalNamePrior',
        coId: $coId,
        typeAttribute: 'Identifiers.type',
        defaultTypeValue: 'eppn'
      );

      $vals = [];

      $consumeIdentifierList = static function (array $idents) use (&$vals, $targetTypeId): void {
        foreach ($idents as $id) {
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
      };

      if ($useOrgValue) {
        foreach (($data->org_identity_links ?? []) as $lnk) {
          if (!is_object($lnk) || empty($lnk->org_identity) || !is_object($lnk->org_identity)) {
            continue;
          }
          $consumeIdentifierList((array)($lnk->org_identity->identifiers ?? []));
        }
      }

      if (empty($vals)) {
        $consumeIdentifierList((array)($data->identifiers ?? []));
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['eduPersonPrincipalNamePrior'] = $vals;
      } elseif ($isModifyLike) {
        $ret['eduPersonPrincipalNamePrior'] = [];
      }
    }

    // eduPersonUniqueId
    if ($uniqueIdEnabled) {
      $targetTypeId = $this->resolveAttributeTypeId(
        cfgByAttr: $cfgByAttr,
        attrName: 'eduPersonUniqueId',
        coId: $coId,
        typeAttribute: 'Identifiers.type',
        defaultTypeValue: 'enterprise'
      );

      $val = null;

      foreach (($data->identifiers ?? []) as $id) {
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
        $ret['eduPersonUniqueId'] = $val;
      } elseif ($isModifyLike) {
        $ret['eduPersonUniqueId'] = [];
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Helper: resolve a configured type_id for an attribute, or fall back to a default Types-backed type.
   *
   * This centralizes the repeated pattern used by multiple eduPerson attributes:
   * - read type_id from $cfgByAttr[$attrName]['type_id']
   * - if empty, resolve a default Types.id for ($typeAttribute, $defaultTypeValue) in this CO
   *
   * @param array<string,array<string,mixed>> $cfgByAttr Attribute config keyed by attribute name
   * @param string $attrName Attribute key (eg "eduPersonUniqueId")
   * @param int|null $coId CO ID for resolving Types-backed defaults (may be null if unknown)
   * @param string $typeAttribute Types.attribute (eg "Identifiers.type", "Names.type")
   * @param string $defaultTypeValue Types.value (eg "enterprise", "eppn", "preferred")
   * @return int|null
   */
  private function resolveAttributeTypeId(
    array $cfgByAttr,
    string $attrName,
    ?int $coId,
    string $typeAttribute,
    string $defaultTypeValue
  ): ?int {
    $typeId = $cfgByAttr[$attrName]['type_id'] ?? null;
    $typeId = ($typeId !== null && $typeId !== '') ? (int)$typeId : null;

    if (!empty($typeId)) {
      return $typeId;
    }

    return $this->resolveTypeId($coId, $typeAttribute, $defaultTypeValue);
  }

  /**
   * Helper: resolve default Types.id for a type "value".
   *
   * @param int|null $coId
   * @param string $attribute Eg: 'Identifiers.type'
   * @param string $value Eg: 'eppn'
   * @return int|null
   */
  private function resolveTypeId(?int $coId, string $attribute, string $value): ?int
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
  private function renderName(object $name): string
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
  private function resolveScopeSuffix(ProvisioningTarget $provisioningTarget): ?string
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
