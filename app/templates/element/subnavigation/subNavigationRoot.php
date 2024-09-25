<?php
/**
* COmanage Registry Subnavigation Tabs Element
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
*
* The subnavigation is structured in first, second, and third level blocks.
* Only External Identity Roles have a third-level of navigation.
* 
*/
use Cake\View\Helper;

if(empty($subNavAttributes)) {
  return;
}

$this->set('vv_sub_nav_attributes', $subNavAttributes);
extract($subNavAttributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

// $this->name = Models
$modelsName = $this->name;
$this->set('vv_subnavigation_modelsName', $modelsName);
// $tablename = models
$tableName = \Cake\Utility\Inflector::tableize(\Cake\Utility\Inflector::singularize($this->name));
$this->set('vv_subnavigation_tableName', $tableName);
?>

<div id="subnavigation">
  <div class="supertitle-container">
    <div class="supertitle">
      <?= $this->element('subnavigation/supertitle') ?>
      <?= $this->element('subnavigation/statusBadge') ?>
    </div>
  </div>

  <!-- Flash Messages are placed below supertitle when subnavigation exists. -->
  <?= $this->element('flash', $vv_subnavigation_flashArgs ?? []) ?>
  
  <!-- Top-Level Subnavigation Tabs -->  
  <nav id="cm-<?= $modelsName ?>-subnav-tabs" class="cm-subnav-tabs">
    <ul class="nav nav-tabs">
      <?= $this->element('subnavigation/tabList')
//      match ($vv_subnavigation_name) {
//        'person' => $this->element('subnavigation/person'),
//        'group' => $this->element('subnavigation/group'),
//        'enrollment_flow' => $this->element('subnavigation/enrollmentFlow'),
//        'plugin' => $this->element('subnavigation/plugin'),
//        default => ''
//      }
      ?>
    </ul>
  </nav>

  <?php
    if(!empty($vv_subnavigation_subActive)) {
      // Second Level Subnavigation Links
      print $this->element('subnavigation/subNavigationChild');
    }
  ?>
</div>
