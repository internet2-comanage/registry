<?php
/**
 * COmanage Registry Servers Controller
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

namespace App\Controller;

// XXX not doing anything with Log yet
use App\Lib\Util\StringUtilities;
use Cake\Log\Log;

class ServersController extends StandardPluggableController {
  protected array $paginate = [
    'order' => [
      'Servers.description' => 'asc'
    ]
  ];


  /**
   * Test the connection to a configured server by attempting to establish a connection
   * using the server's plugin-specific connection method.
   *
   * @param string $id Server identifier
   * @return \Cake\Http\Response|null Redirects to index view with connection test result
   * @throws \Cake\Datasource\Exception\RecordNotFoundException If server not found
   */
  public function testconnection(string $id) {
    // We basically implement a redirect here to facilitate view rendering.
    // (We only need to map into the plugin on actual link click, instead of
    // potentially many times on an index view for links that may not be used.)

    /** var Cake\ORM\Table $table */
    $table = $this->getCurrentTable();

    $serverId = $this->request->getParam('pass')[0];
    $serverObj = $table->findById($serverId)
      ->firstOrFail();

    $pluginTable = $this->getTableLocator()->get($serverObj->plugin);
    $pluginObj = $pluginTable->find()
      ->where([StringUtilities::tableToForeignKey($table) => $serverId])
      ->firstOrFail();

    try {
      if (method_exists($pluginTable, 'connect')) {
        // Set the Connection Manager config
        $connection = $pluginTable->connect((int)$serverId, 'server' . $serverId);

        if (method_exists($pluginTable, 'pingWithOrmFindAuto')) {
          // This is database. We need to ping the database to be sure
          $ok = $pluginTable->pingWithOrmFindAuto('server' . (int)$serverId);
          if ($ok) {
            $this->Flash->success(__d('operation', 'rs.test.ok'));
            Log::debug("Successfully connected to database server " . $serverId);
          } else {
            $this->Flash->error(__d('operation', 'rs.test.error'));
            Log::error("Failed to connect to database server " . $serverId . ": Database ping failed");
          }
        } else {
          if ($connection) {
            $this->Flash->success(__d('operation', 'rs.test.ok'));
            Log::debug("Successfully connected to server " . $serverId);
          } else {
            $this->Flash->error(__d('operation', 'rs.test.error'));
            Log::error("Failed to connect to server " . $serverId . ": Connection failed");
          }
        }

      } else {
        $this->Flash->error(__d('operation', 'rs.test.na'));
      }
    } catch (\Exception $e) {
      $this->Flash->error($e->getMessage());
    }

    $redirect = [
      'controller' => 'Servers',
      'action' => 'index',
      '?' => [
        'co_id' => $serverObj->co_id
      ]
    ];

    return $this->redirect($redirect);
  }
}