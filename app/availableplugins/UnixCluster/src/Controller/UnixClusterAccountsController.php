<?php
/**
 * COmanage Registry Unix Cluster Accounts Controller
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

namespace UnixCluster\Controller;

use App\Controller\StandardPluginController;
use App\Lib\Enum\ProvisioningContextEnum;
use App\Model\Entity\Person;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use UnixCluster\Model\Entity\UnixCluster;

class UnixClusterAccountsController extends StandardPluginController {
  protected array $paginate = [
    'order' => [
      'UnixClusterAccounts.username' => 'asc'
    ]
  ];

  // The Person of an Account being deleted, since StandardController::delete()
  // does not pass the deleted entity to calculateRedirectTarget()
  protected ?int $redirectPersonId = null;

  /**
   * Callback run prior to the request action.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event Cake Event
   * @return Response|void|null
   */

  public function beforeFilter(EventInterface $event) {
    $action = $this->request->getParam('action');

    if($action == 'add'
       && $this->request->is('get')
       && empty($this->request->getQuery('person_id'))) {
      // Accounts belong to a Person, so they are added from the Person's Accounts
      // (as linked from the Cluster Status page)
      $this->Flash->error(__d('unix_cluster', 'error.UnixClusterAccounts.person_id.required'));

      return $this->redirect([
        'action' => 'index',
        '?'      => ['unix_cluster_id' => $this->request->getQuery('unix_cluster_id')]
      ]);
    }

    if($action == 'delete' || $action == 'deleteWithGroup') {
      $id = $this->request->getParam('pass')[0] ?? null;

      if(!empty($id)) {
        $account = $this->UnixClusterAccounts->find()
                                             ->where(['UnixClusterAccounts.id' => (int)$id])
                                             ->first();

        $this->redirectPersonId = !empty($account->person_id) ? (int)$account->person_id : null;
      }
    }

    return parent::beforeFilter($event);
  }

  /**
   * Callback run prior to the request render.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event Cake Event
   * @return Response|void|null
   */

  public function beforeRender(EventInterface $event) {
    $link = $this->getPrimaryLink(true);

    if(!empty($link->value)) {
      $unixClusterId = (int)$link->value;

      // The parent Unix Cluster (configuration) provides the supertitle and breadcrumb.
      // It also carries the configured Types, which are needed to show where each
      // Account attribute is derived from.
      $unixCluster = $this->UnixClusterAccounts->UnixClusters->get(
        $unixClusterId,
        contain: ['Clusters', 'UsernameTypes', 'UidTypes', 'GidTypes']
      );

      $this->set('vv_bc_parent_obj', $unixCluster);
      $this->set('vv_bc_parent_displayfield', $this->UnixClusterAccounts->UnixClusters->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->UnixClusterAccounts->UnixClusters->getPrimaryKey());

      $this->set('vv_unix_cluster', $unixCluster);

      // Only Groups mapped to this Unix Cluster may be an Account's Primary Group
      $this->set('unixClusterGroups', $this->UnixClusterAccounts->UnixClusters->UnixClusterGroups->mappedGroupList($unixClusterId));

      $action = $this->request->getParam('action');
      $personId = null;

      if($action == 'add') {
        $personId = $this->request->getQuery('person_id') ?? $this->request->getData('person_id');
      } elseif($action == 'index') {
        $personId = $this->request->getQuery('person_id');
      } else {
        $personId = $this->viewBuilder()->getVar('vv_obj')?->person_id;
      }

      if(in_array($action, ['edit', 'view'], true)) {
        // Offer to delete the personal Group together with the Account, where permitted
        $obj = $this->viewBuilder()->getVar('vv_obj');

        if(!empty($obj->id)) {
          $groupId = $this->UnixClusterAccounts->deletablePersonalGroupId($obj);

          if($groupId !== null) {
            $this->set('vv_personal_group', $this->UnixClusterAccounts->UnixClusterGroups->Groups->get($groupId));
          }
        }
      }

      $person = !empty($personId) ? $this->lookupPerson($unixCluster, (int)$personId) : null;

      if(!empty($person)) {
        $selectedPerson = [
          'id'   => $person->id,
          'name' => $person->primary_name->full_name ?? (string)$person->id
        ];

        $this->set('vv_selected_person', $selectedPerson);

        if($action == 'index') {
          $this->set('vv_title', __d('unix_cluster', 'information.UnixClusterAccounts.title.person', [$selectedPerson['name']]));
        }
      }
    }

    return parent::beforeRender($event);
  }

  /**
   * Calculate the redirect target after an Account is saved or deleted, which
   * is the Unix Cluster's Accounts for the same Person.
   *
   * @since  COmanage Registry v5.4.0
   * @param  object|null $entity Account that was saved, or null after a delete
   * @return array               Redirect
   */

  public function calculateRedirectTarget($entity): array {
    $query = [
      'unix_cluster_id' => $entity->unix_cluster_id ?? $this->getPrimaryLink(true)->value
    ];

    $personId = $entity->person_id ?? $this->redirectPersonId;

    if(!empty($personId)) {
      $query['person_id'] = $personId;
    }

    return [
      'plugin'     => 'UnixCluster',
      'controller' => 'UnixClusterAccounts',
      'action'     => 'index',
      '?'          => $query
    ];
  }

  /**
   * Delete an Account together with its personal Group. The Group is deleted via
   * GroupsTable, so its Unix Cluster Group mapping is removed as well. Only a
   * Group that UnixClusterAccountsTable::deletablePersonalGroupId() permits is
   * deleted, a manually mapped or shared Group never is.
   *
   * TODO: Once PR-475 (CO-3032) is merged, the LDAP entry of the deleted Group is
   *       removed even though its DN mapping was already soft deleted by the cascade,
   *       and provisioning the deleted Group also reprovisions its former members.
   *       Check then whether the explicit Person provisioning below (via the Account)
   *       is still needed, since the Person would otherwise be provisioned twice.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $id Unix Cluster Account ID
   * @return Response   Redirect
   */

  public function deleteWithGroup(string $id) {
    $this->request->allowMethod(['post', 'delete']);

    $account = $this->UnixClusterAccounts->get((int)$id);

    $groupId = $this->UnixClusterAccounts->deletablePersonalGroupId($account);

    if($groupId === null) {
      $this->Flash->error(__d('unix_cluster', 'error.UnixClusterAccounts.delete.group'));

      return $this->redirect(['action' => 'edit', $account->id]);
    }

    $Groups = $this->UnixClusterAccounts->UnixClusterGroups->Groups;

    $cxn = $this->UnixClusterAccounts->getConnection();
    $cxn->begin();

    try {
      $this->UnixClusterAccounts->deleteOrFail($account);
      $Groups->deleteOrFail($Groups->get($groupId));

      $cxn->commit();
    }
    catch(\Exception $e) {
      $cxn->rollback();

      $this->Flash->error($e->getMessage());

      return $this->redirect(['action' => 'edit', $account->id]);
    }

    // Provision the Person (whose provisioning data no longer includes the
    // Account) and the deleted Group
    $this->UnixClusterAccounts->requestProvisioning(id: (int)$account->id, context: ProvisioningContextEnum::Automatic);
    $Groups->requestProvisioning(id: $groupId, context: ProvisioningContextEnum::Automatic);

    $this->Flash->success(__d('unix_cluster', 'result.UnixClusterAccounts.deleted.group', [$account->username]));

    return $this->redirect($this->calculateRedirectTarget(null));
  }

  /**
   * Perform controller initialization.
   *
   * @since  COmanage Registry v5.4.0
   */

  public function initialize(): void {
    parent::initialize();

    // Build breadcrumb chain from query context: ?unix_cluster_id=...
    $this->Breadcrumb->configureQueryPrimaryLinks([
      'index' => ['unix_cluster_id']
    ]);
  }

  /**
   * Obtain a Person in the Unix Cluster's CO, with Primary Name.
   *
   * @since  COmanage Registry v5.4.0
   * @param  UnixCluster $unixCluster Unix Cluster configuration, with Cluster
   * @param  int         $personId    Person ID
   * @return Person|null              Person, or null if not found in the CO
   */

  protected function lookupPerson(UnixCluster $unixCluster, int $personId): ?Person {
    return $this->UnixClusterAccounts->People->find()
                                             ->where([
                                               'People.id'    => $personId,
                                               'People.co_id' => $unixCluster->cluster->co_id
                                             ])
                                             ->contain(['PrimaryName'])
                                             ->first();
  }
}
