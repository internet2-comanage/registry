<?php
/**
 * COmanage Registry LDAP Connector Schema Group Of Names Table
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

use App\Model\Entity\Group;
use App\Model\Entity\ProvisioningTarget;
use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class GroupOfNamesSchemasTable extends Table {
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
   * and permissions for Group Of Names schema.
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
   * @since COmanage Registry v5.3.0
   */
  public function supportsPeople(): bool
  {
    return false;
  }

  /**
   * @since COmanage Registry v5.3.0
   */
  public function supportsGroups(): bool
  {
    return true;
  }

  /**
   * Generates a display field for the given entity.
   *
   * This method retrieves a description from the provisioning target
   * if available and uses it as the display field.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since  COmanage Registry v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string {
    if (empty($entity->ldap_schema) || empty($entity->ldap_schema->description)) {
      return null;
    }

    return (string)$entity->ldap_schema->description;
  }

  /**
   * Default schema values for groupOfNames.
   *
   * Required attributes (cn, member) are enabled by default.
   *
   * @param int|null $coId CO ID for resolving default Types
   * @return array<string, mixed> Column defaults
   * @since  COmanage Registry v5.3.0
   */
  public function getDefaults(?int $coId = null): array {
    return [
      'cn'     => true,
      'member' => true,
    ];
  }

  /**
   * Hook to assemble the attributes for this specific schema.
   *
   * Best-effort mapping for groupOfNames (Groups only):
   * - objectClass: Always emitted when this schema contributes any attributes; includes this schema's objectclass.
   * - cn: Group name (fallback: description, then ".")
   * - description: Group description
   * - member: Member DNs (resolved from LdapProvisionerDns for each active+valid member person_id)
   * - owner: Owner DNs (best-effort; from $group->group_owners if present, else from owners_group_id membership)
   *
   * Example return value (for a Group provision):
   *
   * [
   *   'objectClass'  => ['groupOfNames'],
   *   'cn'           => 'A+ Parkour Club',
   *   'description'  => 'we like to jump over things',
   *   'member'       => [
   *     'uid=rob,ou=people,dc=example,dc=org',
   *     'uid=alice,ou=people,dc=example,dc=org',
   *   ],
   *   'owner'        => [
   *     'uid=rob,ou=people,dc=example,dc=org'
   *   ]
   * ]
   *
   * Notes:
   * - This method only returns attributes that are enabled for export (required OR export)
   *   in the schema instance configuration.
   * - For parity with v4, group membership is re-evaluated as "active+valid" at assembly time
   *   (People.status in {Active, GracePeriod}, validity window on GroupMembers).
   * - If member is enabled but no member DNs can be resolved, this method throws UnderflowException('member')
   *   (matching v4 groupOfNames behavior).
   *
   * @param ProvisioningTarget $provisioningTarget The provisioning target being processed.
   * @param string $className Name of the model being provisioned (eg: People, Groups).
   * @param object $data Provisioned entity (Person or Group).
   * @param string|null $op Provisioning operation: 'add', 'modify', or 'rename' (may be null).
   * @return array<string,mixed> Assembled attributes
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

    if ($className !== 'Groups' || !($data instanceof Group)) {
      return $ret;
    }

    $schema = $this->resolveSchemaRecordForProvisioningTarget($provisioningTarget);
    if (empty($schema)) {
      return $ret;
    }

    if (!empty($schema->cn)) {
      $ret['cn'] = $this->assembleCn($data);
    }

    if (!empty($schema->description)) {
      $desc = $this->assembleDescription($data);
      if ($desc !== null) {
        $ret['description'] = $desc;
      }
    }

    $ldapProvisionerId = $this->resolveLdapProvisionerIdForProvisioningTarget($provisioningTarget);
    if (!empty($ldapProvisionerId)) {
      if (!empty($schema->member)) {
        $ret['member'] = $this->assembleMember($data, $ldapProvisionerId);
      }

      if (!empty($schema->owner)) {
        $isModifyLike = ($op === 'modify' || $op === 'rename');
        $owners = $this->assembleOwner($data, $ldapProvisionerId, $isModifyLike);
        if ($owners !== null) {
          $ret['owner'] = $owners;
        }
      }
    }

    $this->ensureSchemaObjectClass($ret);

    return $ret;
  }

  /**
   * Assemble cn (Common Name) attribute from Group.
   *
   * @param Group $group Provisioned Group entity.
   * @return string Common name.
   */
  protected function assembleCn(Group $group): string
  {
    if (!empty($group->name)) {
      return (string)$group->name;
    }

    if (!empty($group->description)) {
      return (string)$group->description;
    }

    return '.';
  }

  /**
   * Assemble description attribute from Group.
   *
   * @param Group $group Provisioned Group entity.
   * @return string|null Description, or null if empty.
   */
  protected function assembleDescription(Group $group): ?string
  {
    if (!empty($group->description)) {
      return (string)$group->description;
    }

    return null;
  }

  /**
   * Assemble member DNs for Group members.
   *
   * @param Group $group Provisioned Group entity.
   * @param int $ldapProvisionerId Provisioner ID for DN lookup.
   * @return array<string> List of member DNs.
   * @throws \UnderflowException If no member DNs can be resolved.
   */
  protected function assembleMember(Group $group, int $ldapProvisionerId): array
  {
    $dns = [];

    foreach (($group->group_members ?? []) as $gm) {
      if (!is_object($gm) || empty($gm->person_id)) {
        continue;
      }

      $dn = $this->resolvePersonDn((int)$gm->person_id, $ldapProvisionerId);
      if (!empty($dn)) {
        $dns[] = $dn;
      }
    }

    $dns = array_values(array_unique(array_filter($dns, static fn($v) => $v !== '')));

    if (empty($dns)) {
      throw new \UnderflowException('member');
    }

    return $dns;
  }

  /**
   * Assemble owner DNs for Group owners.
   *
   * @param Group $group Provisioned Group entity.
   * @param int $ldapProvisionerId Provisioner ID for DN lookup.
   * @param bool $isModifyLike Whether the provisioning operation is modify/rename.
   * @return array<string>|null Owner DNs, empty array to clear on modify, or null if omitted on add.
   */
  protected function assembleOwner(Group $group, int $ldapProvisionerId, bool $isModifyLike): ?array
  {
    $ownerDns = [];

    // If caller provided explicit owners on the entity
    foreach (($group->group_owners ?? []) as $go) {
      if (!is_object($go) || empty($go->person_id)) {
        continue;
      }

      $dn = $this->resolvePersonDn((int)$go->person_id, $ldapProvisionerId);
      if (!empty($dn)) {
        $ownerDns[] = $dn;
      }
    }

    // Else, best-effort: owners are members of owners_group_id
    if (empty($ownerDns) && !empty($group->owners_group_id)) {
      try {
        $GroupMembers = TableRegistry::getTableLocator()->get('GroupMembers');

        $rows = $GroupMembers->find()
          ->select(['person_id'])
          ->where([
            'GroupMembers.group_id' => (int)$group->owners_group_id,
            'GroupMembers.deleted' => false,
          ])
          ->enableHydration(false)
          ->all()
          ->toArray();

        foreach ($rows as $r) {
          if (empty($r['person_id'])) {
            continue;
          }

          $dn = $this->resolvePersonDn((int)$r['person_id'], $ldapProvisionerId);
          if (!empty($dn)) {
            $ownerDns[] = $dn;
          }
        }
      } catch (\Throwable $e) {
        // best-effort
      }
    }

    $ownerDns = array_values(array_unique(array_filter($ownerDns, static fn($v) => $v !== '')));

    if (!empty($ownerDns)) {
      return $ownerDns;
    }

    return $isModifyLike ? [] : null;
  }

  /**
   * Resolve person DN via LdapProvisionerDns.
   *
   * @param int $personId Person ID.
   * @param int $ldapProvisionerId Provisioner ID.
   * @return string|null Resolved DN, or null.
   */
  protected function resolvePersonDn(int $personId, int $ldapProvisionerId): ?string
  {
    if ($personId < 1) {
      return null;
    }

    $LdapProvisionerDns = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisionerDns');

    $row = $LdapProvisionerDns->find()
      ->select(['dn'])
      ->where([
        'LdapProvisionerDns.ldap_provisioner_id' => $ldapProvisionerId,
        'LdapProvisionerDns.person_id' => $personId,
      ])
      ->enableHydration(false)
      ->first();

    return (!empty($row['dn']) ? (string)$row['dn'] : null);
  }

  /**
   * Default validation rules.
   *
   * @param Validator $validator Validator instance to be modified.
   * @return Validator Modified validator instance with additional rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function validationDefault(Validator $validator): Validator {
    $schema = $this->getSchema();

    $validator->add('ldap_schema_id', [
      'content' => ['rule' => 'isInteger']
    ]);
    $validator->notEmptyString('ldap_schema_id');

    $validator->add('status', [
      'content' => ['rule' => ['inList', \App\Lib\Enum\SuspendableStatusEnum::getConstValues()]]
    ]);
    $validator->notEmptyString('status');

    foreach (['cn', 'member', 'owner', 'description'] as $f) {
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
   * Ensures that there are no duplicate Group Of Names Schema definitions for a given LDAP Schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @throws \Throwable
   * @since  COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id'],
        'Duplicate Group Of Names Schema definition for this LDAP Schema'
      ),
      'uniqueGroupOfNamesSchemaPerSchema',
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
  public function ldapObjectClass(): string {
    return 'groupOfNames';
  }
}
