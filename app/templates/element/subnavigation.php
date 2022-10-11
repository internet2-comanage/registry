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
*/

$linkFilter = [];
$curId = NULL;

if(!empty($vv_primary_link) && !empty($this->request->getQuery($vv_primary_link))) {
  // This will work for most index views
  $curId = $this->request->getQuery($vv_primary_link);
  $linkFilter = [$vv_primary_link => $curId];
} elseif (!empty($vv_obj)) {
  // This will work for most edit views
  // XXX we might produce the $vv_primary_link for edit views so this approach could be deprecated
  $curId = $vv_obj->id;
  if(!empty($vv_primary_link_id)) {
    $curId = $vv_primary_link_id;
  }
  if ($name == 'person') {
    $linkFilter = ['person_id' => $curId];
  }
  if ($name == 'group') {
    $linkFilter = ['group_id' => $curId];
  }
}
?>

<nav id="cm-<?= $name ?>-subnav-tabs" class="cm-subnav-tabs">
  <ul class="nav nav-tabs">

    <?php if ($name == 'person'): ?>
      <!-- Person Subnavigation -->
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'properties') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('controller', 'Properties', [99]),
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
          $linkClass = ($active == 'attributes') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('menu', 'Attributes', [99]),
            [ 'controller' => 'names',
              'action' => 'index',
              '?' => $linkFilter
            ],
            ['class' => $linkClass]
          );
        ?>
      </li>
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'person_roles') ? 'nav-link active' : 'nav-link';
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
          $linkClass = ($active == 'external_identities') ? 'nav-link active' : 'nav-link';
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
    <?php endif; ?>
    
    <?php if ($name == 'group'): ?>
      <!-- Group Subnavigation -->
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'properties') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('controller', 'Properties', [99]),
            [ 'controller' => 'groups',
              'action' => 'edit',
              $curId
            ],
            ['class' => $linkClass]
          );
        ?>
      </li>
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'members') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('controller', 'Members', [99]),
            [ 'controller' => 'group_members',
              'action' => 'index',
              '?' => $linkFilter
            ],
            ['class' => $linkClass]
          ); 
        ?>
      </li>
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'owners') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('controller', 'Owners', [99]),
            [ 'controller' => 'group_owners',
              'action' => 'index',
              '?' => $linkFilter
            ],
            ['class' => $linkClass]
          );
        ?>
      </li>
      <li class="nav-item">
        <?php
          $linkClass = ($active == 'nestings') ? 'nav-link active' : 'nav-link';
          print $this->Html->link(
            __d('controller', 'Nestings', [99]),
            [ 'controller' => 'group_nestings',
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

<?php if(!empty($subActive)): ?>
  <nav id="cm-<?= $name ?>-subnav-links" class="cm-subnav-links">
    <ul class="list-inline">
      <?php if ($name == 'person'): ?>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'names') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'Names', [99]),
              [ 'controller' => 'names',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
           );
          ?>
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'email_addresses') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'EmailAddresses', [99]),
              [ 'controller' => 'email_addresses',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
            );
          ?>  
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'identifiers') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'Identifiers', [99]),
              [ 'controller' => 'identifiers',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
            );
          ?>
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'ad_hoc_attributes') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'AdHocAttributes', [99]),
              [ 'controller' => 'ad_hoc_attributes',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
            );
          ?>
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'addresses') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'Addresses', [99]),
              [ 'controller' => 'addresses',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
            );
          ?>
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'telephone_numbers') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'TelephoneNumbers', [99]),
              [ 'controller' => 'telephone_numbers',
                'action' => 'index',
                '?' => $linkFilter
              ],
              ['class' => $linkClass]
            );
          ?>
        </li>
        <li class="list-inline-item">
          <?php
            $linkClass = ($subActive == 'urls') ? 'nav-link active' : 'nav-link';
            print $this->Html->link(
              __d('controller', 'Urls', [99]),
              [ 'controller' => 'urls',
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
<?php endif; ?>