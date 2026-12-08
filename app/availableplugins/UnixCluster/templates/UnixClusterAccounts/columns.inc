<?php
/**
 * COmanage Registry Unix Cluster Accounts Index Columns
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

// Identifier values are looked up the same way as for Unix Cluster Groups
// (active Identifiers of the configured Type only)
$UnixClusterGroups = TableRegistry::getTableLocator()->get('UnixCluster.UnixClusterGroups');

$unixCluster = $vv_unix_cluster ?? null;

$typeName = function($type) {
  return !empty($type->display_name)
         ? $type->display_name
         : __d('unix_cluster', 'information.UnixClusters.derivation.unset');
};

// Compare an Account value with the Person Identifier it is derived from. Values
// are only derived when the Account is created (and kept in sync in Full Sync
// Mode), so a difference is noted rather than treated as an error.
$sourceNote = function($entity, string $value, ?int $typeId, $type) use ($UnixClusterGroups, $typeName): ?string {
  $current = $UnixClusterGroups->groupIdentifierValue($entity->person->identifiers ?? [], $typeId);

  if($current === null) {
    return __d('unix_cluster', 'information.UnixClusterAccounts.source.missing', [$typeName($type)]);
  }

  if($current !== $value) {
    return __d('unix_cluster', 'information.UnixClusterAccounts.source.differs', [$typeName($type), $current]);
  }

  return null;
};

$indexColumns = [
  'username' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterAccounts.username'),
    'sortable' => true,
    'function' => function($entity) use ($sourceNote, $unixCluster) {
      $link = $this->Html->link(
        $entity->username,
        ['plugin' => 'UnixCluster', 'controller' => 'UnixClusterAccounts', 'action' => 'edit', $entity->id]
      );
      $note = $sourceNote($entity, (string)$entity->username, $unixCluster->username_type_id ?? null, $unixCluster->username_type ?? null);

      return $note !== null
        ? __d('unix_cluster', 'typepair', [$link, h($note)])
        : $link;
    }
  ],
  'person_id' => [
    'type' => 'closure',
    'label' => __d('controller', 'People', [1]),
    'function' => function($entity) {
      if(empty($entity->person)) {
        return h(__d('unix_cluster', 'information.UnixClusterGroups.person_missing'));
      }

      return $this->Html->link(
        $entity->person->primary_name->full_name ?? (string)$entity->person_id,
        ['plugin' => null, 'controller' => 'people', 'action' => 'edit', $entity->person_id]
      );
    }
  ],
  'uid' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterAccounts.uid'),
    'sortable' => true,
    'function' => function($entity) use ($sourceNote, $unixCluster) {
      $uid = h((string)$entity->uid);
      $note = $sourceNote($entity, (string)$entity->uid, $unixCluster->uid_type_id ?? null, $unixCluster->uid_type ?? null);

      return $note !== null
        ? __d('unix_cluster', 'typepair', [$uid, h($note)])
        : $uid;
    }
  ],
  'home_directory' => [
    'type' => 'echo',
    'label' => __d('unix_cluster', 'field.UnixClusterAccounts.home_directory')
  ],
  'primary_group_id' => [
    'type' => 'closure',
    'label' => __d('unix_cluster', 'field.UnixClusterAccounts.primary_group_id'),
    'function' => function($entity) use ($UnixClusterGroups, $unixCluster) {
      if(empty($entity->primary_group)) {
        return h(__d('unix_cluster', 'information.UnixClusterGroups.missing'));
      }

      $ret = $this->Html->link(
        $entity->primary_group->name,
        ['plugin' => null, 'controller' => 'groups', 'action' => 'edit', $entity->primary_group->id]
      );

      // The GID provisioned for the Primary Group comes from its Identifiers
      $gid = $UnixClusterGroups->groupIdentifierValue($entity->primary_group->identifiers ?? [], $unixCluster->gid_type_id ?? null);

      $gidNote = $gid !== null
        ? __d('unix_cluster', 'information.UnixClusterAccounts.gid', [$gid])
        : __d('unix_cluster', 'information.UnixClusterAccounts.gid.missing');

      $ret = __d('unix_cluster', 'typepair', [$ret, h($gidNote)]);

      if(!$UnixClusterGroups->isMapped((int)$entity->unix_cluster_id, (int)$entity->primary_group_id)) {
        $ret = __d('unix_cluster', 'typepair', [
          $ret,
          h(__d('unix_cluster', 'information.UnixClusterAccounts.primary_group.unmapped'))
        ]);
      }

      return $ret;
    }
  ],
  'status' => [
    'type' => 'enum',
    'plugin' => 'UnixCluster',
    'class' => 'UnixClusterAccountStatusEnum',
    'sortable' => true
  ],
  'sync_mode' => [
    'type' => 'enum',
    'plugin' => 'UnixCluster',
    'class' => 'UnixClusterSyncModeEnum'
  ]
];

// Accounts belong to a Person, so they can only be added for a specific Person
$suppressAddLink = true;
$topLinks = [];

if(!empty($vv_selected_person)) {
  $topLinks[] = [
    'icon'  => 'Add',
    'order' => 'Add',
    'label' => __d('operation', 'add.a', [__d('unix_cluster', 'controller.UnixClusterAccounts', [1])]),
    'link'  => [
      'plugin' => 'UnixCluster',
      'controller' => 'UnixClusterAccounts',
      'action' => 'add',
      '?' => ['person_id' => $vv_selected_person['id']]
    ]
  ];
}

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
