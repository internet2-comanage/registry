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
// Base: /api/person-profiles/co/{coid}/v2/person(.json)
//
// Query parameters supported on the index endpoint (GET):
// - limit: integer 1..1001 (example: limit=25)
// - page: integer >= 1 (example: page=2)
// - direction: asc|desc (example: direction=desc)
// - identifier: string (returns a single resolved person profile in a 1-item envelope)
// - People.status OR person_status (depending on query-param middleware / compatibility layer)
//
// Notes:
// - Route patterns (setPatterns) validate PATH segments only (eg {coid}, {identifier} in the URL path),
//   not query string parameters.
// - The read/update/delete endpoints use the {identifier} PATH segment, not the identifier query param.
// - POST/PUT request bodies are JSON (BodyParserMiddleware enabled for this scope).
$routes->scope('/api/person-profiles', function (RouteBuilder $builder) {
  $builder->registerMiddleware('person_profile_bodyparser', new BodyParserMiddleware());
  $builder->setExtensions(['json']);
  $builder->applyMiddleware('person_profile_bodyparser');

  // index (list)
  // Examples (simple -> complex):
  // 1) List people (defaults):             GET /api/person-profiles/co/2/v2/person.json
  // 2) Page/limit:                         GET /api/person-profiles/co/2/v2/person.json?limit=25&page=1
  // 3) Sort direction:                     GET /api/person-profiles/co/2/v2/person.json?direction=desc&limit=25&page=2
  // 4) Filter by status (internal field):  GET /api/person-profiles/co/2/v2/person.json?People.status=A&limit=50&page=1&direction=asc
  // 5) Filter by status (preferred param): GET /api/person-profiles/co/2/v2/person.json?person_status=active&limit=50&page=1&direction=asc
  // 6) Resolve one by identifier:          GET /api/person-profiles/co/2/v2/person.json?identifier=C00000001
  // 7) Resolve + paging params (ignored):  GET /api/person-profiles/co/2/v2/person.json?identifier=C00000001&limit=10&page=3&direction=desc
  $builder->get(
    '/co/{coid}/v2/person',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'index']
  )
    ->setPass(['coid'])
    ->setPatterns(['coid' => '[0-9]+']);

  // create
  // Examples (simple -> complex):
  // 1) Create minimal (JSON body):         POST /api/person-profiles/co/2/v2/person.json
  // 2) Create with attributes (JSON body): POST /api/person-profiles/co/2/v2/person.json
  // Note: query params are not used by this route; send fields in the JSON body.
  $builder->post(
    '/co/{coid}/v2/person',
    ['plugin' => 'CoreApi', 'controller' => 'PersonProfileApiV2', 'action' => 'create']
  )
    ->setPass(['coid'])
    ->setPatterns(['coid' => '[0-9]+']);

  // read
  // Examples (simple -> complex):
  // 1) Read by identifier:                 GET /api/person-profiles/co/2/v2/person/C00000001.json
  // 2) Read by other identifier string:    GET /api/person-profiles/co/2/v2/person/jdoe@example.org.json
  // Note: query parameters are not used by this route.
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
  // Examples (simple -> complex):
  // 1) Update minimal (JSON body):          PUT /api/person-profiles/co/2/v2/person/C00000001.json
  // 2) Update with more fields (JSON body): PUT /api/person-profiles/co/2/v2/person/C00000001.json
  // Note: query parameters are not used by this route; send fields in the JSON body.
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
  // Examples (simple -> complex):
  // 1) Delete by identifier:               DELETE /api/person-profiles/co/2/v2/person/C00000001.json
  // 2) Delete by other identifier string:  DELETE /api/person-profiles/co/2/v2/person/jdoe@example.org.json
  // Note: query parameters are not used by this route.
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
