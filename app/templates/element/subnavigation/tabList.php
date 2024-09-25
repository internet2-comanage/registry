<?php
/**
 * COmanage Registry Tab Subnav Element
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

$curAction = $this->request->getParam('action');
$curController = $this->request->getParam('controller');
$entityName = \Cake\Utility\Inflector::singularize($vv_subnavigation_tableName);

extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$curId = $vv_person_id
  ?? $this->request->getQuery($vv_primary_link)
  ?? $vv_obj->id
  ?? end($vv_bc_title_links[0]['target']);

// For top-level nav while in edit pages.
$linkFilter = match ($entityName) {
  'person' => ['person_id' => $curId],
  'group' => ['group_id' => $curId],
  'enrollment_flow' => ['enrollment_flow_id' => $curId],
  default => [$vv_primary_link => $curId]
};
?>

<?php foreach($vv_subnavigation_tabs as $tab): ?>
  <li class="nav-item">
    <?php
    // Calculate Tab Title
    // The edit/view Tab is always a configure tab
    $tabLanguageResource = in_array('index', $vv_subnavigation_action[$tab], true) ? 'controller' : 'Properties';
    $tabTitleOptions = ['title' => __d($tabLanguageResource, $tab, [99])];

    // Insert Counter Badge if applicable
    if(isset($vv_subnavigation_counter)
      && in_array($tab, $vv_subnavigation_counter, true)
    ) {
      $tabTitleOptions['model'] = \Cake\Utility\Inflector::tableize(\Cake\Utility\Inflector::singularize($tab));
      $tabTitleOptions['where'] = $linkFilter;
    }

    // Construct Element Title
    $title = $this->element('subnavigation/tabTitle', $tabTitleOptions);

    // Construct Target URL
    // Only one group of actions is allowed under the subnavigation. For example:
    // - view/edit but not index
    // - index but not view/edit
    // todo: we do not take into account readonly flag.
    $url = [ 'controller' => $tab, 'action' => $vv_subnavigation_action[$tab][0]];
    if(in_array('index', $vv_subnavigation_action[$tab], true)) {
      $url['?'] = $linkFilter;
    } else {
      $url[] = $curId;
    }

    // Calculate Tab Style Class(es)
    $linkClass = ($tab === $curController) ? 'nav-link active' : 'nav-link';

    // Import <a> element in the DOM
    print $this->Html->link($title, $url, ['class' => $linkClass, 'escape' => false]);
    ?>
  </li>
<?php endforeach; ?>