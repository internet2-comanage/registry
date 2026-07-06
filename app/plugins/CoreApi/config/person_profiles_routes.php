<?php
/**
 * CoreApi plugin specific routes.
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

use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Routing\RouteBuilder;

// Person Profiles API v2
// Base: /api/person-profiles/{coid}/v2/person
$routes->scope('/api/person-profiles', function (RouteBuilder $builder) {
  $builder->registerMiddleware('bodyparser', new BodyParserMiddleware());
  $builder->setExtensions(['json']);
  $builder->applyMiddleware('bodyparser');

  // index (list)
  $builder->get(
    '/co/{coid}/v2/person',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'index']
  )
    ->setPass(['coid'])
    ->setPatterns(['coid' => '[0-9]+']);

  // create
  $builder->post(
    '/co/{coid}/v2/person',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'create']
  )
    ->setPass(['coid'])
    ->setPatterns(['coid' => '[0-9]+']);

  // read
  $builder->get(
    '/co/{coid}/v2/person/{identifier}',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'read']
  )
    ->setPass(['coid', 'identifier'])
    ->setPatterns([
      'coid' => '[0-9]+',
      'identifier' => '[^/]+'
    ]);

  // update
  $builder->put(
    '/co/{coid}/v2/person/{identifier}',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'update']
  )
    ->setPass(['coid', 'identifier'])
    ->setPatterns([
      'coid' => '[0-9]+',
      'identifier' => '[^/]+'
    ]);

  // delete
  $builder->delete(
    '/co/{coid}/v2/person/{identifier}',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'delete']
  )
    ->setPass(['coid', 'identifier'])
    ->setPatterns([
      'coid' => '[0-9]+',
      'identifier' => '[^/]+'
    ]);
});
