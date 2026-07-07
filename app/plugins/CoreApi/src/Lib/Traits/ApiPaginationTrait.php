<?php
/**
 * COmanage Registry API Pagination Trait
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

namespace CoreApi\Lib\Traits;

use Cake\Http\ServerRequest;

/**
 * Helpers for API-style pagination using CakePHP's controller paginator.
 *
 * This trait focuses on:
 * - normalizing pagination query params (limit/page/direction)
 * - building a paginate() config array
 * - extracting the page/perPage Cake actually applied (useful when defaults/maxLimit kick in)
 *
 * It does not execute pagination. The controller should still call $this->paginate($query, $config).
 *
 * @since COmanage Registry v5.3.0
 */
trait ApiPaginationTrait
{
  /**
   * Normalize page/limit/direction from the request query string.
   *
   * Expected query parameters:
   * - limit: positive integer
   * - page: positive integer (1-based)
   * - direction: asc|desc (case-insensitive), defaults to asc
   *
   * Note: If you have query-param middleware, it should already have validated these,
   * but this method defensively normalizes them anyway.
   *
   * @param ServerRequest $request Request instance
   * @param int $defaultLimit Default limit when missing/invalid
   * @param int $defaultPage Default page when missing/invalid
   * @param string $defaultDirection Default direction ('ASC'|'DESC')
   * @return array{limit:int,page:int,direction:string} Normalized pagination params
   * @since COmanage Registry v5.3.0
   */
  protected function getPaginationParams(
    ServerRequest $request,
    int $defaultLimit = 100,
    int $defaultPage = 1,
    string $defaultDirection = 'ASC'
  ): array {
    $limit = (int)$request->getQuery('limit', $defaultLimit);
    if ($limit < 1) {
      $limit = $defaultLimit;
    }

    $page = (int)$request->getQuery('page', $defaultPage);
    if ($page < 1) {
      $page = $defaultPage;
    }

    $dir = strtolower((string)$request->getQuery('direction', $defaultDirection));
    $direction = ($dir === 'desc') ? 'DESC' : 'ASC';

    return [
      'limit' => $limit,
      'page' => $page,
      'direction' => $direction,
    ];
  }

  /**
   * Build a CakePHP paginate() configuration array.
   *
   * Typical usage:
   *   $params = $this->getPaginationParams($this->request);
   *   $cfg = $this->buildPaginateConfig(
   *     modelAlias: 'People',
   *     orderField: 'id',
   *     direction: $params['direction'],
   *     maxLimit: 1001
   *   );
   *   $resultSet = $this->paginate($query, $cfg);
   *
   * Notes:
   * - Cake's paginator will read ?page and ?limit automatically.
   * - maxLimit is enforced regardless of user input.
   *
   * @param string $modelAlias ORM alias used in the order clause (eg 'People')
   * @param string $orderField Field name to order by (eg 'id')
   * @param string $direction 'ASC'|'DESC'
   * @param int $maxLimit Maximum allowed limit
   * @return array<string,mixed> Paginate configuration for Controller::paginate()
   * @since COmanage Registry v5.3.0
   */
  protected function buildPaginateConfig(
    string $modelAlias,
    string $orderField,
    string $direction = 'ASC',
    int $maxLimit = 1001
  ): array {
    $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

    return [
      'order' => [$modelAlias . '.' . $orderField => $direction],
      'maxLimit' => $maxLimit,
    ];
  }

  /**
   * Extract the page and perPage values Cake actually applied for a model alias.
   *
   * Cake writes paging metadata into a request attribute named "paging".
   * This method reads it and returns a stable shape you can pass to your templates.
   *
   * @param ServerRequest $request Request instance (after paginate() has been called)
   * @param string $modelAlias ORM alias used for pagination (eg 'People')
   * @param int $fallbackPage Fallback when paging metadata is missing
   * @param int $fallbackLimit Fallback when paging metadata is missing
   * @return array{page:int,limit:int} Applied values
   * @since COmanage Registry v5.3.0
   */
  protected function getAppliedPaging(
    ServerRequest $request,
    string $modelAlias,
    int $fallbackPage = 1,
    int $fallbackLimit = 100
  ): array {
    $paging = $request->getAttribute('paging');

    if (!is_array($paging) || empty($paging[$modelAlias]) || !is_array($paging[$modelAlias])) {
      return [
        'page' => $fallbackPage,
        'limit' => $fallbackLimit,
      ];
    }

    $page = (int)($paging[$modelAlias]['page'] ?? $fallbackPage);
    $limit = (int)($paging[$modelAlias]['perPage'] ?? $fallbackLimit);

    if ($page < 1) {
      $page = $fallbackPage;
    }
    if ($limit < 1) {
      $limit = $fallbackLimit;
    }

    return [
      'page' => $page,
      'limit' => $limit,
    ];
  }
}
