<?php
  /**
   * COmanage Registry Person Canvas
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
  
  $subnav = [
    'name' => 'person',
    'active' => 'canvas'
  ];
  
  $linkFilter = [];
  if(!empty($vv_primary_link) && !empty($this->request->getQuery($vv_primary_link))) {
    $linkFilter = [$vv_primary_link => $this->request->getQuery($vv_primary_link)];
  }
  
  $objId = null;
  if(!empty($vv_obj)) {
    $objId = $vv_obj->id;
  }
  
  // Person Attributes to display.
  $attributes = [
    'names',
    'email_addresses',
    'identifiers',
    'ad_hoc_attributes',
    'addresses',
    'telephone_numbers',
    'urls',
    'pronouns'
  ];
  
  // Count the number of widgets that will be displayed 
  $widgetCount = 0;
  foreach($attributes as $attr) {
    if(!empty($vv_obj[$attr])) {
      $widgetCount++;
    }
  }
  
?>

<div id="subnavigation">
  <?= $this->element('subnavigation', $subnav); ?>
</div>

<div id="person-canvas" class="co-cards">

  <!-- Person Attributes -->
  <div id="person-canvas-attributes-js" class="row row-cols-1 g-4 <?= ($widgetCount > 1) ? 'row-cols-md-2' : ''?>">
    <?php
      foreach($attributes as $attr) {
        if(!empty(($vv_obj[$attr]))) {
          print $this->element(
            'mveaJs',
            [
              'htmlId' => 'person-canvas-' . $attr . '-js',
              'parentId' => $objId,
              'mveaType' => $attr,
              'entityType' => 'person'
            ]
          );
        }
      }
    ?>
  </div>

  <!-- XXX Non-AJAX Approach: Keep the output below as a reference until the component approach above is complete. -->
  <hr>
  <!-- Person Attributes -->
  <div id="person-canvas-attributes" class="row row-cols-1 g-4 <?= ($widgetCount > 1) ? 'row-cols-md-2' : ''?>">
    <?php
      // Output each attribute card if attributes exist
      foreach($attributes as $attr) {
        if(!empty(($vv_obj[$attr]))) {
          print $this->element(
            'mvea',
            [
              'vv_obj' => $vv_obj,
              'mveaType' => $attr,
              'entityType' => 'person'
            ]
          );
        }
      }
    ?>
  </div>
  <!-- XXX End of Non-AJAX Approach: Keep the output below as a reference until the component approach above is complete. -->
  
  <!-- Person Roles -->
  <div id="person-canvas-roles" class="card">
    <div class="card-body">
      <h2 class="card-title">
        <?= $this->Html->link(
          __d('controller', 'PersonRoles', [99]),
          [ 'controller' => 'person_roles',
            'action' => 'index',
            '?' => ['person_id' => $objId]
          ]
        ); ?>
      </h2>
      <div class="card-text">
        <ul id="person-canvas-person_roles" class="fields data-list">
          <?php foreach($vv_obj['person_roles'] as $role): ?>
            <li class="field-data-container centered linked-row">
              <div class="field-data flex-column">
                <?= $this->Html->link(
                  !(empty($role['title'])) ? $role['title'] : __d('information','global.title.none'),
                  [ 'controller' => 'person_roles',
                    'action' => 'edit',
                    $role['id']
                  ],
                  ['class' => 'row-link']
                ); ?>
              </div>
              <div class="field-data flex-column">
                <?php if(!empty($role['cou'])): ?> 
                  <span class="cou">
                    <?= $role['cou']['name'] ?>
                  </span>
                <?php endif; ?>
              </div>
              <div class="field-data data-label">
                <?php if($role['status'] != 'A'): ?>
                  <?php if(in_array($role['status'], ['D','N','S','X','XP'])): ?>
                    <span class="mr-1 badge bg-danger">
                      <?= __d('enumeration', 'StatusEnum.' . $role['status']); ?>
                    </span>
                  <?php else: ?>
                    <span class="mr-1 badge bg-warning">
                      <?= __d('enumeration', 'StatusEnum.' . $role['status']); ?>
                    </span>
                  <?php endif; ?>    
                <?php endif; ?>
                <?php if(!empty($role['affiliation_type'])): ?>
                  <span class="mr-1 badge bg-light">
                    <?= !empty($role['affiliation_type']['display_name']) ? $role['affiliation_type']['display_name'] : $role['affiliation_type']['value'] ?>
                  </span>
                <?php endif; ?>
              </div>
              <div class="id-col"><?= __d('information', 'entity.id', [$role["id"]]); ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>
