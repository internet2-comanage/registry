<?php
/**
<<<<<<<< HEAD:app/src/Lib/Traits/TabTrait.php
 * COmanage Registry Tab Trait
========
 * COmanage Registry Tab Subnav Element
>>>>>>>> 9a427e22 (feature-cfm31-subnavigation (#217)):app/templates/element/subnavigation/inlineList.php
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

<<<<<<<< HEAD:app/src/Lib/Traits/TabTrait.php
namespace App\Lib\Traits;

trait TabTrait
{
  /**
   * Tabs configuration
   *
   * @var array
   * @since  COmanage Registry v5.0.0
 */
  private array $tabsConfig = [];

  /**
   * Get the configuration for tabs based on the specified action.
   *
   * @param   string  $action  The action for which the tab configuration is requested.
   *
   * @return array The tab configuration for the specified action, or the entire tab configuration
   *                if the action is not specified or invalid.
   * @since  COmanage Registry v5.0.0
 */
  public function getTabsConfig(string $action): array
  {
    if(!empty($action) && !empty($this->tabsConfig[$action])) {
      return $this->tabsConfig[$action];
    }

    return $this->tabsConfig;
  }

  /**
   * @param   array  $tabsConfig
   *
   * @return void
   * @since  COmanage Registry v5.0.0
 */
  public function setTabsConfig(array $tabsConfig): void
  {
    $this->tabsConfig = $tabsConfig;
  }

}
========
$curAction = $this->request->getParam('action');
$curController = $this->request->getParam('controller');
$isNested = true;

extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$curId = $this->request->getQuery($vv_primary_link)
  ?? $vv_obj->id
  ?? end($vv_bc_title_links[0]['target']);
?>

<?php foreach($vv_subnavigation_nested['tabs'] as $tab): ?>
  <li class="list-inline-item">
    <?php
    // Construct Element Title
    $title = $this->element('subnavigation/tabTitle', compact('tab', 'curId', 'isNested'));
    // Construct Target URL
    $url = $this->Tab->constructLinkUrl($tab, $curId, $isNested);
    // Calculate Tab Style Class(es)
    $linkClass = $this->Tab->getLinkClass($tab, $isNested);
    // Import <a> element in the DOM
    print $this->Html->link($title, $url, ['class' => $linkClass, 'escape' => false]);
    ?>
  </li>
<?php endforeach; ?>
>>>>>>>> 9a427e22 (feature-cfm31-subnavigation (#217)):app/templates/element/subnavigation/inlineList.php
