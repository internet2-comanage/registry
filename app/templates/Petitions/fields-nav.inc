<?php
/**
<<<<<<<< HEAD:app/templates/Petitions/fields-nav.inc
 * COmanage Registry Petition Links
========
 * COmanage Registry Tab Trait
>>>>>>>> 9a427e22 (feature-cfm31-subnavigation (#217)):app/src/Lib/Traits/TabTrait.php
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

<<<<<<<< HEAD:app/templates/Petitions/fields-nav.inc
$topLinks = [
  [
    'icon'  => 'resume',
    'order' => 'Default',
    'label' => __d('operation', 'resume'),
    'link'  => [
      'action' => 'resume',
      $vv_obj->id
    ]
  ]
]; 
========
declare(strict_types = 1);

namespace App\Lib\Traits;

trait TabTrait
{
  /**
   * Tabs configuration
   *
   * @var array
   */
  private array $tabsConfig = [];

  /**
   * @return array
   */
  public function getTabsConfig(): array
  {
    return $this->tabsConfig;
  }

  /**
   * @param   array  $tabsConfig
   *
   * @return void
   */
  public function setTabsConfig(array $tabsConfig): void
  {
    $this->tabsConfig = $tabsConfig;
  }

}
>>>>>>>> 9a427e22 (feature-cfm31-subnavigation (#217)):app/src/Lib/Traits/TabTrait.php
