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

use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;

trait LdapObjectClassSchemaTrait
{
  /**
   * Return the LDAP objectclass key used in ldap_schema_attributes.objectclass.
   *
   * Implementations should return the literal objectclass string stored in
   * `ldap_schema_attributes.objectclass` (eg: 'person', 'eduPerson', 'voPerson').
   *
   * @return string LDAP objectclass key
   * @throws \LogicException If the implementing class returns an empty string (implementation error)
   * @since  COmanage Registry v5.3.0
   */
  abstract public function ldapObjectClass(): string;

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
   * Build a contain() clause that loads LdapSchemas and filters its LdapSchemaAttributes
   * to only the objectclass owned by the implementing schema table.
   *
   * This is intended for use with QueryModificationTrait's setViewContains(),
   * setEditContains(), etc.
   *
   * Example return value:
   * [
   *   'LdapSchemas' => [
   *     'LdapSchemaAttributes' => function($q) { ... }
   *   ]
   * ]
   *
   * @param string $alias Association alias for the attributes relation (default: 'LdapSchemaAttributes')
   * @return array Contain clause suitable for Cake ORM Query::contain()
   * @throws \LogicException If ldapObjectClass() returns an empty string
   * @since  COmanage Registry v5.3.0
   */
  public function ldapSchemaAttributesContain(string $alias = 'LdapSchemaAttributes'): array
  {
    $oc = $this->ldapObjectClass();

    return [
      'LdapSchemas' => [
        $alias => function ($q) use ($oc, $alias) {
          return $q->where(["{$alias}.objectclass" => $oc])
            ->orderBy(["{$alias}.ordr" => 'ASC', "{$alias}.attribute" => 'ASC']);
        }
      ]
    ];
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
}
