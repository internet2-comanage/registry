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
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\View\View;
use CoreApi\Lib\Enum\ResponseTypesEnum;
use CoreApi\Lib\Traits\ApiPaginationTrait;
use CoreApi\Lib\Util\MessageFilter;

class PersonProfileApiV2Controller extends StandardApiController
{
  use ApiPaginationTrait;

  /**
   * Loaded PersonProfiles configuration for the current API (person_profiles row).
   *
   * @var object|null
   * @since COmanage Registry v5.3.0
   */
  protected ?object $person_profile_cfg = null;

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
   * beforeFilter callback.
   *
   * Loads the current plugin configuration (person_profiles) using the cached Apis row.
   *
   * @param EventInterface $event Cake Event
   * @return void
   * @since COmanage Registry v5.3.0
   */
  public function beforeFilter(EventInterface $event): void
  {
    parent::beforeFilter($event);

    // StandardApiController::calculatePermission() should have populated cur_api by now.
    $api = $this->getApi();
    if (empty($api) || empty($api->id)) {
      // Should not happen for authenticated requests; treat as bad request to avoid null derefs.
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    $this->person_profile_cfg = $this->getPersonProfilesTable()
      ->find()
      ->where(['api_id' => (int)$api->id])
      ->contain(['IdentifierTypes'])
      ->first();

    if ($this->person_profile_cfg === null) {
      // No configuration row exists for this API instance
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    $this->set('vv_person_profile_cfg', $this->person_profile_cfg);
  }

  /**
   * Callback run prior to the request rendering.
   *
   * @since  COmanage Registry v5.3.0
   * @param  EventInterface $event Cake Event
   * @return void
   */
  public function beforeRender(EventInterface $event): void
  {
    $action = (string)$this->request->getParam('action');
    $cfg = $this->person_profile_cfg;

    // If the action is 'index' and the response type is 'Full', use the 'person_profile' template.
    if ($action === 'index' && $cfg->index_response_type == ResponseTypesEnum::Full) {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person_profile');
    } // If the action is 'index' and the response type is 'IdentifierList', use the 'person_profile_slim' template.
    elseif ($action === 'index' && $cfg->index_response_type == ResponseTypesEnum::IdentifierList) {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person_profile_slim');
    } // If the action is 'read', use the 'person_profile' template.
    elseif ($action === 'read') {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person_profile');
    } // For all other non-profile actions, use JSON serialization with 'vv_results'.
    else {
      $this->viewBuilder()->setOption('serialize', 'vv_results');
    }

    $this->viewBuilder()->addHelpers(['CoreApi.PersonProfile']);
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
   * Uses CakePHP pagination for the general list case.
   *
   * @since  COmanage Registry v5.3.0
   * @param  string $coid CO ID
   * @return void
   */
  public function index(string $coid): void
  {
    $People = $this->getPeopleTable();
    $Identifiers = $this->getIdentifiersTable();

    try {
      $coId = (int)$coid;

      // Special case: if identifier is provided, return exactly one match (enveloped like a page)
      $identifier = $this->request->getQuery('identifier');
      if (is_string($identifier) && $identifier !== '') {
        $typeId = $this->getConfiguredIdentifierTypeId();
        if ($typeId === null) {
          throw new BadRequestException(__d('error', 'invalid.request'));
        }

        $personId = $Identifiers->lookupPerson($typeId, $identifier);
        $person = $this->getPersonProfilesTable()->findPersonWithProfileContain($coId, $personId);

        $this->set('vv_people', [$person]);
        $this->set('vv_page', 1);
        $this->set('vv_limit', 1);
        $this->set('vv_total', 1);

        $this->response = $this->response->withStatus(200)->withType('application/json');
        return;
      }

      $pagination = $this->getPaginationParams(
        request: $this->request,
        defaultLimit: 100,
        defaultPage: 1,
        defaultDirection: 'ASC'
      );

      // Build base conditions
      $conditions = ['People.co_id' => $coId];

      $statusFilter = $this->request->getQuery('People.status');
      if (is_string($statusFilter) && $statusFilter !== '') {
        $conditions['People.status'] = $statusFilter;
      }

      // Build query + contain graph
      $contain = $this->getPersonProfilesTable()->getPersonProfileContain();

      $baseQuery = $People->find()
        ->where($conditions)
        ->contain($contain);

      $paginateConfig = $this->buildPaginateConfig(
        modelAlias: 'People',
        orderField: 'id',
        direction: $pagination['direction'],
        maxLimit: 1001
      );

      $paginated = $this->paginate($baseQuery, $paginateConfig);

      $people = $paginated->toList();

      $applied = $this->getAppliedPaging(
        request: $this->request,
        modelAlias: 'People',
        fallbackPage: $pagination['page'],
        fallbackLimit: $pagination['limit']
      );

      // Total count comes from Cake's paging metadata (not from a ResultSet method)
      $paging = $this->request->getAttribute('paging') ?? [];
      $total = (int)($paging['People']['count'] ?? 0);

      $this->viewBuilder()->setTemplate('person_profile');

      $this->set('vv_people', $people);
      $this->set('vv_page', $applied['page']);
      $this->set('vv_limit', $applied['limit']);
      $this->set('vv_total', $total);

      $this->response = $this->response->withStatus(200)->withType('application/json');
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $this->response = $this->response->withStatus(404)->withType('application/json');
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (\Cake\Http\Exception\BadRequestException $e) {
      $this->response = $this->response->withStatus(400)->withType('application/json');
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $this->response = $this->response->withStatus(500)->withType('application/json');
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
    $Identifiers = $this->getIdentifiersTable();

    try {
      $coId = (int)$coid;

      $typeId = $this->getConfiguredIdentifierTypeId();
      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      $personId = $Identifiers->lookupPerson($typeId, $identifier);
      $person = $this->getPersonProfilesTable()->findPersonWithProfileContain($coId, $personId);

      $this->set('vv_person', $person);
      $this->response = $this->response->withStatus(200)->withType('application/json');
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $this->response = $this->response->withStatus(404)->withType('application/json');
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (\Exception $e) {
      $this->llog('debug', $e->getMessage());
      $this->response = $this->response->withStatus(500)->withType('application/json');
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
    $Identifiers = $this->getIdentifiersTable();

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
        $typeId = $this->getConfiguredIdentifierTypeId();
        if ($typeId === null) {
          throw new BadRequestException(__d('error', 'invalid.request'));
        }

        $personId = $Identifiers->lookupPerson($typeId, $identifier);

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
    $Identifiers = $this->getIdentifiersTable();

    $results = [];
    $resultCode = 500;

    try {
      $typeId = $this->getConfiguredIdentifierTypeId();
      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      $personId = $Identifiers->lookupPerson($typeId, $identifier);

      $entity = $People->findById($personId)->firstOrFail();
      $People->deleteOrFail($entity);

      // DELETE succeeded: return 204 No Content (empty body)
      $this->response = $this->response->withStatus(204);
      $this->disableAutoRender();
      return;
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
   * Obtain the People table.
   *
   * @since  COmanage Registry v5.3.0
   * @return Table People table instance
   */
  protected function getPeopleTable(): Table
  {
    return TableRegistry::getTableLocator()->get('People');
  }

  /**
   * Obtain the Identifiers table.
   *
   * @since  COmanage Registry v5.3.0
   * @return Table People table instance
   */
  protected function getIdentifiersTable(): Table
  {
    return TableRegistry::getTableLocator()->get('Identifiers');
  }

  /**
   * Return the configured identifier type id (or null if not configured).
   *
   * @return int|null
   * @since COmanage Registry v5.3.0
   */
  protected function getConfiguredIdentifierTypeId(): ?int
  {
    $cfg = $this->person_profile_cfg;

    if ($cfg === null) {
      return null;
    }

    $typeId = $cfg->identifier_type_id ?? null;

    return ($typeId !== null) ? (int)$typeId : null;
  }
}
