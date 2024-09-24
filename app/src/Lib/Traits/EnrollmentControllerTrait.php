<?php
/**
 * COmanage Registry Enrollment Controller Trait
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

namespace App\Lib\Traits;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\TableRegistry;
use \App\Lib\Enum\EnrollmentActorEnum;
use \App\Model\Entity\Petition;

trait EnrollmentControllerTrait {
  protected $cache = [];

  /**
   * Determine information about the current actor.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  int    $petitionId   Petition ID (if null, no role information is retrieved)
   * @return array                Array of actor information
   */

  protected function getCurrentActor(?int $petitionId=null): array {
    // We only check the cache if we have a Petition ID, see below
    if($petitionId && !empty($this->cache['actor'])) {
      return $this->cache['actor'];
    }

    $ret = [
      'type' => 'anonymous',
      'person_id' => null,
      'identifier' => $this->RegistryAuth->getAuthenticatedUser(),
      'token_ok' => false,
      'roles' => [],
      'petition' => null
    ];

    if(!empty($ret['identifier'])) {
      // Can we map this identifier to a Person ID?

      $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

      try {
        $ret['person_id'] = $Identifiers->lookupPersonByLogin($this->getCOID(), $ret['identifier']);
      } catch(RecordNotFoundException $e) {
        $ret['person_id'] = null;
      }

      if(!empty($ret['person_id'])) {
        $ret['type'] = 'person';
      } else {
        $ret['type'] = 'identifier';
      }
    }

    if($petitionId) {
      // Pull the Petition to figure out what roles the person has

      $Petitions = TableRegistry::getTableLocator()->get('Petitions');

      $petition = $Petitions->get($petitionId);

      if($ret['type'] == 'person' && !empty($ret['person_id'])) {
        // A person can be both Petitioner and Enrollee, so check both

        if($ret['person_id'] === $petition->petitioner_person_id) {
          $ret['roles'][] = EnrollmentActorEnum::Petitioner;
        }
        
        if($ret['person_id'] === $petition->enrollee_person_id) {
          $ret['roles'][] = EnrollmentActorEnum::Enrollee;
        }
      } elseif($ret['type'] == 'identifier' && !empty($ret['identifier'])) {
        if($ret['identifier'] === $petitioner->petitioner_identifier) {
          $ret['roles'][] = EnrollmentActorEnum::Petitioner;
        }

        if($ret['identifier'] === $petitioner->enrollee_identifier) {
          $ret['roles'][] = EnrollmentActorEnum::Enrollee;
        }
      } elseif($ret['type'] == 'anonymous') {
        $ret['roles'] = $this->validateToken($petition);

        if($ret['roles'] !== false) {
          $ret['token_ok'] = true;

          // Tell the form generator (dispatch.php) to use the token
          $this->set('vv_token_ok', true);
        }
      }

      // XXX need to add checks for Approver somehow; a Petitioner can also be an Approver
      // though probably not commonly

      // Since we have the Petition entity, make it easier for other functions
      // to access it
      $ret['petition'] = $petition;
    }

    if($petitionId) {
      // If we have a Petition ID we cache the info. We don't cache without one
      // since that is how the EnrollmentFlowsControlller::start() calls us, and
      // no role data is available at that point.

      $this->cache['actor'] = $ret;
    }

    $this->llog('trace', (!empty($ret['petition']->id) ? "Petition " . $ret['petition']->id : "New Petition")
                         . " current actor: type=" . $ret['type']
                         . ", personid=" . $ret['person_id'] 
                         . ", identifier=" . $ret['identifier']
                         . ", token=" . $ret['token_ok']);

    return $ret;
  }

  /**
   * Transition to an Enrollment Flow Step. Typically this will be the next step,
   * but this also permits re-entering a flow.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  int  $petitionId Petition ID
   * @param  bool $start      True if transitioning from start
   */

  protected function transitionToStep(int $petitionId, bool $start=false) {
    $EnrollmentFlows = TableRegistry::getTableLocator()->get('EnrollmentFlows');

    $stepInfo = $EnrollmentFlows->calculateNextStep($petitionId);
    $petition = $stepInfo['petition'];
/* no need to to this, we don't cache on start()
    if($start) {
      // $actorInfo was cached before the Petition was created, so force it to reload
      unset($this->cache['actor']);
    }*/

    $actorInfo = $this->getCurrentActor($petitionId);

    // We need to compare the current actor type with the actor type configured for the
    // next step. If they are the same, we can simply redirect. If they are different,
    // we need to hand off via a notification, and then redirect the current actor to
    // a generic landing page.

    // Note we perform basically the same logic for finalize as regular steps,
    // except we need to explicitly set $nextActorType to the current actor type.
    // In particular, if there is a token we need to insert it for finalize as well.

    $nextActorType = null;

    if($stepInfo['finalize']) {
      // Authorization for finalize is the same as the last step configured to run.
      $nextActorType = $stepInfo['lastStep']->actor_type;
    } else {
      $nextActorType = $stepInfo['step']->actor_type;
    }

    if(in_array($nextActorType, $actorInfo['roles'])) {
      // The current actor is eligible to perform the next step, so simply redirect.
      // Note we will need to re-insert the token if currently in use.

      if($petition->useToken($nextActorType)) {
        $stepInfo['url']['?']['token'] = $this->requestParam('token');
      }

      return $this->redirect($stepInfo['url']);
    } else {
      // We need to hand off. We do this by creating a Notification for the recipient
      // (or recipient group) and then redirect to a landing page.

      // The target URL can be used as is if we have a person_id or identifier
      // for the appropriate role. If not, we need to append the petition token.
      // Note that we only permit a single non-authenticated email address since
      // we don't support different anonymous petitioners and enrollees.

      if($petition->useToken($nextActorType)) {
        // We only have an enrollee_email field to use since either the petitioner _is_
        // the enrollee (in which case that address is sufficient, eg: self signup),
        // or they are not the same person, in which case the petition _must_ be
        // authenticated (eg: an admin).

        $token = $EnrollmentFlows->Petitions->getToken($petitionId);

        // Just inject the token into the URL we already have
        $stepInfo['url']['?']['token'] = $token;

        // XXX send an email
      } else {
        // XXX Register a notification or send an email or whatever
        // (once notification infrastructure is available)
      }

debug("Handing off to actor type " . $nextActorType . " would send a notitication to visit "
      . \Cake\Routing\Router::url(url: $stepInfo['url'], full: true));
    }

    return $this->redirect($stepInfo['url']);
  }

  /**
   * Validate a token associated with the requested petition.
   * 
   * @since  COmanage Registry v5.0.0
   * @param  Petition $petition Petition entity
   * @return array|bool         Roles associated with the token, or false on token error
   */

  protected function validateToken(Petition $petition): array|bool {
    $reqToken = $this->requestParam('token');

    if(!empty($petition->token) && ($reqToken == $petition->token)) {
      // Token match. The roles are whichever of petitioner and enrollee
      // _don't_ have a Petition value.

      $roles = [];

      if(empty($petition->petitioner_identifier) 
          && empty($petition->petitioner_person_id)) {
        $roles[] = EnrollmentActorEnum::Petitioner;
      }

      if(empty($petition->enrollee_identifier) 
          && empty($petition->enrollee_person_id)) {
        $roles[] = EnrollmentActorEnum::Enrollee;
      }

      return $roles;
    }

    return false;
  }
}