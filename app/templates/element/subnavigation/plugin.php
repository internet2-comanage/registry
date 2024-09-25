<?php
/**
 * COmanage Registry Plugin Subnav Element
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

$navController = $curController;
$curId = $this->request->getQuery($vv_primary_link) ?? $vv_obj->id ?? end($vv_bc_title_links[0]['target']);
if(
  $vv_subnavigation_active == 'plugin'
  && !empty($vv_primary_link_obj)
  && !empty($vv_primary_link_model)
) {
  $curId = $vv_primary_link_obj->id;
  $navController = $vv_primary_link_model;
} elseif(!empty($vv_primary_link_id)) {
  $curId = $vv_primary_link_id;
}

// these have been explicitly set in the $subnav array in fields-nav.inc, so just use them.
if(!empty($vv_subnavigation_tabsId) && !empty($vv_subnavigation_tabsController)) {
  $curId = $vv_subnavigation_tabsId;
  $navController = $vv_subnavigation_tabsController;
}

?>

<!-- General Plugin Configuration Subnavigation -->
<!-- Used for all plugins that have a parent object with a child plugin config -->
<li class="nav-item">
  <?php
  $linkClass = ($vv_subnavigation_active == 'properties') ? 'nav-link active' : 'nav-link';

  // Because we are in a plugin, the normal link() and build() functions want to
  // include the plugin path as part of the URL (and plugin => false cannot be used
  // with these functions like it can with references to resources). Pass a string instead.
  $navUrl = '/' . \Cake\Utility\Inflector::dasherize($navController) .
    ($curAction == 'view' ? '/view/' : '/edit/') . $curId;

  print $this->Html->link(
    __d('controller', 'Properties', [99]),
    $navUrl,
    ['class' => $linkClass]
  );
  ?>
</li>
<li class="nav-item">
  <?php
  $linkClass = ($vv_subnavigation_active == 'plugin') ? 'nav-link active' : 'nav-link';
  $navUrl = '/' . \Cake\Utility\Inflector::dasherize($navController) . '/configure/' . $curId;
  print $this->Html->link(
    __d('operation', 'configure.plugin'),
    $navUrl,
    ['class' => $linkClass]
  );
  ?>
</li>
<?php if(!empty($vv_subnavigation_topLinks)) {
  foreach ( $vv_subnavigation_topLinks as $tabLink) {
    if (!empty($vv_permissions[$tabLink['link']['action']]) || !empty($vv_permissions['edit'])) {
      $linkClass = match($vv_subnavigation_active) {
        $tabLink['link']['action'] => 'nav-link active',
        default => 'nav-link'
      };

      $navUrl = '/' . \Cake\Utility\Inflector::dasherize($navController) . '/search/' . $curId;
      $tabElement = $this->Html->link(
        $tabLink['label'],
        $tabLink['link'],
        ['class' => $linkClass]
      );
      ?>
      <li class="nav-item">
        <?= $tabElement ?>
      </li>
      <?php
    }
  }
}
?>

