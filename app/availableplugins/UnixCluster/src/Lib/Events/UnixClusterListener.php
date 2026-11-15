<?php
/**
 * COmanage Registry Unix Cluster Event Listener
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace UnixCluster\Lib\Events;

use App\Lib\Enum\SuspendableStatusEnum;
use ArrayObject;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\ORM\TableRegistry;

/**
 * Keep Unix Cluster Accounts and Groups in sync with their People. After a Person
 * Identifier or Primary Name is saved, Accounts that track CO Person attributes
 * are updated. When a Person's status changes, their Unix Cluster Groups are
 * reprovisioned so memberUid reflects their eligibility.
 */
class UnixClusterListener implements EventListenerInterface {
  /**
   * Define our listener(s).
   *
   * @since  COmanage Registry v5.4.0
   * @return array Array of events and associated function names
   */

  public function implementedEvents(): array {
    return [
      'Model.afterSave' => 'syncAccounts'
    ];
  }

  /**
   * Update a Person's Unix Cluster Accounts after an Identifier or Primary Name
   * is saved, and reprovision Unix Cluster Groups after a Person status change.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface  $event   Model.afterSave event
   * @param  EntityInterface $entity  Saved entity
   * @param  ArrayObject     $options Save options
   */

  public function syncAccounts(EventInterface $event, EntityInterface $entity, ArrayObject $options): void {
    // ChangelogBehavior saves the archive copy with archive=false
    if(isset($options['archive']) && $options['archive'] === false) {
      return;
    }

    $source = $event->getSubject()->getRegistryAlias();

    if($source == 'People') {
      if(empty($entity->id) || !$entity->isDirty('status')) {
        return;
      }

      $Accounts = TableRegistry::getTableLocator()->get('UnixCluster.UnixClusterAccounts');
      $unixClusterIds = $Accounts->find()
                                 ->select(['unix_cluster_id'])
                                 ->where(['person_id' => $entity->id])
                                 ->all()
                                 ->extract('unix_cluster_id')
                                 ->toList();

      if(empty($unixClusterIds)) {
        return;
      }

      $UnixClusterGroups = TableRegistry::getTableLocator()->get('UnixCluster.UnixClusterGroups');

      foreach(array_unique($unixClusterIds) as $unixClusterId) {
        $UnixClusterGroups->requestMemberGroupsProvisioning((int)$unixClusterId, (int)$entity->id);
      }

      return;
    }

    if(!in_array($source, ['Identifiers', 'Names'], true)) {
      return;
    }

    // Only current, active attributes of a Person are tracked (not those of an
    // External Identity or Group, and not archive copies or deleted records)
    $parentFk = ($source == 'Identifiers') ? 'identifier_id' : 'name_id';

    if(empty($entity->person_id)
       || !empty($entity->deleted)
       || !empty($entity->$parentFk)) {
      return;
    }

    if($source == 'Names' && !$entity->primary_name) {
      return;
    }

    if($source == 'Identifiers' && $entity->status != SuspendableStatusEnum::Active) {
      return;
    }

    TableRegistry::getTableLocator()
                 ->get('UnixCluster.UnixClusterAccounts')
                 ->syncFromPerson($source, $entity);
  }
}
