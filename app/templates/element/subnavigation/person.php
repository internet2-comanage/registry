<?php
/**
 * COmanage Registry Person Subnav Element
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

// Simplify our tests for roles and external identifiers
$curController = $this->request->getParam('controller');
$curAction = $this->request->getParam('action');
extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$isExternalId = ($vv_primary_link == 'external_identity_id'
  || $vv_primary_link == 'external_identity_role_id'
  || $vv_primary_link == 'external_identity_source_id'
  || ($curController == 'ExternalIdentities' && ($curAction === 'edit' || $curAction === 'view'))
  || ($curController == 'ExternalIdentityRoles' && ($curAction === 'edit' || $curAction === 'view')));
$isPersonRole = ($vv_primary_link === 'person_role_id'
  || ($curController === 'PersonRoles' && ($curAction === 'edit' || $curAction === 'view')));
// Determine active tab. This logic is necessitated by MVEAs (that are displayed in multiple contexts).
$isCanvasTab = ($vv_subnavigation_active === 'canvas');
$isPersonTab = ($vv_subnavigation_active == 'person'  && !$isPersonRole  && !$isExternalId);
$isRolesTab = ($vv_subnavigation_active == 'person_roles' || ($isPersonRole && !$isExternalId));
$isExternalIdentitiesTab = ($vv_subnavigation_active === 'external_identities' || $isExternalId);
$isGroupsTab = $vv_subnavigation_active == 'groups';

$vv_subnavigation_flashArgs = $vv_subnavigation_flashArgs ?? [];
$curController = $this->request->getParam('controller');
$navController = $curController;

$curId = $vv_person_id
  ?? $this->request->getQuery($vv_primary_link)
  ?? $vv_obj->id
  ?? end($vv_bc_title_links[0]['target']);

// For top-level nav while in edit pages.
$linkFilter = match ($vv_subnavigation_name) {
  'person' => ['person_id' => $curId],
  'group' => ['group_id' => $curId],
  'enrollment_flow' => ['enrollment_flow_id' => $curId],
  default => [$vv_primary_link => $curId]
};

?>

<li class="nav-item">
  <?php
  $linkClass = $isPersonTab ? 'nav-link active' : 'nav-link';
  print $this->Html->link(
    __d('controller', 'People', [1]),
    [ 'controller' => 'people',
      'action' => 'edit',
      $curId
    ],
    ['class' => $linkClass]
  );
  ?>
</li>
<li class="nav-item">
  <?php
  $linkClass = $isRolesTab ? 'nav-link active' : 'nav-link';
  print $this->Html->link(
    __d('controller', 'PersonRoles', [99]),
    [ 'controller' => 'person_roles',
      'action' => 'index',
      '?' => $linkFilter
    ],
    ['class' => $linkClass]
  );
  ?>
</li>
<li class="nav-item">
  <?php
  $linkClass = $isExternalIdentitiesTab ? 'nav-link active' : 'nav-link';
  print $this->Html->link(
    __d('controller', 'ExternalIdentities', [99]),
    [ 'controller' => 'external-identities',
      'action' => 'index',
      '?' => $linkFilter
    ],
    ['class' => $linkClass]
  );
  ?>
</li>