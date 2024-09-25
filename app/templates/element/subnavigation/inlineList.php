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

use Cake\Utility\Inflector;

$curAction = $this->request->getParam('action');
$curController = $this->request->getParam('controller');
$entityName = Inflector::singularize($vv_subnavigation_tableName);
$foreignKey = Inflector::underscore($entityName) . '_id';

extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$curId = $this->request->getQuery($vv_primary_link)
  ?? $vv_obj->id
  ?? end($vv_bc_title_links[0]['target']);

$primaryLinkClass = Inflector::camelize(Inflector::pluralize(substr($vv_primary_link, 0, strlen($vv_primary_link)-3)));

?>

<?php foreach($vv_subnavigation_nested['tabs'] as $inlineTab): ?>
  <li class="list-inline-item">
    <?php
    // Calculate Tab Title
    // The edit/view Tab is always a `configure` tab
    $tabLanguageKey = in_array('index', $vv_subnavigation_nested['action'][$inlineTab], true) ? $inlineTab : 'Properties';
    $tabTitleOptions = ['title' => __d('controller', $tabLanguageKey, [99])];

    $linkFilter = $this->Tab->getLinkFilter($inlineTab, $curId);
    $tabToTableName = Inflector::tableize(Inflector::singularize($inlineTab));

    // Insert Counter Badge if applicable
    if(isset($vv_subnavigation_nested['counter'])
      && in_array($inlineTab, $vv_subnavigation_nested['counter'], true)
    ) {
      $tabTitleOptions['model'] = $tabToTableName;
      $tabTitleOptions['where'] = $linkFilter;
    }

    // Construct Element Title
    $title = $this->element('subnavigation/tabTitle', $tabTitleOptions);

    // Construct Target URL
    // todo: we do not take into account readonly flag.
    $url = [ 'controller' => $inlineTab, 'action' => $vv_subnavigation_nested['action'][$inlineTab][0]];
    if(in_array('index', $vv_subnavigation_nested['action'][$inlineTab], true)) {
      $url['?'] = $linkFilter;
    } else {
      $url[] = $curId;
    }

    // Calculate Tab Style Class(es)
    $linkClass = ($inlineTab === $curController) ? 'nav-link active' : 'nav-link';

    // Import <a> element in the DOM
    print $this->Html->link($title, $url, ['class' => $linkClass, 'escape' => false]);
    ?>
  </li>
<?php endforeach; ?>