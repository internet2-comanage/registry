<?php
/**
 * COmanage Registry Enrollment Flow Links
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

$topLinks[] = [
  'icon'  => 'format_list_numbered',
  'order' => 'Default',
  'label' => __d('controller', 'EnrollmentFlowSteps', [99]),
  'link'  => [
    'controller'          => 'enrollment_flow_steps',
    'action'              => 'index',
    'enrollment_flow_id'  => $vv_obj->id
  ],
  'class' => ''
];

$topLinks[] = [
  'icon'  => 'start',
  'order' => 'Default',
  'label' => __d('operation', 'EnrollmentFlows.start'),
  'link'  => [
    'action'              => 'start',
    $vv_obj->id
  ],
  'class' => ''
];
  
$subnav = [
  'name' => 'enrollment_flow',
  'active' => 'properties'
];