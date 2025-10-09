<?php
/**
 * COmanage Registry Routes Utilities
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

namespace App\Lib\Util;

use Cake\Routing\Router;

class RouteUtilities {
  /**
   * Check if a given route/URL target is valid and can be resolved.
   *
   * @param array $target Route parameters to validate
   * @return  bool             True if route is valid and can be resolved
   * @since   COmanage Registry v5.2.0
   */
  public static function isValidRoute(array $target): bool
  {
    try {
      // Normalize plugin nulls and query args
      $params = $target;
      if (array_key_exists('plugin', $params) && $params['plugin'] === null) {
        unset($params['plugin']);
      }
      if (isset($params['?'])) {
        $params['query'] = $params['?'];
        unset($params['?']);
      }

      Router::url($params, true); // will throw if unresolvable
      return true;
    } catch (\Throwable $e) {
      return false;
    }
  }

  /**
   * Check if target corresponds to an active application route (is routable).
   *
   * @param array $target e.g. ['plugin'=>'PipelineToolkit','controller'=>'IdentifierMappers','action'=>'index','?'=>['flange_id'=>3]]
   * @return bool
   * @since   COmanage Registry v5.2.0
   */
  public static function isActiveRoute(array $target): bool
  {
    try {
      // Normalize params for Router::match
      $params = $target;

      // Query params should not affect route matching
      if (isset($params['?'])) {
        unset($params['?']);
      }
      if (isset($params['query'])) {
        unset($params['query']);
      }

      Router::url($target, false);

      $params += [
        'plugin' => $params['plugin'] ?? null,
        'prefix' => $params['prefix'] ?? null,
        'controller' => $params['controller'] ?? null,
        'action' => $params['action'] ?? null,
        'pass' => array_values(array_filter($params, 'is_int', ARRAY_FILTER_USE_KEY)) ?: [],
      ];

      // If a matching route exists, match() returns an array; otherwise it throws
      Router::getRouteCollection()->match($params, []);
      return true;
    } catch (\Throwable $e) {
      return false;
    }
  }
}
