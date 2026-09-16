<?php
/**
 * COmanage Registry LDAP Connector Schema Person Table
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

use App\Lib\Enum\StatusEnum;
use App\Model\Entity\Person;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class PersonSchemasTable extends Table {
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
   * Sets behaviors, associations, primary link, default contains (including filtered attributes),
   * and permissions for Person schema.
   *
   * @param array $config Table configuration options passed to the constructor.
   * @return void
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function initialize(array $config): void {
    parent::initialize($config);

    $this->addBehavior('Changelog');
    $this->addBehavior('Log');
    $this->addBehavior('Timestamp');

    $this->belongsTo('LdapConnector.LdapSchemas');

    $this->setPrimaryLink(['LdapConnector.ldap_schema_id']);

    $this->setViewContains(['LdapSchemas']);
    $this->setEditContains(['LdapSchemas']);
    $this->setIndexContains(['LdapSchemas']);
    $this->setRedirectGoal('self');
    $this->setRedirectGoal(action: 'delete', goal: 'deleted');

    $this->setAutoViewVars([
      'statuses' => [
        'type'  => 'enum',
        'class' => 'SuspendableStatusEnum'
      ]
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
   * This method retrieves a description from the provisioning target
   * if available and uses it as the display field.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Default schema values for Person.
   *
   * Required attributes (cn, sn) are enabled by default.
   *
   * @param int|null $coId CO ID for resolving default Types
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(?int $coId = null): array {
    return [
      'cn' => true,
      'sn' => true,
    ];
  }

  /**
   * Hook to assemble LDAP attributes for the "person" objectclass (People only).
   *
   * Mapping:
   * - cn: derived from the Person's primary name (prefer full_name; fallback "." if blank/missing)
   * - sn: derived from the Person's primary name family (fallback "." if blank/missing)
   * - userPassword: exports only salted SHA1 hashes (password_type = "SH") as "{SSHA}{$hash}"
   * - pwdAccountLockedTime: set to "000001010000Z" when Person status is Expired or Suspended;
   *   on modify/rename, cleared with an empty array when not applicable
   *
   * Example (modify):
   * <code>
   * [
   *   'objectClass'          => ['person'],
   *   'cn'                   => 'Robert Andrews',
   *   'sn'                   => 'Andrews',
   *   'userPassword'         => ['{SSHA}...'],
   *   'pwdAccountLockedTime' => [],
   * ]
   * </code>
   *
   * Notes:
   * - When this schema contributes any attributes, it also ensures 'objectClass' includes
   *   this schema's objectclass (eg 'person').
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target being processed.
   * @param string $className Provisioned model name (eg: People, Groups).
   * @param object $data Provisioned entity.
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> LDAP attributes for this schema.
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

    $schema = $this->resolveSchemaRecordForProvisioningTarget($provisioningTarget);
    if (empty($schema)) {
      return $ret;
    }

    $isModifyLike = ($op === 'modify' || $op === 'rename');

    if (!empty($schema->cn)) {
      $ret['cn'] = $this->assembleCn($data);
    }

    if (!empty($schema->sn)) {
      $ret['sn'] = $this->assembleSn($data);
    }

    if (!empty($schema->user_password)) {
      $pw = $this->assembleUserPassword($data, $isModifyLike);
      if ($pw !== null) {
        $ret['userPassword'] = $pw;
      }
    }

    if (!empty($schema->pwd_account_locked_time)) {
      $lock = $this->assemblePwdAccountLockedTime($data, $isModifyLike);
      if ($lock !== null) {
        $ret['pwdAccountLockedTime'] = $lock;
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Assemble the cn (Common Name) attribute from the Person's primary name.
   *
   * @param Person $person Provisioned Person entity.
   * @return string Common name, or '.' if missing/blank.
   */
  protected function assembleCn(Person $person): string
  {
    $primaryName = $person->primary_name ?? null;

    if (is_object($primaryName)) {
      if (isset($primaryName->full_name) && (string)$primaryName->full_name !== '') {
        return (string)$primaryName->full_name;
      }

      $given  = !empty($primaryName->given) ? (string)$primaryName->given : '';
      $family = !empty($primaryName->family) ? (string)$primaryName->family : '';
      $cn = trim($given . ' ' . $family);

      if ($cn !== '') {
        return $cn;
      }
    }

    return '.';
  }

  /**
   * Assemble the sn (Surname) attribute from the Person's primary name family.
   *
   * @param Person $person Provisioned Person entity.
   * @return string Surname, or '.' if missing/blank.
   */
  protected function assembleSn(Person $person): string
  {
    $primaryName = $person->primary_name ?? null;

    if (is_object($primaryName) && isset($primaryName->family)) {
      $sn = (string)$primaryName->family;
      if ($sn !== '') {
        return $sn;
      }
    }

    return '.';
  }

  /**
   * Assemble the userPassword attribute from salted SHA1 passwords.
   *
   * @param Person $person Provisioned Person entity.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null Password values, empty array to clear on modify, or null if unchanged on add.
   */
  protected function assembleUserPassword(Person $person, bool $isModifyLike): ?array
  {
    $values = [];

    foreach (($person->passwords ?? []) as $p) {
      if (!is_object($p)) {
        continue;
      }

      $ptype = (string)($p->type ?? '');
      $pval  = (string)($p->password ?? '');

      if ($ptype === 'SH' && $pval !== '') {
        $prefix = str_starts_with($pval, '{SSHA}') ? '' : '{SSHA}';
        $values[] = $prefix . $pval;
      }
    }

    $values = array_values(array_unique(array_filter($values, static fn($v) => $v !== '')));

    if (!empty($values)) {
      return $values;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Assemble the pwdAccountLockedTime attribute based on Person status.
   *
   * @param Person $person Provisioned Person entity.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return string|array<mixed>|null Lock timestamp, empty array to clear on modify, or null if unchanged on add.
   */
  protected function assemblePwdAccountLockedTime(Person $person, bool $isModifyLike): string|array|null
  {
    $status = (string)($person->status ?? '');

    $isLocked = (
      $status === StatusEnum::Expired
      || $status === StatusEnum::Suspended
    );

    if ($isLocked) {
      return '000001010000Z';
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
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

    foreach (['cn', 'sn', 'user_password', 'pwd_account_locked_time'] as $f) {
      $validator->add($f, [
        'content' => ['rule' => 'boolean']
      ]);
      $validator->allowEmptyString($f);
    }

    return $validator;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate Person Schema definitions for a given LDAP Schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id'],
        'Duplicate Person Schema definition for this LDAP Schema'
      ),
      'uniquePersonSchemaPerSchema',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * The LDAP objectclass this schema model manages.
   *
   * @return string Objectclass name managed by this schema.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function ldapObjectClass(): string
  {
    return 'person';
  }
}
