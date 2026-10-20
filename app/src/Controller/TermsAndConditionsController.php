<?php
/**
 * COmanage Registry Terms and Conditions Controller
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
 * @since         COmanage Registry v5.2.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Controller;

// XXX not doing anything with Log yet
use App\Lib\Util\StringUtilities;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use \App\Lib\Enum\ProvisioningContextEnum;
use \App\Lib\Enum\TAndCAgreementModeEnum;
use \App\Lib\Enum\TAndCStatusEnum;

class TermsAndConditionsController extends StandardController {
  public array $paginate = [
    'order' => [
      'TermsAndConditions.ordr' => 'asc'
    ]
  ];

  /**
   * Perform Controller initialization.
   *
   * @since  COmanage Registry v5.3.0
   */

  public function initialize(): void {
    parent::initialize();

    // Configure breadcrumb rendering
    $this->Breadcrumb->skipConfig(['/^\/terms-and-conditions\/status/']);
    $this->Breadcrumb->skipParents(['/^\/terms-and-conditions\/status/']);

    $this->Breadcrumb->configureQueryPrimaryLinks([
      'status' => ['person_id']
    ]);
  }

  /**
   * Record an Agreement.
   * 
   * @since  COmanage Registry v5.3.0
   * @param  string  $id Terms and Conditions ID
   */

  public function agree(string ...$ids) {
    $personId = $this->RegistryAuth->getPersonID($this->getCOID());

    foreach($ids as $id) {
      try {
        $agreement = $this->TermsAndConditions->TAndCAgreements->record(
          termsAndConditionsId: (int)$id,
          personId: $personId,
          actorPersonId: $personId,
          identifier: $this->getRequest()->getSession()->read('Auth.external.user')
        );

        // Set the flash message
        $TAndCs = TableRegistry::getTableLocator()->get('TermsAndConditions');
        $tandc = $TAndCs->get($agreement->terms_and_conditions_id);
        $this->Flash->success(__d('result', 'TermsAndConditions.agreed', [$tandc->description]));

        // Request provisioning on success

        $this->llog('trace', "Requesting provisioning after T&C Agreement for Person " . $personId);

        $People = TableRegistry::getTableLocator()->get('People');

        $People->requestProvisioning(
          id: (int)$personId,
          context: ProvisioningContextEnum::Automatic
        );
        
      } catch(\Exception $e) {
        $this->Flash->error($e->getMessage());
        return $this->generateRedirect(null);
      }
    }
    
    return $this->redirect(['controller' => 'Dashboards','action' => 'dashboard', '?' => ['co_id' => $this->getCOID()]]);
  }

  /**
   * Callback run prior to the request render.
   *
   * @since  COmanage Registry v5.1.0
   * @param  EventInterface $event Cake Event
   * @return \Cake\Http\Response   HTTP Response
   */

  public function beforeRender(\Cake\Event\EventInterface $event) {
    $this->set('vv_base_url', \Cake\Routing\Router::url(
      url: StringUtilities::pagesUrl($this->getCOID(), ""),
      full: true
    ));

    return parent::beforeRender($event);
  }


  /**
   * Proxy an Agreement on behalf of a Person.
   * 
   * @since  COmanage Registry v5.2.0
   * @param  string  $id Terms and Conditions ID
   */

  public function proxy(string $id) {
    $personId = $this->request->getQuery('person_id');

    try {
      $this->TermsAndConditions->TAndCAgreements->record(
        termsAndConditionsId: (int)$id,
        personId: (int)$personId,
        actorPersonId: $this->RegistryAuth->getPersonID($this->getCOID()),
        identifier: $this->getRequest()->getSession()->read('Auth.external.user')
      );

      // Request provisioning on success

      $this->llog('trace', "Requesting provisioning after T&C Agreement for Person " . $personId);

      $People = TableRegistry::getTableLocator()->get('People');

      $People->requestProvisioning(
        id: (int)$personId,
        context: ProvisioningContextEnum::Automatic
      );
    }
    catch(\Exception $e) {
      $this->Flash->error($e->getMessage());
      return $this->generateRedirect(null);
    }

    $this->Flash->success(__d('result', 'TermsAndConditions.recorded'));
    return $this->redirect(['action' => 'status', '?' => ['person_id' => $personId]]);
  }

  /**
   * Generate a review index.
   * 
   * @since  COmanage Registry v5.2.0
   */

  public function review() {
    // We get the current user from RegistryAuthComponent and then pass their T&C status to the view.
    $personId = $this->RegistryAuth->getPersonID($this->getCOID());

    if(empty($personId)) {
      // We shouldn't actually get here without person_id set since getPrimaryLink()
      // will (eventually) require it.
      throw new \InvalidArgumentException(__d('error', 'notprov', 'person_id'));
    }
    
    // Get the T&C status(es)
    $statuses = $this->TermsAndConditions->status((int)$personId);

    if($this->request->is('post')) {
      $reqData = $this->getRequest()->getData();
      $ids = [];
      $pendingTandCs = [];

      // Get the TandC ids sent in the request. Note that we will get ALL checked T&Cs
      // regardless of whether they needed to be renewed at this time or not.
      foreach($reqData as $key => $value) {
        // The TC ids are used for both Enrollment Flows and CO-level agreements. 
        // They are prefixed with "tc", e.g. tc64.
        if(preg_match('/^tc(\d+)$/', (string)$key, $m) && $value === '1') {
          $ids[] = $m[1];
        }
      }

      // Get just the TandCs to which the person still needs to agree.
      foreach($statuses as $s) {
        if($s['status'] !== TAndCStatusEnum::Agreed) {
          $pendingTandCs[] = (string)$s['tandc']['id'];
        }
      }

      // We only want to send T&Cs pending agreement to the agree() method, so
      // filter the arrays to just those needing renewal.
      $ids = array_values(array_intersect($ids, $pendingTandCs));
      
      if(!empty($ids)) {
        $this->agree(...$ids);
      } else {
        // We should not get here.
        $this->Flash->error(__d('error', 'TermsAndConditions.agreement.failed'));
      }
    }
    
    $this->set('vv_tandc_statuses', $statuses);
    $this->set('vv_person_id', (int)$personId);
    
    // The default mode for CO and platform wide T&Cs is "Explicit Consent" ('EC').
    $this->set('vv_tandc_mode', TAndCAgreementModeEnum::ExplicitConsent);
    
    $this->set('vv_title', __d('controller', 'TermsAndConditions', 99));
  }

  /**
   * Revoke a T&C Agreement.
   * 
   * @since  COmanage Registry v5.2.0
   * @param  string  $id Terms and Conditions ID
   */

  public function revoke(string $id) {
    // While this could be implemented in TAndCAgreement controller, we'll
    // keep it here for consistency with other functions. Note that ID is
    // the T&C ID, not the Agreement ID. Because there could be multiple
    // Agreements (eg: expired) we'll revoke (delete) ALL TAndCAgreements
    // for $id for the specified Person.

    $personId = $this->request->getQuery('person_id');

    try {
      $count = $this->TermsAndConditions->TAndCAgreements->revoke(
        termsAndConditionsId: (int)$id,
        personId: (int)$personId,
        actorPersonId: $this->RegistryAuth->getPersonID($this->getCOID())
      );

      if($count > 0) {
        // Request provisioning on success

        $this->llog('trace', "Requesting provisioning after T&C Agreement revoked for Person " . $personId);

        $People = TableRegistry::getTableLocator()->get('People');

        $People->requestProvisioning(
          id: (int)$personId,
          context: ProvisioningContextEnum::Automatic
        );

        $this->Flash->success(__d('result', 'TermsAndConditions.revoked'));
      } else {
        // This is effectively an error since the revoke action shouldn't have
        // been available if there are no T&C Agreements to revoke

        $this->Flash->error(__d('error', 'TermsAndConditions.revoke.none'));
      }

      return $this->redirect(['action' => 'status', '?' => ['person_id' => $personId]]);
    }
    catch(\Exception $e) {
      $this->Flash->error($e->getMessage());
      return $this->generateRedirect(null);
    }
  }

  /**
   * Generate a status index.
   *
   * @since  COmanage Registry v5.2.0
   */

  public function status() {
    $personId = $this->request->getQuery('person_id');

    if(empty($personId)) {
      // We shouldn't actually get here without person_id set since getPrimaryLink()
      // will (eventually) require it.
      throw new \InvalidArgumentException(__d('error', 'notprov', 'person_id'));
    }

    $this->set('vv_tandc_statuses', $this->TermsAndConditions->status((int)$personId));
    $this->set('vv_person_id', (int)$personId);
    
    $this->set('vv_title', __d('controller', 'TermsAndConditions', 99));
  }
}