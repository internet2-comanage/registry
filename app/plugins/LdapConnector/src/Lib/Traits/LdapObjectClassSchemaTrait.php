<?php
/**
 * COmanage Registry LdapConnector Schema ObjectClass Schema Trait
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

namespace LdapConnector\Lib\Traits;

use App\Lib\Enum\SuspendableStatusEnum;
use App\Model\Entity\ProvisioningTarget;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\TableRegistry;

trait LdapObjectClassSchemaTrait
{
  /**
   * Return the LDAP objectclass key (eg: 'person', 'eduPerson', 'voPerson').
   *
   * @return string LDAP objectclass key
   * @throws \LogicException If the implementing class returns an empty string (implementation error)
   * @since  COmanage Registry v5.3.0
   */
  abstract public function ldapObjectClass(): string;

  /**
   * Generates a display field for the given schema entity.
   *
   * @param EntityInterface $entity The entity being processed.
   * @return string|null The generated display field, or null if unavailable.
   * @since COmanage Registry v5.3.0
   */
  public function generateDisplayField(EntityInterface $entity): ?string
  {
    if (!empty($entity->ldap_schema) && !empty($entity->ldap_schema->description)) {
      return (string)$entity->ldap_schema->description;
    }

    if (!empty($entity->ldap_schema_id)) {
      try {
        $LdapSchemas = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemas');
        $schema = $LdapSchemas->get((int)$entity->ldap_schema_id);
        if (!empty($schema->description)) {
          return (string)$schema->description;
        }
      } catch (\Throwable $e) {
        // Fallback to null
      }
    }

    return null;
  }

  /**
   * Build application integrity rules.
   *
   * Ensures that there are no duplicate schema definitions for a given LDAP Schema.
   *
   * @param RulesChecker $rules Rules checker to be modified.
   * @return RulesChecker Modified rules checker with additional integrity rules.
   * @since COmanage Registry v5.3.0
   */
  public function buildRules(RulesChecker $rules): RulesChecker
  {
    $rules->add(
      $rules->isUnique(
        ['ldap_schema_id'],
        'Duplicate schema definition for this LDAP Schema'
      ),
      'uniqueSchemaPerLdapSchema',
      ['errorField' => 'ldap_schema_id']
    );

    return $rules;
  }

  /**
   * Ensure 'objectClass' includes this schema's objectclass when this schema emitted attributes.
   *
   * This helper is intended to be called at the end of assemblePluginAttributes() implementations.
   * It mutates the provided $ret array by reference.
   *
   * @param array<string,mixed> $ret Assembled attributes (mutated in-place)
   * @return void
   * @throws \LogicException|\Throwable If ldapObjectClass() returns an empty string
   * @since COmanage Registry v5.3.0
   */
  protected function ensureSchemaObjectClass(array &$ret): void
  {
    if (empty($ret)) {
      return;
    }

    $oc = $this->ldapObjectClass();
    if ($oc === '') {
      throw new \LogicException('ldapObjectClass() must not return an empty string');
    }

    if (!array_key_exists('objectClass', $ret)) {
      $ret['objectClass'] = [$oc];
      return;
    }

    if (is_array($ret['objectClass'])) {
      $ret['objectClass'] = array_values(array_unique(array_merge($ret['objectClass'], [$oc])));
      return;
    }

    $ret['objectClass'] = array_values(array_unique([(string)$ret['objectClass'], $oc]));
  }

  /**
   * Whether this schema plugin can contribute attributes when provisioning People.
   *
   * Default is true for backward compatibility; override in schema tables that
   * only apply to Groups.
   *
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  public function supportsPeople(): bool
  {
    return true;
  }

  /**
   * Whether this schema plugin can contribute attributes when provisioning Groups.
   *
   * Default is true for backward compatibility; override in schema tables that
   * only apply to People.
   *
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  public function supportsGroups(): bool
  {
    return false;
  }

  /**
   * Convenience wrapper to check support by provisioned class name.
   *
   * @param string $className Expected 'People' or 'Groups'
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  public function supportsProvisioningClass(string $className): bool
  {
    return match ($className) {
      'People' => $this->supportsPeople(),
      'Groups' => $this->supportsGroups(),
      default  => false,
    };
  }

  /**
   * Safe helper to resolve a default Type ID for a given CO and type attribute.
   *
   * @param int|null $coId CO ID
   * @param string $attribute Attribute in Models.attribute form (eg: Names.type)
   * @param string $value Type value (eg: official)
   * @return int|null Resolved type ID, or null if not found
   * @since COmanage Registry v5.3.0
   */
  public function resolveDefaultTypeId(?int $coId, string $attribute, string $value): ?int
  {
    if (empty($coId)) {
      return null;
    }

    try {
      $Types = TableRegistry::getTableLocator()->get('Types');
      return $Types->getTypeId($coId, $attribute, $value);
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * After saving a schema plugin entity, synchronize its status with the parent LdapSchemas record.
   *
   * @param EventInterface $event Event
   * @param EntityInterface $entity Entity
   * @param ArrayObject $options Save options
   * @return bool
   * @since COmanage Registry v5.3.0
   */
  public function localAfterSave(
    EventInterface $event,
    EntityInterface $entity,
    ArrayObject $options
  ): bool {
    if (!empty($entity->ldap_schema_id) && isset($entity->status)) {
      $ldapSchemasTable = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemas');
      $ldapSchemasTable->updateAll(
        ['status' => $entity->status],
        ['id' => $entity->ldap_schema_id]
      );
    }

    return true;
  }

  /**
   * Resolve the active schema record for a schema plugin model and provisioning target.
   *
   * @param ProvisioningTarget $provisioningTarget
   * @param string|null $schemaPluginModel Eg "LdapConnector.EduMemberSchemas" (defaults to current table's registry alias)
   * @return EntityInterface|null
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveSchemaRecordForProvisioningTarget(
    ProvisioningTarget $provisioningTarget,
    ?string $schemaPluginModel = null
  ): ?EntityInterface {
    $ldapProvisionerId = $this->resolveLdapProvisionerIdForProvisioningTarget($provisioningTarget);
    if (empty($ldapProvisionerId)) {
      return null;
    }

    if ($schemaPluginModel === null) {
      $schemaPluginModel = $this->getRegistryAlias();
    }

    $ldapSchemaId = $this->resolveActiveLdapSchemaId(
      ldapProvisionerId: $ldapProvisionerId,
      schemaPluginModel: $schemaPluginModel
    );

    if (empty($ldapSchemaId)) {
      return null;
    }

    $record = $this->find()
      ->where([
        $this->aliasField('ldap_schema_id') => $ldapSchemaId,
      ])
      ->first();

    if (empty($record)) {
      return null;
    }

    if (isset($record->status) && $record->status !== SuspendableStatusEnum::Active) {
      return null;
    }

    return $record;
  }

  /**
   * Resolve ldap_provisioners.id for the given ProvisioningTarget.
   *
   * @param ProvisioningTarget $provisioningTarget Provisioning target entity
   * @return int|null LdapProvisioners.id or null if not found / invalid
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveLdapProvisionerIdForProvisioningTarget(
    ProvisioningTarget $provisioningTarget
  ): ?int {
    $provisioningTargetId = (int)($provisioningTarget->id ?? 0);
    if ($provisioningTargetId < 1) {
      return null;
    }

    $LdapProvisioners = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisioners');

    $ldapProvisioner = $LdapProvisioners->find()
      ->select(['id'])
      ->where(['LdapProvisioners.provisioning_target_id' => $provisioningTargetId])
      ->orderBy(['LdapProvisioners.id' => 'ASC'])
      ->first();

    if (empty($ldapProvisioner) || empty($ldapProvisioner->id)) {
      return null;
    }

    return (int)$ldapProvisioner->id;
  }

  /**
   * Resolve the active ldap_schemas.id for a given ldap_provisioner_id and schema plugin model.
   *
   * @param int $ldapProvisionerId LdapProvisioners.id
   * @param string $schemaPluginModel Eg "LdapConnector.EduMemberSchemas"
   * @return int|null LdapSchemas.id or null if no active row exists
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveActiveLdapSchemaId(int $ldapProvisionerId, string $schemaPluginModel): ?int
  {
    if ($ldapProvisionerId < 1 || $schemaPluginModel === '') {
      return null;
    }

    $LdapSchemas = TableRegistry::getTableLocator()->get('LdapConnector.LdapSchemas');

    $schema = $LdapSchemas->find()
      ->select(['id'])
      ->where([
        'LdapSchemas.ldap_provisioner_id' => $ldapProvisionerId,
        'LdapSchemas.plugin'             => $schemaPluginModel,
        'LdapSchemas.status'             => SuspendableStatusEnum::Active,
      ])
      ->orderBy(['LdapSchemas.id' => 'ASC'])
      ->first();

    if (empty($schema) || empty($schema->id)) {
      return null;
    }

    return (int)$schema->id;
  }

  /**
   * Determine if "attribute options" are enabled.
   *
   * @param ProvisioningTarget $provisioningTarget
   * @return bool
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  protected function attributeOptionsEnabled(ProvisioningTarget $provisioningTarget): bool
  {
    if (!empty($provisioningTarget->ldap_provisioner) && is_object($provisioningTarget->ldap_provisioner)) {
      return !empty($provisioningTarget->ldap_provisioner->attr_opts);
    }

    $ldapProvisionerId = $this->resolveLdapProvisionerIdForProvisioningTarget($provisioningTarget);
    if (!empty($ldapProvisionerId)) {
      $LdapProvisioners = TableRegistry::getTableLocator()->get('LdapConnector.LdapProvisioners');
      $row = $LdapProvisioners->find()
        ->select(['attr_opts'])
        ->where(['LdapProvisioners.id' => $ldapProvisionerId])
        ->first();
      return !empty($row->attr_opts);
    }

    return false;
  }
}
