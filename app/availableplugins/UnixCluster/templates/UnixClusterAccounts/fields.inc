<?php
/**
 * COmanage Registry Unix Cluster Accounts Fields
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

use UnixCluster\Lib\Enum\UnixClusterAccountStatusEnum;

$unixCluster = $vv_unix_cluster ?? null;

$typeName = function($type) {
  return !empty($type->display_name)
         ? $type->display_name
         : __d('unix_cluster', 'information.UnixClusters.derivation.unset');
};

$fields = [];
$hidden = [];
$alerts = [];

if(!empty($vv_selected_person)) {
  // The Person is set by the link that led here, and cannot be changed
  $hidden['person_id'] = $vv_selected_person['id'];

  // 'person_name' is not a real field, see the groupMember infoDiv
  $fields['person_name'] = [
    'fieldLabel' => __d('controller', 'People', [1]),
    'groupmember' => $vv_selected_person
  ];
} elseif($vv_action == 'add') {
  $alerts[] = [
    'type'    => 'warning',
    'message' => __d('unix_cluster', 'error.UnixClusterAccounts.person_id.required')
  ];
}

$fields += [
  'username' => [
    'fieldDescription' => __d('unix_cluster', 'field.UnixClusterAccounts.username.desc')
  ],
  'uid',
  'gecos',
  // Manually created Accounts default to the Unix Cluster's Default Login Shell
  'login_shell' => [
    'default' => $unixCluster->default_shell ?? null
  ],
  'home_directory',
  // Only Groups mapped to this Unix Cluster are offered (see UnixClusterAccountsController)
  'unix_cluster_group_id',
  'sync_mode' => [
    'default' => $unixCluster->sync_mode ?? null
  ],
  'status' => [
    'default' => UnixClusterAccountStatusEnum::Active
  ],
  'valid_from',
  'valid_through'
];

if($unixCluster !== null) {
  // Where these values come from when an Account is created automatically, and
  // why manually assigned values may later conflict with automatic ones
  $alerts[] = [
    'type'    => 'information',
    'message' => __d('unix_cluster', 'information.UnixClusterAccounts.derivation', [
      $typeName($unixCluster->username_type ?? null),
      $typeName($unixCluster->uid_type ?? null)
    ])
  ];
}

// A plain Delete only removes the Account. If the Account's Primary Group is its
// Person's own (unshared) personal Group, it may be deleted together with the
// Account (see UnixClusterAccountsController::deleteWithGroup()).
$topLinks = [];

if(!empty($vv_personal_group) && !empty($vv_obj->id)) {
  $topLinks[] = [
    'icon'  => 'Delete',
    'order' => 'Delete',
    'label' => __d('unix_cluster', 'operation.UnixClusterAccounts.delete.group'),
    'link'  => [
      'action' => 'deleteWithGroup',
      $vv_obj->id
    ],
    'class' => 'deletebutton',
    'confirm' => [
      'method' => 'post',
      'dg_title' => __d('unix_cluster', 'operation.UnixClusterAccounts.delete.group'),
      'dg_body_txt' => __d('unix_cluster', 'operation.UnixClusterAccounts.delete.group.confirm', [
        $vv_obj->username,
        $vv_personal_group->name
      ]),
      'dg_confirm_btn' => __d('operation', 'delete')
    ]
  ];
}

// No subnavigation: the 'standard' set adds a plugin configuration tab, which
// only applies to pluggable models (with a plugin column). Unix Cluster Accounts
// are reached from the Unix Cluster's Accounts tab and the breadcrumbs.
