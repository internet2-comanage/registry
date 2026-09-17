<?php
/**
 * COmanage Registry LDAP Connector Schema Plugin Controller Trait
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

use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Response;

trait SchemaPluginControllerTrait
{
  /**
   * Callback run prior to the request render.
   *
   * Establishes the breadcrumb parent object (LdapSchema) and synchronizes status before render.
   *
   * @param EventInterface $event Cake Event.
   * @return Response|void|null
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function beforeRender(EventInterface $event)
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $ldapSchemasTable = $this->getCurrentTable()->LdapSchemas;
      $this->set('vv_bc_parent_obj', $ldapSchemasTable->get($link->value));
      $this->set('vv_bc_parent_displayfield', $ldapSchemasTable->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $ldapSchemasTable->getPrimaryKey());
    }

    $this->syncSchemaStatusForRender();

    return parent::beforeRender($event);
  }

  /**
   * Calculate the CO ID for the current request context for a schema plugin page.
   *
   * This helper resolves CO ID via:
   * SchemaPluginTable(id) -> LdapSchemas -> LdapProvisioners -> ProvisioningTargets -> co_id
   *
   * Intended for controllers like:
   * - /ldap-connector/*-schemas/edit/:id
   *
   * @return int|null CO ID if it can be determined, else null.
   * @throws \Throwable
   * @since COmanage Registry v5.3.0
   */
  public function calculateRequestedCOID(): ?int
  {
    $action = (string)$this->request->getParam('action');

    if ($action !== 'edit') {
      return null;
    }

    $passed = (array)$this->request->getParam('pass');
    $schemaPluginRowId = !empty($passed[0]) ? (int)$passed[0] : null;

    if (empty($schemaPluginRowId)) {
      return null;
    }

    // Works for any schema plugin controller because StandardPluginController provides getCurrentTable()
    $SchemaPluginTable = $this->getCurrentTable();

    try {
      $row = $SchemaPluginTable->get($schemaPluginRowId, contain: [
        'LdapSchemas' => [
          'LdapProvisioners' => [
            'ProvisioningTargets',
          ],
        ],
      ]);
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      return null;
    }

    if (!empty($row->ldap_schema)
      && !empty($row->ldap_schema->ldap_provisioner)
      && !empty($row->ldap_schema->ldap_provisioner->provisioning_target)
      && !empty($row->ldap_schema->ldap_provisioner->provisioning_target->co_id)) {
      return (int)$row->ldap_schema->ldap_provisioner->provisioning_target->co_id;
    }

    // Fallback: walk the FKs without relying on contain hydration
    if (!empty($row->ldap_schema_id)) {
      $LdapSchemas = $SchemaPluginTable->getAssociation('LdapSchemas')->getTarget();

      try {
        $ldapSchema = $LdapSchemas->get((int)$row->ldap_schema_id, contain: [
          'LdapProvisioners' => [
            'ProvisioningTargets',
          ],
        ]);
      } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
        return null;
      }

      if (!empty($ldapSchema->ldap_provisioner)
        && !empty($ldapSchema->ldap_provisioner->provisioning_target)
        && !empty($ldapSchema->ldap_provisioner->provisioning_target->co_id)) {
        return (int)$ldapSchema->ldap_provisioner->provisioning_target->co_id;
      }
    }

    return null;
  }

  /**
   * Synchronize the schema object status with parent LdapSchemas on GET before render.
   *
   * @return void
   * @since COmanage Registry v5.3.0
   */
  protected function syncSchemaStatusForRender(): void
  {
    $vv_obj = $this->viewBuilder()->getVar('vv_obj');
    if ($vv_obj instanceof \Cake\Datasource\EntityInterface) {
      if (!empty($vv_obj->ldap_schema) && isset($vv_obj->ldap_schema->status) && $this->request->is('get')) {
        $vv_obj->status = $vv_obj->ldap_schema->status;
      }
    }
  }
}
