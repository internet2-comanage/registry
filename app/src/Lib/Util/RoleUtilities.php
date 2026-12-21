<?php
/**
 * COmanage Registry Role Utilities
 * 
 * While this is initially for email delivery, ultimately it could be useful for
 * (eg) SMS or other transports.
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Lib\Util;

use Cake\ORM\TableRegistry;
use App\Lib\Enum\TemplateableStatusEnum;

class RoleUtilities {
  /**
   * Determine if the specified Person is a CO Administrator for their CO.
   * 
   * @since  COmanage Registry v5.4.0
   * @param  int  $personId   Person ID
   * @return bool             true if $personId is a CO Administrator, false otherwise
   * @throws Cake\Datasource\Exception\RecordNotFoundException
   */

  public static function isCoAdmin(int $personId): bool {
    // A Person is a CO Administrator if they are in the "CO:admins" Group for the CO.
    // Both the Person and the CO must be Active.

    $People = TableRegistry::getTableLocator()->get('People');

    $person = $People->get($personId, contain: ['Cos']);

    if($person->isActive() && $person->co->status == TemplateableStatusEnum::Active) {
      // Find the Admin Group for the CO and see if the Person is a Member

      $adminGroup = $People->Cos->Groups->find(
        type: 'adminGroup',
        co_id: $person->co_id
      )->firstOrFail();

      return $People->Cos->Groups->GroupMembers->isMember(
        groupId: $adminGroup->id,
        personId: $person->id
      );
    }

    return false;
  }

  /**
   * Determine if the specified Person is a CO Administrator for their CO,
   * or a COU Administrator for any COU in their CO.
   * 
   * @since  COmanage Registry v5.4.0
   * @param  int  $personId   Person ID
   * @return bool             true if $personId is a CO or COU Administrator, false otherwise
   * @throws Cake\Datasource\Exception\RecordNotFoundException
   */

  public static function isCoOrCouAdmin(int $personId): bool {
    // The logic here is similar to the logic in RegistryAuthComponent.

    // First check if the current user is a CO Admin. We have to check the Person and CO status,
    // so we just use the same logic rather than call isCoAdmin (which might return an ambiugous false).

    // A Person is a CO Administrator if they are in the "CO:admins" Group for the CO.
    // Both the Person and the CO must be Active.

    $People = TableRegistry::getTableLocator()->get('People');

    $person = $People->get($personId, contain: ['Cos']);

    if($person->isActive() && $person->co->status == TemplateableStatusEnum::Active) {
      // Find the Admin Group ID for the CO and see if the Person is a Member

      $gid = $People->Cos->Groups->getAdminGroupId($person->co_id);

      if($People->Cos->Groups->GroupMembers->isMember(groupId: $gid, personId: $person->id)) {
        return true;
      }

      // If not, pull the set of COUs within the CO (order and hierarchy doesn't matter
      // since we're going to loop through all of them) and then see if the current
      // user is a member of the Admin Group for any of them.

      $CousTable = TableRegistry::getTableLocator()->get('Cous');

      $cous = $CousTable->find()->where(['co_id' => $person->co_id])->all();

      foreach($cous as $cou) {
        // Find the Admin Group ID for this COU. This will throw an Exception if
        // the Admin Group isn't found, but there should always be an Admin Group.
        $gid = $People->Cos->Groups->getAdminGroupId(coId: $person->co_id, couId: $cou->id);

        // See if this Person is a member of this Admin Group
        if($People->Cos->Groups->GroupMembers->isMember(groupId: $gid, personId: $person->id)) {
          return true;
        }
      }
    }

    return false;
  }

  /**
   * Determine if the specified Person is a Member of the specified Group.
   * This is a convenience function for code that needs the other calls and
   * so is already working with RoleUtilities.
   * 
   * @since  COmanage Registry v5.4.0
   * @param  int  $personId   Person ID
   * @param  int  $groupId    Group ID
   * @return bool             true if $personId is a Member of the specified Group, false otherwise
   */

  public static function isGroupMember(int $personId, int $groupId): bool {
    // We don't need to check if $personId is in the same CO as $groupId because it shouldn't be possible
    // to add a Person to a Group in a CO they're not in.

    $GroupMembers = TableRegistry::getTableLocator()->get('GroupMembers');

    return $GroupMembers->isMember(groupId: $groupId, personId: $personId);
  }
}