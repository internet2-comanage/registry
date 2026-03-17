<?php
/**
 * COmanage Registry LDAP Connector Schema voPerson Table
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

use App\Model\Entity\ProvisioningTarget;
use App\Model\Entity\Person;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class VoPersonSchemasTable extends Table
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
    $this->hasMany('LdapConnector.LdapSchemaAttributes', [
      'foreignKey'   => 'ldap_schema_id',
      'bindingKey'   => 'ldap_schema_id',
      'propertyName' => 'ldap_schema_attributes',
      'conditions'   => ['LdapSchemaAttributes.objectclass' => 'voPerson'],
      'dependent'    => false,
    ]);

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    // Dynamically load only the attributes relevant to this schema's objectclass
    $this->setViewContains($this->ldapSchemaAttributesContain());
    $this->setEditContains($this->ldapSchemaAttributesContain());
    $this->setIndexContains(['LdapSchemas']);
    $this->setRedirectGoal('self');

    // View vars for type pickers (Types-backed)
    $this->setAutoViewVars([
      'identifierTypes' => [
        'type' => 'type',
        'attribute' => 'Identifiers.type',
      ],
      'nameTypes' => [
        'type' => 'type',
        'attribute' => 'Names.type',
      ],
    ]);

    $this->setPermissions([
      'entity' => [
        'delete' => ['platformAdmin', 'coAdmin'],
        'edit'   => ['platformAdmin', 'coAdmin'],
        'view'   => ['platformAdmin', 'coAdmin'],
      ],
      'table' => [
        'add'   => ['platformAdmin', 'coAdmin'],
        'index' => ['platformAdmin', 'coAdmin'],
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
   * Define the LDAP Schema attributes for voPerson.
   *
   * Notes:
   * - v5 uses Types-backed `type_id` rather than v4's `extendedtype/defaulttype`.
   * - We'll wire up the type pickers via `type_attribute` so the UI can render selectors,
   *   and later map defaults (if desired) in getAttributes() similarly to eduPerson.
   *
   * @return array
   * @since  COmanage Registry v5.3.0
   */
  public function getAttributes(): array
  {
    return [
      'voPerson' => [
        'objectclass' => [
          'required' => false,
        ],
        'attributes' => [
          'voPersonAffiliation' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonApplicationPassword' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonApplicationUID' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'Identifiers.type',
          ],
          'voPersonAuthorName' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'Names.type',
          ],
          'voPersonCertificateDN' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonCertificateIssuerDN' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonExternalID' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'Identifiers.type',
          ],
          'voPersonID' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'Identifiers.type',
          ],
          'voPersonPolicyAgreement' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonSoRID' => [
            'required'       => false,
            'multiple'       => true,
            'type_attribute' => 'Identifiers.type',
          ],
          'voPersonStatus' => [
            'required' => false,
            'multiple' => true,
          ],
          'voPersonToken' => [
            'required' => false,
            'multiple' => true,
          ],
        ],
      ],
    ];
  }

  /**
   * Hook to assemble LDAP attributes for this schema.
   *
   * This method aims for v4 parity (CoLdapProvisionerTarget::assembleAttributes) for the voPerson
   * objectclass, but with two important interim behaviors:
   *
   * - Attribute Options (v4 `attr_opts`) are not configurable yet in v5, so we centralize all
   *   decisions behind helper methods. The helpers currently default to "disabled", but are written
   *   so you can later wire in the missing configuration without rewriting this method.
   * - Service mapping helpers (for app-scoped attributes like `;app-foo`) are stubs that return
   *   syntactically correct results (usually empty). Once the v5 equivalents of v4 mapping functions
   *   are available/configured, you only need to update the helpers.
   *
   * Example return (typical add; attribute options disabled):
   * <code>
   * [
   *   'objectClass'               => ['voPerson'],
   *   'voPersonAffiliation'       => ['member', 'staff'],
   *   'voPersonAuthorName'        => ['J. Doe'],
   *   'voPersonExternalID'        => ['epuid:12345'],
   *   'voPersonID'                => ['epuid:12345'],
   *   'voPersonSoRID'             => ['sorid:HR:998877'],
   *   'voPersonPolicyAgreement'   => ['https://example.org/tc'],
   *   'voPersonCertificateDN'     => ['CN=John Doe,OU=People,O=Example'],
   *   'voPersonCertificateIssuerDN' => ['CN=Example CA,O=Example'],
   *   'voPersonStatus'            => 'active',
   *   'voPersonToken'             => ['abcdef123456'],
   * ]
   * </code>
   *
   * Example return (typical add; attribute options enabled):
   * <code>
   * [
   *   'objectClass' => ['voPerson'],
   *
   *   // Role-scoped values (one value set per role)
   *   'voPersonAffiliation;role-101' => ['member'],
   *   'voPersonAffiliation;role-102' => ['staff'],
   *
   *   // Language-tagged name values
   *   'voPersonAuthorName;lang-en' => ['John Doe'],
   *   'voPersonAuthorName;lang-fr' => ['Jean Doe'],
   *
   *   // Application-scoped identifier values (derived via identifier-type -> service short_label mapping)
   *   'voPersonApplicationUID;app-globus' => ['jdoe'],
   *   'voPersonApplicationUID;app-k8s'    => ['jdoe'],
   *
   *   // Application-scoped passwords (derived via password-authenticator -> service short_label mapping)
   *   'voPersonApplicationPassword;app-vpn'    => ['{SSHA}...'],
   *   'voPersonApplicationPassword;app-gitlab' => ['(CRYPT)...'],
   *
   *   // Scope-scoped certificate attributes (eg per certificate/credential record)
   *   'voPersonCertificateDN;scope-55'       => ['CN=John Doe,OU=People,O=Example'],
   *   'voPersonCertificateIssuerDN;scope-55' => ['CN=Example CA,O=Example'],
   *
   *   // Time-scoped policy agreements (eg one per acceptance timestamp)
   *   'voPersonPolicyAgreement;time-1735689600' => ['https://example.org/tc'],
   *
   *   // Type-scoped tokens (eg TOTP serials)
   *   'voPersonToken;type-totp' => ['abcdef123456'],
   *
   *   // Status (and optionally per-role status)
   *   'voPersonStatus'          => 'active',
   *   'voPersonStatus;role-101' => 'active',
   *   'voPersonStatus;role-102' => 'active',
   * ]
   * </code>
   *
   * Example return (modify/rename clearing enabled-but-missing):
   * <code>
   * [
   *   'objectClass'                 => ['voPerson'],
   *   'voPersonCertificateDN'       => [],
   *   'voPersonCertificateIssuerDN' => [],
   * ]
   * </code>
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

    if ($className !== 'People' || !($data instanceof Person)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    $cfg = $this->resolveSchemaAttributeConfigForProvisioningTarget(
      $provisioningTarget,
      'LdapConnector.VoPersonSchemas',
      $this->ldapObjectClass()
    );

    $cfgByAttr = $cfg['cfgByAttr'];

    $enabled = fn(string $attr): bool => $this->ldapSchemaAttributeEnabled($cfgByAttr[$attr] ?? null);

    // If nothing is enabled for export for this schema instance, stop early.
    // (Use actual resolved config rather than a hardcoded attribute list.)
    $anyEnabled = false;
    foreach ($cfgByAttr as $attrName => $row) {
      if ($this->ldapSchemaAttributeEnabled(is_array($row) ? $row : null)) {
        $anyEnabled = true;
        break;
      }
    }

    if (!$anyEnabled) {
      $this->llog('debug', "No voPerson attributes enabled for export. Returning empty.");
      return $ret;
    }

    // voPersonAffiliation (from person roles)
    if ($enabled('voPersonAffiliation')) {
      $vals = [];

      foreach (($data->person_roles ?? []) as $pr) {
        if (!is_object($pr)) {
          continue;
        }

        $v = (string)($pr->affiliation ?? '');
        if ($v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonAffiliation'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonAffiliation'] = [];
      }
    }

    // voPersonAuthorName (names, type-filterable)
    if ($enabled('voPersonAuthorName')) {
      $targetTypeId = $this->extractConfiguredTypeId($cfgByAttr, 'voPersonAuthorName');

      $vals = [];
      foreach (($data->names ?? []) as $n) {
        if (!is_object($n)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $nTypeId = !empty($n->type_id) ? (int)$n->type_id : null;
          if (empty($nTypeId) || $nTypeId !== $targetTypeId) {
            continue;
          }
        }

        $rendered = $this->renderNameCnLike($n);
        if ($rendered !== '') {
          $vals[] = $rendered;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonAuthorName'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonAuthorName'] = [];
      }
    }

    // Identifier-derived attributes (type-filterable)
    $identAttrs = [
      'voPersonApplicationUID',
      'voPersonExternalID',
      'voPersonID',
      'voPersonSoRID',
    ];

    foreach ($identAttrs as $attr) {
      if (!$enabled($attr)) {
        continue;
      }

      // ApplicationUID is special when attribute options are enabled (v4: ;app-*)
      if ($attr === 'voPersonApplicationUID') {
        $assembled = $this->assembleVoPersonApplicationUidAttribute(
          provisioningTarget: $provisioningTarget,
          person: $data,
          cfgByAttr: $cfgByAttr,
          isModifyLike: $isModifyLike
        );

        $ret = array_merge($ret, $assembled);
        continue;
      }

      $targetTypeId = $this->extractConfiguredTypeId($cfgByAttr, $attr);

      $vals = [];
      foreach (($data->identifiers ?? []) as $id) {
        if (!is_object($id)) {
          continue;
        }

        if (!empty($targetTypeId)) {
          $idTypeId = !empty($id->type_id) ? (int)$id->type_id : null;
          if (empty($idTypeId) || $idTypeId !== $targetTypeId) {
            continue;
          }
        }

        $v = (string)($id->identifier ?? '');
        if ($v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret[$attr] = $vals;
      } elseif ($isModifyLike) {
        $ret[$attr] = [];
      }
    }

    // voPersonApplicationPassword (v4: only meaningful with attr options => ;app-*)
    if ($enabled('voPersonApplicationPassword')) {
      $assembled = $this->assembleVoPersonApplicationPasswordAttribute(
        provisioningTarget: $provisioningTarget,
        person: $data,
        cfgByAttr: $cfgByAttr,
        isModifyLike: $isModifyLike
      );

      $ret = array_merge($ret, $assembled);
    }

    // Certificates
    if ($enabled('voPersonCertificateDN')) {
      $vals = [];
      foreach (($data->certificates ?? []) as $cr) {
        if (!is_object($cr)) {
          continue;
        }
        $v = (string)($cr->subject_dn ?? '');
        if ($v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonCertificateDN'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonCertificateDN'] = [];
      }
    }

    if ($enabled('voPersonCertificateIssuerDN')) {
      $vals = [];
      foreach (($data->certificates ?? []) as $cr) {
        if (!is_object($cr)) {
          continue;
        }
        $v = (string)($cr->issuer_dn ?? '');
        if ($v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonCertificateIssuerDN'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonCertificateIssuerDN'] = [];
      }
    }

    // Policy Agreements (URLs)
    if ($enabled('voPersonPolicyAgreement')) {
      $vals = [];

      foreach (($data->co_t_and_c_agreements ?? []) as $tc) {
        if (!is_object($tc)) {
          continue;
        }

        // Best-effort: match v4 semantics (agreement_time + active T&C + url).
        // We assume the relevant pieces exist in the entity graph.
        $url = null;
        if (!empty($tc->co_terms_and_conditions) && is_object($tc->co_terms_and_conditions)) {
          $url = (string)($tc->co_terms_and_conditions->url ?? '');
        } elseif (!empty($tc->url)) {
          $url = (string)$tc->url;
        }

        if (!empty($url)) {
          $vals[] = $url;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonPolicyAgreement'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonPolicyAgreement'] = [];
      }
    }

    // Status
    if ($enabled('voPersonStatus')) {
      $status = (string)($data->status ?? '');
      if ($status !== '') {
        // v4 mapped to API strings; for now we pass through the existing value.
        // If you need the v4 StatusEnum::$to_api mapping, wire it here later.
        $ret['voPersonStatus'] = $status;
      } elseif ($isModifyLike) {
        $ret['voPersonStatus'] = [];
      }
    }

    // Token(s) (eg TOTP serials)
    if ($enabled('voPersonToken')) {
      $vals = [];
      foreach (($data->totp_tokens ?? []) as $tt) {
        if (!is_object($tt)) {
          continue;
        }
        $v = (string)($tt->serial ?? '');
        if ($v !== '') {
          $vals[] = $v;
        }
      }

      $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

      if (!empty($vals)) {
        $ret['voPersonToken'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonToken'] = [];
      }
    }

    if (!empty($ret)) {
      $this->ensureSchemaObjectClass($ret);
    } else {
      $this->llog('debug', "Ret is empty after processing. Not calling ensureSchemaObjectClass(), so voPerson objectClass is NOT added.");
    }

    return $ret;
  }

  /**
   * Map an identifier type (Types.id) to one or more service short labels.
   *
   * v4 parity target: CoService::mapIdentifierToLabels(co_id, identifier_type) which can return
   * multiple labels for a single identifier type.
   *
   * Current behavior: returns an empty array (mapping not wired yet).
   *
   * Example return:
   * <code>
   * [
   *   12 => 'globus',
   *   34 => 'k8s'
   * ]
   * </code>
   *
   * @param int|null $coId
   * @param int|null $typeId Types.id (Identifiers.type)
   * @return array<int,string> Map of service_id => short_label
   * @since COmanage Registry v5.3.0
   */
  private function mapIdentifierTypeIdToServiceLabels(?int $coId, ?int $typeId): array
  {
    if (empty($coId) || empty($typeId)) {
      return [];
    }

    // TODO: Implement when v5 has an equivalent mapping service available.
    return [];
  }

  /**
   * Map a password authenticator reference to one or more service short labels.
   *
   * v4 parity target: CoService::mapAuthenticators(co_id) + group-based gating.
   *
   * Current behavior: returns an empty array (mapping not wired yet).
   *
   * Example return:
   * <code>
   * [
   *   7 => 'vpn',
   *   9 => 'gitlab'
   * ]
   * </code>
   *
   * @param int|null $coId
   * @param int|null $passwordAuthenticatorId
   * @param Person $person
   * @return array<int,string> Map of service_id => short_label
   * @since COmanage Registry v5.3.0
   */
  private function mapPasswordAuthenticatorToServiceLabels(
    ?int $coId,
    ?int $passwordAuthenticatorId,
    Person $person
  ): array {
    if (empty($coId) || empty($passwordAuthenticatorId)) {
      return [];
    }

    // TODO: Implement when v5 has an equivalent mapping service available.
    // This helper should also apply "service group" gating using the Person's group memberships.
    return [];
  }

  /**
   * Assemble voPersonApplicationUID.
   *
   * v4 behavior:
   * - If attribute options enabled, emit `voPersonApplicationUID;app-{short_label}` values for each
   *   mapped service short_label, and DO NOT emit a plain `voPersonApplicationUID` unless a label exists.
   * - If attribute options disabled, emit plain `voPersonApplicationUID` values.
   *
   * Example return (attr opts enabled):
   * <code>
   * [
   *   'voPersonApplicationUID;app-globus' => ['jdoe'],
   *   'voPersonApplicationUID;app-k8s'    => ['jdoe']
   * ]
   * </code>
   *
   * Example return (attr opts disabled):
   * <code>
   * [
   *   'voPersonApplicationUID' => ['jdoe']
   * ]
   * </code>
   *
   * @param ProvisioningTarget $provisioningTarget
   * @param Person $person
   * @param array<string,array<string,mixed>> $cfgByAttr
   * @param bool $isModifyLike
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function assembleVoPersonApplicationUidAttribute(
    ProvisioningTarget $provisioningTarget,
    Person $person,
    array $cfgByAttr,
    bool $isModifyLike
  ): array {
    $ret = [];

    $typeId = $this->extractConfiguredTypeId($cfgByAttr, 'voPersonApplicationUID');

    $vals = [];
    foreach (($person->identifiers ?? []) as $id) {
      if (!is_object($id)) {
        continue;
      }

      if (!empty($typeId)) {
        $idTypeId = !empty($id->type_id) ? (int)$id->type_id : null;
        if (empty($idTypeId) || $idTypeId !== $typeId) {
          continue;
        }
      }

      $v = (string)($id->identifier ?? '');
      if ($v !== '') {
        $vals[] = $v;
      }
    }

    $vals = array_values(array_unique(array_filter($vals, static fn($v) => $v !== '')));

    $attropts = $this->attributeOptionsEnabled($provisioningTarget);

    if (!$attropts) {
      if (!empty($vals)) {
        $ret['voPersonApplicationUID'] = $vals;
      } elseif ($isModifyLike) {
        $ret['voPersonApplicationUID'] = [];
      }

      return $ret;
    }

    // attr opts enabled => require mapped labels; emit scoped attributes only
    $coId = !empty($person->co_id) ? (int)$person->co_id : null;
    $labels = $this->mapIdentifierTypeIdToServiceLabels($coId, $typeId);

    if (!empty($labels) && !empty($vals)) {
      foreach ($labels as $serviceId => $shortLabel) {
        $shortLabel = trim((string)$shortLabel);
        if ($shortLabel === '') {
          continue;
        }

        $attr = 'voPersonApplicationUID;app-' . $shortLabel;
        $ret[$attr] = $vals;
      }
    } elseif ($isModifyLike) {
      // Best-effort: on modify-like operations, clear the base attribute key.
      // We cannot enumerate prior ;app-* variants without querying LDAP (v4 step (4)).
      $ret['voPersonApplicationUID'] = [];
    }

    return $ret;
  }

  /**
   * Assemble voPersonApplicationPassword.
   *
   * v4 behavior (attr opts enabled only):
   * - Emits `voPersonApplicationPassword;app-{short_label}` values derived from application passwords.
   *
   * Current interim behavior:
   * - If attr opts are disabled (default), return either [] or clearing semantics on modify-like.
   * - If attr opts are enabled but mapping helpers return empty, return syntactically correct output.
   *
   * Example return:
   * <code>
   * [
   *   'voPersonApplicationPassword;app-vpn' => ['{SSHA}...'],
   *   'voPersonApplicationPassword;app-gitlab' => ['{SSHA}...']
   * ]
   * </code>
   *
   * @param ProvisioningTarget $provisioningTarget
   * @param Person $person
   * @param array<string,array<string,mixed>> $cfgByAttr
   * @param bool $isModifyLike
   * @return array<string,mixed>
   * @since COmanage Registry v5.3.0
   */
  private function assembleVoPersonApplicationPasswordAttribute(
    ProvisioningTarget $provisioningTarget,
    Person $person,
    array $cfgByAttr,
    bool $isModifyLike
  ): array {
    $ret = [];

    $attropts = $this->attributeOptionsEnabled($provisioningTarget);

    if (!$attropts) {
      if ($isModifyLike) {
        $ret['voPersonApplicationPassword'] = [];
      }
      return $ret;
    }

    $coId = !empty($person->co_id) ? (int)$person->co_id : null;

    foreach (($person->passwords ?? []) as $pw) {
      if (!is_object($pw)) {
        continue;
      }

      $authenticatorId = !empty($pw->password_authenticator_id) ? (int)$pw->password_authenticator_id : null;
      $labels = $this->mapPasswordAuthenticatorToServiceLabels($coId, $authenticatorId, $person);

      if (empty($labels)) {
        continue;
      }

      $passwordType = (string)($pw->password_type ?? '');
      $passwordVal  = (string)($pw->password ?? '');

      if ($passwordVal === '') {
        continue;
      }

      // v4: CR => (CRYPT) prefix; SH => {SSHA}; otherwise raw
      $out = match ($passwordType) {
        'CR' => '(CRYPT)' . $passwordVal,
        'SH' => '{SSHA}' . $passwordVal,
        default => $passwordVal,
      };

      foreach ($labels as $serviceId => $shortLabel) {
        $shortLabel = trim((string)$shortLabel);
        if ($shortLabel === '') {
          continue;
        }

        $attr = 'voPersonApplicationPassword;app-' . $shortLabel;
        $ret[$attr][] = $out;
      }
    }

    // Normalize any collected lists
    foreach (array_keys($ret) as $k) {
      if (is_array($ret[$k])) {
        $ret[$k] = array_values(array_unique(array_filter($ret[$k], static fn($v) => $v !== '')));
      }
    }

    if (empty($ret) && $isModifyLike) {
      // Best-effort clearing key; cannot enumerate prior ;app-* variants without LDAP query.
      $ret['voPersonApplicationPassword'] = [];
    }

    return $ret;
  }

  /**
   * Extract configured Types.id (type_id) for an attribute from schema export configuration.
   *
   * @param array<string,array<string,mixed>> $cfgByAttr
   * @param string $attrName
   * @return int|null
   * @since COmanage Registry v5.3.0
   */
  private function extractConfiguredTypeId(array $cfgByAttr, string $attrName): ?int
  {
    $typeId = $cfgByAttr[$attrName]['type_id'] ?? null;
    $typeId = ($typeId !== null && $typeId !== '') ? (int)$typeId : null;

    return (!empty($typeId) ? $typeId : null);
  }

  /**
   * Render a Name(-like) object into a CN-like string.
   *
   * @param object $name
   * @return string
   * @since COmanage Registry v5.3.0
   */
  private function renderNameCnLike(object $name): string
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
   * Default validation rules.
   *
   * Enforces single instantiation per ldap_schema_id in a changelog-safe way.
   *
   * @param Validator $validator Validator instance.
   * @return Validator
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator
  {
    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger'],
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('ldap_schema_id', 'uniquePerSchemaRevisionParent', [
      'rule' => [
        'validateUnique',
        ['scope' => ['ldap_schema_id', 'revision', 'vo_person_schema_id']],
      ],
      'provider' => 'table',
      'message' => 'Duplicate voPerson Schema definition for this LDAP Schema',
    ]);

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
        ['ldap_schema_id', 'revision', 'vo_person_schema_id'],
        'Duplicate voPerson Schema definition for this LDAP Schema'
      ),
      'uniqueVoPersonSchemaPerSchemaRevisionParent',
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
    return 'voPerson';
  }
}
