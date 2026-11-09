<?php
/**
 * COmanage Registry Unix Cluster Groups Controller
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

class UnixClusterGroupsController extends StandardPluginController {
  protected array $paginate = [
    'order' => [
      'UnixClusterGroups.id' => 'asc'
    ]
  ];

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
      // It also carries the configured Types, which are needed to derive the Group
      // Name and GID of each Unix Cluster Group from its CO Group's Identifiers.
      $unixCluster = $this->UnixClusterGroups->UnixClusters->get(
        $unixClusterId,
        contain: ['Clusters', 'GroupnameTypes', 'GidTypes', 'DefaultGroups']
      );

      $this->set('vv_bc_parent_obj', $unixCluster);
      $this->set('vv_bc_parent_displayfield', $this->UnixClusterGroups->UnixClusters->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->UnixClusterGroups->UnixClusters->getPrimaryKey());

      $this->set('vv_unix_cluster', $unixCluster);

      $action = $this->request->getParam('action');

      if($action == 'index') {
        $this->set('vv_member_counts', $this->UnixClusterGroups->memberCounts($unixClusterId));

        // Personal Groups link to the Accounts of the Person they were created for
        $this->set('vv_personal_accounts', $this->UnixClusterGroups->UnixClusters->UnixClusterAccounts->accountsByPerson($unixClusterId));

        // The CO Group filter offers only the Groups mapped to this Unix Cluster
        $this->set('groups', $this->UnixClusterGroups->UnixClusters->mappedGroups($unixClusterId));
      } elseif(in_array($action, ['add', 'edit', 'view'], true)) {
        // Only Groups not already mapped to this Unix Cluster may be selected,
        // other than (when editing or viewing) the Group currently mapped
        $currentGroupId = null;

        if($action != 'add') {
          $id = $this->request->getParam('pass')[0] ?? null;

          if(!empty($id)) {
            $currentGroupId = (int)$this->UnixClusterGroups->get((int)$id)->group_id;
          }
        }

        $this->set('groups', $this->UnixClusterGroups->availableGroups($unixClusterId, $currentGroupId));
      }
    }

    return parent::beforeRender($event);
  }
}
