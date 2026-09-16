<?php
/**
 * COmanage Registry LdapSchema Provisioning Config Trait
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
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;

trait LdapSchemaProvisioningConfigTrait
{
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
