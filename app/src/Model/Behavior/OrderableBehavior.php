<?php
/**
 * COmanage Registry Orderable Behavior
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
 * @package       registry
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Model\Behavior;

use Cake\Event\Event;
use Cake\Log\Log;
use Cake\ORM\Behavior;
use ArrayObject;

class OrderableBehavior extends Behavior 
{
  /**
   * If ordr is empty, determine the current maximum ordr value and add 1 to it.
   *
   * @since  COmanage Registry v5.0.0
   * @param  Event       $event   beforeMarshal event
   * @param  ArrayObject $data    Entity data
   * @param  ArrayObject $options Callback options
   */
  
  public function beforeMarshal(Event $event, ArrayObject $data, ArrayObject $options) {
    if(empty($data['ordr'])) {
      // Get the current max value

      $Table = $event->getSubject();

      $query = $Table->find();

      if($Table->requiresCO()) {
        // We constrain our search by primary key, so ordr will be consecutive within the
        // same configuration (eg provisioning_targets within a CO). Note tables can have
        // multiple primary links (though this is more for MVEAs than configuration objects)
        // though only one should be populated.

        $primaryLink = null;

        $primaryLinks = $Table->getPrimaryLinks();

        foreach($primaryLinks as $p) {
          if(!empty($data[$p])) {
            $primaryLink = $p;
            break;
          }
        }

        if(!$primaryLink) {
          throw new \RuntimeException("No primary link found in OrderableBehavior::beforeMarshal for " . $Table->getTable());
        }

        $query = $query->where([$primaryLink => $data[$p]]);
      }

      $query->select(['maxorder' => $query->func()->max('ordr', ['ordr'])]);
      
      $row = $query->first();

      if(!empty($row->maxorder)) {
        $data['ordr'] = $row->maxorder+1;
      } else {
        $data['ordr'] = 1;
      }
    }
  }

  /**
   * Reorder records - used with drag-and-drop and move-up/move-down actions.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string|null $parentFk     Parent foreign key, or null if the table has no primary links
   * @param  int|null    $parentId     Parent record ID, or null if the table has no primary links
   * @param  array       $ids          Record IDs in the desired ascending order
   * @return array                     IDs of records whose order changed
   * @throws \InvalidArgumentException If the parent is invalid or $ids doesn't match the current records
   * @throws \RuntimeException         If a record is read only or the result would have duplicate ordr values
   */

  public function reorder(?string $parentFk, ?int $parentId, array $ids): array {
    $Table = $this->table();
    $primaryLinks = method_exists($Table, 'getPrimaryLinks') ? $Table->getPrimaryLinks() : [];

    if(empty($primaryLinks)) {
      // The model has no parent (e.g. platform-level configuration), so the scope is the whole table
      $conditions = [];
      $scope = $Table->getTable();
    } elseif($parentFk && in_array($parentFk, $primaryLinks, true) && $parentId > 0) {
      // Scope is the parent, and the $parentFk is one of the primary link columns
      $conditions = [$parentFk => $parentId];
      $scope = "$parentFk=$parentId";
    } else {
      throw new \InvalidArgumentException(__d('error', 'reorder.parent', ["$parentFk=$parentId", $Table->getTable()]));
    }

    // Convert the ids to integers for easier comparison.
    $ids = array_map('intval', $ids);

    $entities = $Table->find()
      ->where($conditions)
      ->all()
      ->indexBy('id')
      ->toArray();

    // The submitted IDs must be exactly the current records in scope,
    // otherwise the requesting page is stale or the request was tampered with.
    $existing = array_keys($entities);
    $submitted = $ids;
    sort($existing);
    sort($submitted);

    if(empty($ids) || $existing !== $submitted) {
      throw new \InvalidArgumentException(__d('error', 'reorder.mismatch', [$scope]));
    }

    // Work out which records actually change, and make sure none are read only.
    $changes = [];

    foreach($ids as $i => $id) {
      $newOrdr = $i + 1;

      if((int)$entities[$id]->ordr !== $newOrdr) {
        if(method_exists($entities[$id], 'isReadOnly') && $entities[$id]->isReadOnly()) {
          throw new \RuntimeException(__d('error', 'edit.readonly'));
        }

        $changes[$id] = $newOrdr;
      }
    }

    if(empty($changes)) {
      return [];
    }

    // Save all changes or none
    $Table->getConnection()->transactional(function() use ($Table, $entities, $changes) {
      foreach($changes as $id => $newOrdr) {
        $entities[$id]->ordr = $newOrdr;
        // Skip application rules: rows are renumbered one at a time, so a table that requires
        // unique ordr values (e.g. EnrollmentFlowSteps) would fail partway through when the
        // ordr values collide and the rules are enforced. Only ordr is changing, so this should be safe.
        $Table->saveOrFail($entities[$id], ['checkRules' => false]);
      }
    });

    return array_keys($changes);
  }
}