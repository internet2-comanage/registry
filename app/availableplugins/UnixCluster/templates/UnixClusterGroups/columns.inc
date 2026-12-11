<?php
/**
 * COmanage Registry Unix Cluster Groups Index Columns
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

use Cake\ORM\TableRegistry;
use UnixCluster\Lib\Enum\UnixClusterGroupOriginEnum;

// Group Name and GID are not stored on the Unix Cluster Group, they are derived
// from the Group's Identifiers of the Types configured on the Unix Cluster
$UnixClusterGroups = TableRegistry::getTableLocator()->get('UnixCluster.UnixClusterGroups');

$unixCluster = $vv_unix_cluster ?? null;
$memberCounts = $vv_member_counts ?? [];
$personalAccounts = $vv_personal_accounts ?? [];

// Cache the derivation per row, since several columns use it
$derived = [];
$describe = function($entity) use ($UnixClusterGroups, $unixCluster, &$derived) {
  if($unixCluster === null) {
    // Without the Unix Cluster configuration nothing can be derived
    return [
      'groupname'    => null,
      'gid'          => null,
      'gid_valid'    => false,
      'usable'       => false,
      'name_differs' => false
    ];
  }

  if(!isset($derived[$entity->id])) {
    $derived[$entity->id] = $UnixClusterGroups->describeGroup($entity, $unixCluster);
  }

  return $derived[$entity->id];
};

$typeName = function($type) {
  return !empty($type->display_name)
         ? $type->display_name
         : __d('unix_cluster', 'information.UnixClusters.derivation.unset');
};

$indexColumns = [
  'group_id' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.group_id'),
    'function' => function($entity) use ($describe, $unixCluster) {
      if(empty($entity->group)) {
        return h(__d('unix_cluster', 'information.UnixClusterGroups.missing'));
      }

      $ret = $this->Html->link(
        $entity->group->name,
        ['plugin' => null, 'controller' => 'groups', 'action' => 'edit', $entity->group->id]
      );

      if(!empty($unixCluster->default_group_id)
         && $unixCluster->default_group_id == $entity->group_id) {
        $ret = __d('unix_cluster', 'typepair', [
          $ret,
          h(__d('unix_cluster', 'field.UnixClusters.default_group_id'))
        ]);
      }

      $d = $describe($entity);

      if($d['name_differs']) {
        // The Group name is a label only, what gets provisioned is the Group Name Identifier
        $ret .= '<div>'
              . h(__d('unix_cluster', 'information.UnixClusterGroups.name_differs', [$d['groupname']]))
              . '</div>';
      }

      return $ret;
    }
  ],
  'origin' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.origin'),
    'function' => function($entity) use ($personalAccounts) {
      $origin = $entity->origin ?? UnixClusterGroupOriginEnum::Manual;

      if($origin == UnixClusterGroupOriginEnum::Personal) {
        if(!empty($entity->person->primary_name)) {
          $personLink = $this->Html->link(
            $entity->person->primary_name->full_name,
            ['plugin' => null, 'controller' => 'people', 'action' => 'edit', $entity->person->id]
          );
          $ret = __d('unix_cluster', 'information.UnixClusterGroups.personal_for', [$personLink]);
        } else {
          $ret = __d('unix_cluster', 'typepair', [
            h(__d('unix_cluster', 'enumeration.UnixClusterGroupOriginEnum.P')),
            h(__d('unix_cluster', 'information.UnixClusterGroups.person_missing'))
          ]);
        }

        // Link to the Person's Accounts in this Unix Cluster
        $accountLinks = [];

        foreach($personalAccounts[$entity->person_id] ?? [] as $accountId => $username) {
          $accountLinks[] = $this->Html->link(
            $username,
            ['plugin' => 'UnixCluster', 'controller' => 'UnixClusterAccounts', 'action' => 'edit', $accountId]
          );
        }

        if(!empty($accountLinks)) {
          $ret = __d('unix_cluster', 'typepair', [
            $ret,
            __d('unix_cluster', 'information.UnixClusterGroups.accounts', [implode(', ', $accountLinks)])
          ]);
        }
      } else {
        $ret = h(__d('unix_cluster', 'enumeration.UnixClusterGroupOriginEnum.' . $origin));
      }

      return $ret;
    }
  ],
  'groupname' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.groupname.col', [$typeName($unixCluster->groupname_type ?? null)]),
    'function' => function($entity) use ($describe) {
      $d = $describe($entity);

      if($d['groupname'] === null) {
        return h(__d('unix_cluster', 'information.UnixClusterGroups.missing'));
      }

      return h($d['groupname']);
    }
  ],
  'gid' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.gid.col', [$typeName($unixCluster->gid_type ?? null)]),
    'function' => function($entity) use ($describe) {
      $d = $describe($entity);

      if($d['gid'] === null) {
        return h(__d('unix_cluster', 'information.UnixClusterGroups.missing'));
      }

      $ret = h($d['gid']);

      if(!$d['gid_valid']) {
        $ret = __d('unix_cluster', 'typepair', [
          $ret,
          h(__d('unix_cluster', 'information.UnixClusterGroups.invalid'))
        ]);
      }

      return $ret;
    }
  ],
  'members' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.members'),
    'function' => function($entity) use ($memberCounts) {
      return $this->Html->link(
        (string)($memberCounts[$entity->group_id] ?? 0),
        [
          'plugin'     => null,
          'controller' => 'group-members',
          'action'     => 'index',
          '?'          => ['group_id' => $entity->group_id]
        ]
      );
    }
  ],
  'usable' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterGroups.usable'),
    'function' => function($entity) use ($describe) {
      $d = $describe($entity);

      return h(__d('unix_cluster', $d['usable']
                                   ? 'information.UnixClusterGroups.usable'
                                   : 'information.UnixClusterGroups.unusable'));
    }
  ]
];

$subnav = [
  'tabs' => ['Clusters', 'UnixCluster.UnixClusters', 'UnixCluster.UnixClusterGroups', 'UnixCluster.UnixClusterAccounts'],
  'action' => [
    'Clusters' => ['edit'],
    'UnixCluster.UnixClusters' => ['edit', 'view'],
    'UnixCluster.UnixClusterGroups' => ['index'],
    'UnixCluster.UnixClusterAccounts' => ['index']
  ],
  'counter' => ['UnixCluster.UnixClusterGroups', 'UnixCluster.UnixClusterAccounts']
];
