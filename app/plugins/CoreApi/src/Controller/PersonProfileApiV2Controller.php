<?php
/**
 * COmanage Registry Core API Person Profiles API v2 Controller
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

use App\Controller\StandardApiController;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\View\View;
use CoreApi\Lib\Util\MessageFilter;

class PersonProfileApiV2Controller extends StandardApiController
{
  /**
   * Map the actions to the Entry Point Model that controls the configuration.
   *
   * @since  COmanage Registry v5.3.0
   * @var array<string,string>
   */
  public $entryPointMap = [
    'index'  => 'PersonProfiles',
    'create' => 'PersonProfiles',
    'read'   => 'PersonProfiles',
    'update' => 'PersonProfiles',
    'delete' => 'PersonProfiles',
    // Aliases / internal dispatch
    'post'   => 'PersonProfiles',
    'put'    => 'PersonProfiles',
    'upsert' => 'PersonProfiles',
  ];

  /**
   * Callback run prior to the request rendering.
   *
   * @since  COmanage Registry v5.3.0
   * @param  EventInterface $event Cake Event
   * @return void
   */
  public function beforeRender(EventInterface $event): void
  {
    // If we set 'serialize', JsonView will skip templates entirely.
    // For index/read we want the person_profile template to run.
    $action = (string)$this->request->getParam('action');

    if (in_array($action, ['index', 'read'], true)) {
      // Template will echo JSON, so do not use JsonView serialization.
      $this->viewBuilder()->setOption('serialize', null);
      $this->viewBuilder()->setClassName(View::class);
      $this->viewBuilder()->setLayout(null);
      $this->viewBuilder()->disableAutoLayout();
    } else {
      // Keep current behavior for non-profile actions
      $this->viewBuilder()->setOption('serialize', 'vv_results');
    }
    parent::beforeRender($event);
  }

  /**
   * Calculate the CO ID associated with the request.
   *
   * @since  COmanage Registry v5.3.0
   * @return int CO ID, or null if no CO context was found
   */
  public function calculateRequestedCOID(): ?int
  {
    $coid = $this->request->getParam('coid');

    return ($coid !== null && ctype_digit((string)$coid)) ? (int)$coid : null;
  }

  /**
   * Handle an index request.
   *
   * Supports query parameters:
   * - identifier: resolve and return a single Person Profile (paged envelope, 1 result)
   * - direction: asc|desc (by People.id)
   * - limit: page size
   * - page: page number (1-based)
   * - People.status: optional filter
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid CO ID
   * @return void
   */
  public function index(string $coid): void
  {
    $People = $this->getPeopleTable();

    try {
      $coId = (int)$coid;

      $identifier = $this->request->getQuery('identifier');
      if (is_string($identifier) && $identifier !== '') {
        $personId = $this->resolvePersonId($coId, $identifier);
        $person = $this->findPersonWithProfileContain($coId, $personId);

        $this->viewBuilder()
          ->setPlugin('CoreApi')
          ->setTemplatePath('PersonProfiles/json')
          ->setTemplate('person_profile');

        $this->set('vv_people', [$person]);
        $this->set('vv_page', 1);
        $this->set('vv_limit', 1);
        $this->set('vv_total', 1);

        $this->response = $this->response->withStatus(200);
        return;
      }

      $direction = strtolower((string)$this->request->getQuery('direction', 'asc'));
      $direction = ($direction === 'desc') ? 'DESC' : 'ASC';

      $limit = (int)$this->request->getQuery('limit', 100);
      if ($limit < 1) {
        $limit = 100;
      }

      $page = (int)$this->request->getQuery('page', 1);
      if ($page < 1) {
        $page = 1;
      }

      $statusFilter = $this->request->getQuery('People.status');
      $conditions = ['People.co_id' => $coId];
      if (is_string($statusFilter) && $statusFilter !== '') {
        $conditions['People.status'] = $statusFilter;
      }

      $baseQuery = $People->find()->where($conditions);
      $total = (int)$baseQuery->count();

      $contain = $this->getPersonProfilesTable()->getPersonProfileContain();

      $people = $baseQuery
        ->orderBy(['People.id' => $direction])
        ->limit($limit)
        ->offset(($page - 1) * $limit)
        ->contain($contain)
        ->all()
        ->toList();

      $this->viewBuilder()
        ->setPlugin('CoreApi')
        ->setTemplatePath('PersonProfiles/json')
        ->setTemplate('person_profile');

      $this->set('vv_people', $people);
      $this->set('vv_page', $page);
      $this->set('vv_limit', $limit);
      $this->set('vv_total', $total);

      $this->response = $this->response->withStatus(200);
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $this->response = $this->response->withStatus(404);
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $this->response = $this->response->withStatus(500);
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    }
  }

  /**
   * Handle a create request.
   *
   * Routed as POST /api/person-profiles/{coid}/v2/person
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid CO ID
   * @return void
   */
  public function create(string $coid): void
  {
    $this->post($coid);
  }

  /**
   * Handle a read request.
   *
   * Routed as GET /api/person-profiles/{coid}/v2/person/{identifier}
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid       CO ID
   * @param  string $identifier Person identifier
   * @return void
   */
  public function read(string $coid, string $identifier): void
  {
    try {
      $coId = (int)$coid;
      $personId = $this->resolvePersonId($coId, $identifier);
      $person = $this->findPersonWithProfileContain($coId, $personId);

      $this->viewBuilder()
        ->setPlugin('CoreApi')
        ->setTemplatePath('PersonProfiles/json')
        ->setTemplate('person_profile');

      $this->set('vv_person', $person);
      $this->response = $this->response->withStatus(200);
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $this->response = $this->response->withStatus(404);
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $this->response = $this->response->withStatus(500);
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    }
  }

  /**
   * Handle an update request.
   *
   * Routed as PUT /api/person-profiles/{coid}/v2/person/{identifier}
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid       CO ID
   * @param  string $identifier Person identifier
   * @return void
   */
  public function update(string $coid, string $identifier): void
  {
    $this->put($coid, $identifier);
  }

  /**
   * Handle a create request (alias for create()).
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid CO ID
   * @return void
   */
  public function post(string $coid): void
  {
    $this->upsert(coid: $coid, identifier: null);
  }

  /**
   * Handle an update request (alias for update()).
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid       CO ID
   * @param  string $identifier Person identifier
   * @return void
   */
  public function put(string $coid, string $identifier): void
  {
    $this->upsert(coid: $coid, identifier: $identifier);
  }

  /**
   * Handle a create or update request.
   *
   * Note: this currently filters metadata only for the primary "Person" record.
   * Related model write support should be added by extracting and filtering those
   * blocks separately (using MessageFilter) before marshalling to entities.
   *
   * @since  COmanage Registry v5.3.0
   * @param  string      $coid       CO ID
   * @param  string|null $identifier Person identifier (null for create)
   * @return void
   */
  public function upsert(string $coid, ?string $identifier = null): void
  {
    $People = $this->getPeopleTable();

    $payload = $this->request->getData();
    if (empty($payload) || !is_array($payload)) {
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    // Accept either { "Person": {...} } (spec), { "person": {...} } (legacy), or a flat payload.
    $personDataRaw = $payload['Person'] ?? $payload['person'] ?? $payload;

    if (!is_array($personDataRaw)) {
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    // Filter inbound metadata for the primary record
    $personData = MessageFilter::filterMetadataInbound($personDataRaw, 'Person');

    $results = [];
    $resultCode = 400;

    try {
      if ($identifier === null) {
        $entity = $People->newEntity($personData);
        $entity->co_id = (int)$coid;

        $People->saveOrFail($entity);

        $resultCode = 201;
        $results = ['id' => $entity->id];
      } else {
        $personId = $this->resolvePersonId((int)$coid, $identifier);

        $entity = $People->findById($personId)->firstOrFail();
        $entity = $People->patchEntity($entity, $personData);

        $People->saveOrFail($entity);

        $resultCode = 200;
        $results = ['id' => $entity->id];
      }
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $resultCode = 404;
      $results = ['error' => $e->getMessage()];
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $resultCode = 400;
      $results = ['error' => $e->getMessage()];
    }

    $this->response = $this->response->withStatus($resultCode);
    $this->set('vv_results', $results);
  }

  /**
   * Handle a delete request.
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid       CO ID
   * @param  string $identifier Person identifier
   * @return void
   */
  public function delete(string $coid, string $identifier): void
  {
    $People = $this->getPeopleTable();

    $results = [];
    $resultCode = 500;

    try {
      $personId = $this->resolvePersonId((int)$coid, $identifier);

      $entity = $People->findById($personId)->firstOrFail();
      $People->deleteOrFail($entity);

      $resultCode = 200;
      $results = [];
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $resultCode = 404;
      $results = ['error' => $e->getMessage()];
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $resultCode = 500;
      $results = ['error' => $e->getMessage()];
    }

    $this->response = $this->response->withStatus($resultCode);
    $this->set('vv_results', $results);
  }

  /**
   * Find a Person record scoped to CO, including all associations required to build a Person Profile message.
   *
   * @param int $coId
   * @param int $personId
   * @return EntityInterface
   */
  protected function findPersonWithProfileContain(int $coId, int $personId): EntityInterface
  {
    $People = $this->getPeopleTable();
    $contain = $this->getPersonProfilesTable()->getPersonProfileContain();

    return $People->find()
      ->where(['People.id' => $personId, 'People.co_id' => $coId])
      ->contain($contain)
      ->firstOrFail();
  }

  /**
   * Obtain the PersonProfiles (configuration) table.
   *
   * @return \CoreApi\Model\Table\PersonProfilesTable
   */
  protected function getPersonProfilesTable(): \CoreApi\Model\Table\PersonProfilesTable
  {
    /** @var \CoreApi\Model\Table\PersonProfilesTable $PersonProfiles */
    $PersonProfiles = TableRegistry::getTableLocator()->get('CoreApi.PersonProfiles');

    return $PersonProfiles;
  }

  /**
   * Resolve the requested identifier to a Person ID within the requested CO.
   *
   * @since  COmanage Registry v5.3.0
   * @param  int    $coId       CO ID
   * @param  string $identifier Identifier as provided in the request URL
   * @return int                Person ID
   */
  protected function resolvePersonId(int $coId, string $identifier): int
  {
    $People = $this->getPeopleTable();

    if (ctype_digit($identifier)) {
      $personId = (int)$identifier;

      // Verify CO scoping (don't allow cross-CO access via numeric IDs)
      $People->find()
        ->where(['People.id' => $personId, 'People.co_id' => $coId])
        ->firstOrFail();

      return $personId;
    }

    $Identifiers = TableRegistry::getTableLocator()->get('Identifiers');

    // Preferred: login identifier within CO
    try {
      return (int)$Identifiers->lookupPersonByLogin($coId, $identifier);
    } catch (\Exception $e) {
      // fall through
    }

    // Fallback: any identifier belonging to a person in this CO
    $idRec = $Identifiers->find()
      ->where([
        'Identifiers.identifier' => $identifier,
        'Identifiers.person_id IS NOT NULL',
      ])
      ->matching('People', function ($q) use ($coId) {
        return $q->where(['People.co_id' => $coId]);
      })
      ->firstOrFail();

    return (int)$idRec->person_id;
  }

  /**
   * Obtain the People table.
   *
   * @since  COmanage Registry v5.3.0
   * @return Table People table instance
   */
  protected function getPeopleTable(): Table
  {
    return TableRegistry::getTableLocator()->get('People');
  }
}
