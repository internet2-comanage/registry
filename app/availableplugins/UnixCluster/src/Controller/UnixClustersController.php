<?php
/**
 * COmanage Registry Unix Clusters Controller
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
use Cake\Event\EventInterface;
use Cake\Http\Response;

class UnixClustersController extends StandardPluginController {
  protected array $paginate = [
    'order' => [
      'UnixClusters.id' => 'asc'
    ]
  ];

  /**
   * Perform controller initialization.
   *
   * @since  COmanage Registry v5.4.0
   */

  public function initialize(): void {
    parent::initialize();

    // Don't inject an automatic "index" breadcrumb for the configuration pages.
    // We want: ... > Clusters > Configure Unix Cluster
    $this->Breadcrumb->skipParents([
      '/^\/unix-cluster\/unix-clusters\/(edit|view)\//'
    ]);
  }

  /**
   * Callback run prior to the request render.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event Cake Event
   * @return Response|void|null
   */

  public function beforeRender(EventInterface $event) {
    // The parent Cluster provides the supertitle and breadcrumb for the configuration pages
    $link = $this->getPrimaryLink(true);

    if(!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->UnixClusters->Clusters->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->UnixClusters->Clusters->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->UnixClusters->Clusters->getPrimaryKey());
    }

    $id = $this->request->getParam('pass')[0] ?? null;

    if(!empty($id)
       && in_array($this->request->getParam('action'), ['edit', 'view'], true)) {
      // Only Groups already mapped to this Unix Cluster may be the Default Group
      $this->set('defaultGroups', $this->UnixClusters->mappedGroups((int)$id));

      // The derivation summary describes the saved configuration (and not, eg,
      // a submission that failed validation), and is only available once the
      // configuration has been saved at least once
      $unixCluster = $this->UnixClusters->get((int)$id, contain: ['Clusters']);

      if(!empty($unixCluster->default_group_mode)) {
        $this->set('vv_derivation', $this->UnixClusters->derivationSummary($unixCluster));
      }
    }

    return parent::beforeRender($event);
  }

  /**
   * Manage a Person's Unix Cluster Accounts, as linked from the Cluster Status page.
   *
   * Placeholder: notes that Account management is not yet available and returns
   * to the Cluster Status page.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $id Unix Cluster ID
   * @return Response|null
   */

  public function manage(string $id) {
    // TODO: List and manage the Person's UnixClusterAccounts (Step 7)
    $this->Flash->information(__d('unix_cluster', 'information.notImplemented'));

    $personId = $this->request->getQuery('person_id');

    if(empty($personId)) {
      return $this->redirect(['action' => 'edit', $id]);
    }

    return $this->redirect([
      'plugin'     => null,
      'controller' => 'Clusters',
      'action'     => 'status',
      '?'          => ['person_id' => $personId]
    ]);
  }
}
