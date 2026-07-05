<?php
/**
 * COmanage Registry Person Profiles Controller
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

namespace CoreApi\Controller;

use App\Controller\StandardPluginController;
use Cake\Event\EventInterface;
use Cake\Routing\Router;

class PersonProfilesController extends StandardPluginController
{
  protected array $paginate = [
    'order' => [
      'PersonProfiles.api_user_id' => 'asc',
    ],
  ];

  /**
   * Callback run prior to the request render.
   *
   * @param EventInterface $event Cake Event
   * @return \Cake\Http\Response|void
   * @since COmanage Registry v5.3.0
   */
  public function beforeRender(EventInterface $event)
  {
    $link = $this->getPrimaryLink(true);

    if (!empty($link->value)) {
      $this->set('vv_bc_parent_obj', $this->PersonProfiles->Apis->get($link->value));
      $this->set('vv_bc_parent_displayfield', $this->PersonProfiles->Apis->getDisplayField());
      $this->set('vv_bc_parent_primarykey', $this->PersonProfiles->Apis->getPrimaryKey());
    }

    // Base endpoint (index/create); read/update/delete append "/{identifier}"
    $this->set(
      'vv_api_endpoint',
      Router::url('/', true) . 'api/person-profiles/' . $this->getCOID() . '/v2/person'
    );

    return parent::beforeRender($event);
  }
}
