<?php
/**
 * COmanage Registry Sub Navigation second level Element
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

$curController = $this->request->getParam('controller');
$curAction = $this->request->getParam('action');
extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$isExternalId = ($vv_primary_link == 'external_identity_id'
  || $vv_primary_link == 'external_identity_role_id'
  || $vv_primary_link == 'external_identity_source_id'
  || ($curController == 'ExternalIdentities' && ($curAction == 'edit' || $curAction == 'view'))
  || ($curController == 'ExternalIdentityRoles' && ($curAction == 'edit' || $curAction == 'view')));

if(!$isExternalId) {
  return;
}

$isExternalIdRole = ($vv_primary_link === 'external_identity_role_id' || ($curController === 'ExternalIdentityRoles' && ($curAction === 'edit' || $curAction === 'view')));

$curId = $vv_person_id ?? $this->request->getQuery($vv_primary_link) ?? $vv_obj->id ?? end($vv_bc_title_links[0]['target']);
// For top-level nav while in edit pages.
$linkFilter = match ($vv_subnavigation_name) {
  'person' => ['person_id' => $curId],
  'group' => ['group_id' => $curId],
  'enrollment_flow' => ['enrollment_flow_id' => $curId],
  default => [$vv_primary_link => $curId]
};

// Second Level Subnavigation Links
$parentId = $curId;
$curId = $this->request->getQuery($vv_primary_link);
if(!empty($vv_subnavigation_subTabsId)) {
  $curId = $vv_subnavigation_subTabsId;
} elseif(!empty($vv_ei_id)) {
  $curId = $vv_ei_id;
  $linkFilter = ['external_identity_id' => $curId];
} elseif(!empty($vv_obj)) {
  $curId = $vv_obj->id;
  $linkFilter = ['external_identity_id' => $curId];
}

?>



<nav id="cm-<?= $vv_subnavigation_name ?>-subnav-links" class="cm-subnav-links">
  <ul class="list-inline">
    <?php if($vv_subnavigation_name == 'person'): ?>
      <li class="list-inline-item">
        <?php
        // Properties
        $cc = 'external-identities';
        $cid = $curId;
        if(!empty($vv_ei_id)) {
          $cid = $vv_ei_id;
        }
        $linkClass = ($vv_subnavigation_subActive == 'properties') ? 'nav-link active' : 'nav-link';
        print $this->Html->link(
          __d('controller', 'Properties', [99]),
          [ 'controller' => $cc,
            'action' => 'view',
            $cid
          ],
          ['class' => $linkClass]
        );
        ?>
      </li>
      <li class="list-inline-item">
        <?php
        // External Identity Roles
        $linkClass = ($vv_subnavigation_subActive == 'external_identity_roles' ||  $isExternalIdRole) ? 'nav-link active' : 'nav-link';
        print $this->Html->link(
          __d('controller', 'ExternalIdentityRoles', [99]),
          [ 'controller' => 'external_identity_roles',
            'action' => 'index',
            '?' => $linkFilter
          ],
          ['class' => $linkClass]
        );
        ?>
      </li>
    <?php endif; ?>
  </ul>
</nav>