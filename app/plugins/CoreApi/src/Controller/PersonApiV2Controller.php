<?php
/**
 * COmanage Registry Core API Person APIs API v2 Controller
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

declare(strict_types=1);

namespace CoreApi\Controller;

use App\Controller\StandardApiController;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\Event\EventInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use CoreApi\Lib\Enum\ResponseTypesEnum;
use CoreApi\Lib\Traits\ApiPaginationTrait;
use CoreApi\Lib\Traits\PersonApiUpsertTrait;
use CoreApi\Lib\Utils\MessageFilter;
use CoreApi\Lib\Utils\Utilities;
use CoreApi\Model\Table\PersonApisTable;

class PersonApiV2Controller extends StandardApiController
{
  use ApiPaginationTrait;
  use PersonApiUpsertTrait;

  /**
   * Loaded PersonApis configuration for the current API (person_apis row).
   *
   * @var object|null
   * @since COmanage Registry v5.4.0
   */
  protected ?object $person_api_cfg = null;

  /**
   * Map the actions to the Entry Point Model that controls the configuration.
   *
   * @since  COmanage Registry v5.4.0
   * @var array<string,string>
   */
  public $entryPointMap = [
    'index'  => 'PersonApis',
    'create' => 'PersonApis',
    'read'   => 'PersonApis',
    'update' => 'PersonApis',
    'delete' => 'PersonApis',
    // Aliases / internal dispatch
    'post'   => 'PersonApis',
    'put'    => 'PersonApis',
    'upsert' => 'PersonApis',
  ];

  /**
   * beforeFilter callback.
   *
   * Loads the current plugin configuration (person_apis) using the cached Apis row.
   *
   * @param EventInterface $event Cake Event
   * @return void
   * @since COmanage Registry v5.4.0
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

    $requestedCoId = $this->calculateRequestedCOID();
    if ($requestedCoId === null || $requestedCoId !== (int)$api->co_id) {
      throw new ForbiddenException(__d('error', 'invalid.request'));
    }

    $this->person_api_cfg = Utilities::getPersonApisTable()
      ->find()
      ->where(['api_id' => (int)$api->id])
      ->contain(['IdentifierTypes'])
      ->first();

    if ($this->person_api_cfg === null) {
      // No configuration row exists for this API instance
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    $this->set('vv_person_api_cfg', $this->person_api_cfg);
  }

  /**
   * Callback run prior to the request rendering.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EventInterface $event Cake Event
   * @return void
   */
  public function beforeRender(EventInterface $event): void
  {
    if ($this->response->getStatusCode() >= 400) {
      $this->viewBuilder()->setOption('serialize', 'vv_results');
      parent::beforeRender($event);
      return;
    }

    $action = (string)$this->request->getParam('action');
    $cfg = $this->person_api_cfg;

    // If the action is 'index' and the response type is 'Full', use the 'person' template.
    if ($action === 'index' && $cfg->index_response_type == ResponseTypesEnum::Full) {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person');
    } // If the action is 'index' and the response type is 'IdentifierList', use the 'person_slim' template.
    elseif ($action === 'index' && $cfg->index_response_type == ResponseTypesEnum::IdentifierList) {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person_slim');
    } // If the action is 'read', use the 'person' template.
    elseif ($action === 'read') {
      $this->viewBuilder()->setOption('serialize', null)
        ->setTemplate('person');
    } // For all other non-profile actions, use JSON serialization with 'vv_results'.
    else {
      $this->viewBuilder()->setOption('serialize', 'vv_results');
    }

    $this->viewBuilder()->addHelpers(['CoreApi.PersonApi']);
    parent::beforeRender($event);
  }

  /**
   * Calculate the CO ID associated with the request.
   *
   * @since  COmanage Registry v5.4.0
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
   * - identifier: resolve and return a single Person API (paged envelope, 1 result)
   * - direction: asc|desc (by People.id)
   * - limit: page size
   * - page: page number (1-based)
   * - People.status: optional filter
   *
   * Uses CakePHP pagination for the general list case.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $coid CO ID
   * @return void
   */
  public function index(string $coid): void
  {
    $People = Utilities::getPeopleTable();
    $Identifiers = Utilities::getIdentifiersTable();

    try {
      $coId = (int)$coid;

      $typeId = $this->getConfiguredIdentifierTypeId();
      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      // Special case: if identifier is provided, return exactly one match (enveloped like a page)
      $identifier = $this->request->getQuery('identifier');
      if (is_string($identifier) && $identifier !== '') {
        $personId = $Identifiers->lookupPerson($typeId, $identifier);
        $person = Utilities::getPersonApisTable()->findPersonWithProfileContain($coId, $personId);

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
      $withIdentifier = $Identifiers->find()
        ->select(['Identifiers.person_id'])
        ->where([
          'Identifiers.type_id' => $typeId,
          'Identifiers.status' => SuspendableStatusEnum::Active,
          'Identifiers.person_id IS NOT NULL',
        ]);

      $conditions = [
        'People.co_id' => $coId,
        'People.id IN' => $withIdentifier,
      ];

      $statusFilter = $this->request->getQueryParams()['People.status'] ?? null;
      if (is_string($statusFilter) && $statusFilter !== '') {
        $conditions['People.status'] = $statusFilter;
      }

      // Build query + contain graph
      $contain = Utilities::getPersonApisTable()->getPersonApiContain();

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

      $people = $paginated->items()->toList();

      $this->set('vv_people', $people);
      $this->set('vv_page', $paginated->currentPage());
      $this->set('vv_limit', $paginated->perPage());
      $this->set('vv_total', $paginated->totalCount());

      $this->response = $this->response->withStatus(200)->withType('application/json');
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException | NotFoundException $e) {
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
   * Routed as POST /api/core/{coid}/v2/people
   *
   * @since  COmanage Registry v5.4.0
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
   * Routed as GET /api/core/{coid}/v2/people/{identifier}
   *
   * @since  COmanage Registry v5.4.0
   * @param  string $coid       CO ID
   * @param  string $identifier Person identifier
   * @return void
   */
  public function read(string $coid, string $identifier): void
  {
    $Identifiers = Utilities::getIdentifiersTable();

    try {
      $coId = (int)$coid;

      $typeId = $this->getConfiguredIdentifierTypeId();
      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      $personId = $Identifiers->lookupPerson($typeId, $identifier);
      $person = Utilities::getPersonApisTable()->findPersonWithProfileContain($coId, $personId);

      $this->set('vv_person', $person);
      $this->response = $this->response->withStatus(200)->withType('application/json');
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $this->response = $this->response->withStatus(404)->withType('application/json');
      $this->set('vv_results', ['error' => $e->getMessage()]);
      return;
    } catch (BadRequestException $e) {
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
   * Handle an update request.
   *
   * Routed as PUT /api/core/{coid}/v2/people/{identifier} or PUT /api/core/{coid}/v2/people?identifier={identifier}
   *
   * @since  COmanage Registry v5.4.0
   * @param  string      $coid       CO ID
   * @param  string|null $identifier Person identifier (falls back to the identifier query parameter)
   * @return void
   */
  public function update(string $coid, ?string $identifier = null): void
  {
    $this->put($coid, $identifier);
  }

  /**
   * Handle a create request (alias for create()).
   *
   * @since  COmanage Registry v5.4.0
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
   * @since  COmanage Registry v5.4.0
   * @param  string      $coid       CO ID
   * @param  string|null $identifier Person identifier (falls back to the identifier query parameter)
   * @return void
   */
  public function put(string $coid, ?string $identifier = null): void
  {
    if ($identifier === null || $identifier === '') {
      $queryIdentifier = $this->request->getQuery('identifier');
      $identifier = (is_string($queryIdentifier) && $queryIdentifier !== '') ? $queryIdentifier : null;
    }

    if ($identifier === null) {
      $this->response = $this->response->withStatus(400)->withType('application/json');
      $this->set('vv_results', ['error' => __d('core_api', 'error.PersonApis.identifier.missing')]);
      return;
    }

    $this->upsert(coid: $coid, identifier: $identifier);
  }

  /**
   * Handle a create or update request.
   *
   * Semantics:
   * - Request payload is the full envelope (Person + allowed top-level related arrays)
   * - All meta is ignored except meta.id
   * - ExternalIdentity is read-only and rejected with 400 on both create and update
   * - Unlisted top-level keys and non-list block values are rejected with 400
   * - For each related block present in the payload, the posted list becomes the new truth:
   *   update if id present, insert if not, delete any existing editable records not present.
   *
   * For updates:
   * - The URL or query identifier determines which Person is being updated (via configured identifier type)
   * - If payload.Person.meta.id is present, it must match the resolved Person.id (DB id), else 400.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string      $coid       CO ID
   * @param  string|null $identifier Person identifier (null for create)
   * @return void
   */
  public function upsert(string $coid, ?string $identifier = null): void
  {
    $People = Utilities::getPeopleTable();

    $payload = $this->request->getData();
    if (empty($payload) || !is_array($payload)) {
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    if (empty($payload['Person']) || !is_array($payload['Person'])) {
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    $results = [];
    $resultCode = 400;

    try {
      foreach ($payload as $key => $value) {
        if ($key === 'Person') {
          continue;
        }

        if (!in_array($key, PersonApisTable::ALLOWED_PERSON_BLOCKS, true)) {
          throw new BadRequestException(
            __d('core_api', 'error.PersonApis.block.unsupported', [(string)$key])
          );
        }

        if (!is_array($value) || !array_is_list($value)) {
          throw new BadRequestException(
            __d('core_api', 'error.PersonApis.block.not_list', [(string)$key])
          );
        }
      }

      $coId = (int)$coid;
      $typeId = $this->getConfiguredIdentifierTypeId();

      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      $result = $People->getConnection()->transactional(function () use ($payload, $identifier, $coId, $typeId): array {
        if ($identifier === null) {
          return $this->processCreate($coId, $payload, $typeId);
        }

        return $this->processUpdate($coId, $identifier, $payload, $typeId);
      });

      $resultCode = (int)$result['status'];
      $results = $result['body'] === null ? null : (array)$result['body'];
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
   * Process person API creation.
   *
   * @param int $coId CO ID
   * @param array $payload Payload data
   * @param int $typeId Configured identifier type ID
   * @return array
   * @since  COmanage Registry v5.4.0
   *
   */
  protected function processCreate(int $coId, array $payload, int $typeId): array
  {
    $People = Utilities::getPeopleTable();
    $Identifiers = Utilities::getIdentifiersTable();

    $personData = MessageFilter::filterMetadataInbound($payload['Person'], 'Person');
    $personData['co_id'] = $coId;

    // 1) Create person + person associations (including affiliations / PersonRoles)
    $person = $People->newEntity($personData);
    $People->saveOrFail($person);

    $this->applyPersonApiAssociations($person->id, $coId, $payload);

    $responseBody = [];

    $identifiers = $Identifiers->find()
      ->where(['Identifiers.person_id' => $person->id, 'Identifiers.type_id' => $typeId])
      ->contain(['Types'])
      ->all();

    foreach ($identifiers as $ident) {
      $responseBody[] = [
        'identifier' => $ident->identifier,
        'type'       => $ident->type->value ?? null,
        'login'      => (bool)$ident->login,
        'status'     => $ident->status,
      ];
    }

    return [
      'status' => 201,
      'body' => $responseBody,
    ];
  }

  /**
   * Process person API update.
   *
   * @param int $coId CO ID
   * @param string $identifier Person identifier
   * @param array $payload Payload data
   * @param int $typeId Configured identifier type ID
   * @return array
   * @since  COmanage Registry v5.4.0
   */
  protected function processUpdate(int $coId, string $identifier, array $payload, int $typeId): array
  {
    $People = Utilities::getPeopleTable();
    $Identifiers = Utilities::getIdentifiersTable();

    $personId = $Identifiers->lookupPerson($typeId, $identifier);

    // If the payload includes Person.meta.id, it must match the resolved Person.id.
    $payloadPersonId = Utilities::extractPersonIdFromPayload($payload['Person']);
    if ($payloadPersonId !== null && $payloadPersonId !== $personId) {
      throw new BadRequestException(__d('error', 'invalid.request'));
    }

    $contain = Utilities::getPersonApisTable()->getPersonApiContain();
    $person = $People->find()
      ->where(['People.id' => $personId, 'People.co_id' => $coId])
      ->contain($contain)
      ->firstOrFail();

    $personData = MessageFilter::filterMetadataInbound($payload['Person'], 'Person');
    $personData['co_id'] = $coId;
    $person = $People->patchEntity($person, $personData);
    $People->saveOrFail($person);

    $this->applyPersonApiAssociations($person->id, $coId, $payload, $person);

    return [
      'status' => 200,
      'body' => null,
    ];
  }

  /**
   * Handle a delete request.
   *
   * @since  COmanage Registry v5.4.0
   * @param  string      $coid       CO ID
   * @param  string|null $identifier Person identifier (falls back to the identifier query parameter)
   * @return void
   */
  public function delete(string $coid, ?string $identifier = null): void
  {
    $People = Utilities::getPeopleTable();
    $Identifiers = Utilities::getIdentifiersTable();

    $results = [];
    $resultCode = 500;

    try {
      if ($identifier === null || $identifier === '') {
        $queryIdentifier = $this->request->getQuery('identifier');
        $identifier = (is_string($queryIdentifier) && $queryIdentifier !== '') ? $queryIdentifier : null;
      }

      if ($identifier === null) {
        throw new BadRequestException(__d('core_api', 'error.PersonApis.identifier.missing'));
      }

      $coId = (int)$coid;
      $typeId = $this->getConfiguredIdentifierTypeId();
      if ($typeId === null) {
        throw new BadRequestException(__d('error', 'invalid.request'));
      }

      $personId = $Identifiers->lookupPerson($typeId, $identifier);

      $entity = $People->find()
        ->where(['People.id' => $personId, 'People.co_id' => $coId])
        ->firstOrFail();
      $People->deleteOrFail($entity);

      // DELETE succeeded: return 204 No Content (empty body)
      $this->response = $this->response->withStatus(204);
      $this->disableAutoRender();
      return;
    } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
      $resultCode = 404;
      $results = ['error' => $e->getMessage()];
    } catch (BadRequestException $e) {
      $resultCode = 400;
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
   * Return the configured identifier type id (or null if not configured).
   *
   * @return int|null
   * @since COmanage Registry v5.4.0
   */
  protected function getConfiguredIdentifierTypeId(): ?int
  {
    $cfg = $this->person_api_cfg;

    if ($cfg === null) {
      return null;
    }

    $typeId = $cfg->identifier_type_id ?? null;

    return ($typeId !== null) ? (int)$typeId : null;
  }
}
