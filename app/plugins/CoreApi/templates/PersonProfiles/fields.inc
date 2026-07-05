<?php
/**
 * COmanage Registry Person Profiles Fields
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
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

if(!empty($vv_api_endpoint)) {
  $alerts = [
    [
      'type' => 'information',
      'message' => __d('core_api', 'information.endpoint.person.profile', [$vv_api_endpoint])
    ]
  ];
}

// Fields for person_profiles table
$fields = [
  'status',
  'api_user_id',
  'identifier_type_id',
  'index_response_type',
  'expunge_on_delete'
];

$subnav = [
  'tabs' => ['Apis', 'CoreApi.PersonProfiles'],
  'action' => [
    'Apis' => ['edit'],
    'CoreApi.PersonProfiles' => ['edit']
  ]
];