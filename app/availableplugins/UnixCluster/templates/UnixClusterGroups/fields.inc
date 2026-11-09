<?php
/**
 * COmanage Registry Unix Cluster Groups Fields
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

use UnixCluster\Lib\Enum\UnixClusterGroupOriginEnum;

$isPersonal = (!empty($vv_obj->origin) && $vv_obj->origin == UnixClusterGroupOriginEnum::Personal);

$fields = [
  // The select only offers Groups in this CO that are not yet mapped to this
  // Unix Cluster (see UnixClusterGroupsController). A personal Group was created
  // for a specific Person, so it cannot be pointed at another CO Group.
  // FieldHelper renders a readonly select as disabled.
  'group_id' => [
    'readonly' => $isPersonal
  ]
];

$alerts = [];

if($isPersonal) {
  $alerts[] = [
    'type'    => 'information',
    'message' => __d('unix_cluster', 'information.UnixClusterGroups.personal')
  ];
}

// No subnavigation: the 'standard' set adds a plugin configuration tab, which
// only applies to pluggable models (with a plugin column). Unix Cluster Groups
// are reached from the Unix Cluster's Groups tab and the breadcrumbs.
