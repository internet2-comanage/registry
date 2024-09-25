<?php
/**
 * COmanage Registry Tab Helper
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

namespace App\View\Helper;

use App\Lib\Util\StringUtilities;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\View\Helper;

class TabHelper extends Helper
{
  /**
   * Construct the link filter
   *
   * @param   string      $tab
   * @param   int|string  $curId
   *
   * @return int[]|string[]
   */
  public function getLinkFilter(string $tab, int|string $curId): array
  {
    $plugin = $this->getView()->getPlugin();
    $mainTabList = $this->getView()->get('vv_sub_nav_attributes')['tabs'];

    $fullModelsName = !empty($plugin) ? $plugin . '.' . $tab : $tab;
    $modelsTable = TableRegistry::getTableLocator()->get($fullModelsName);
    $primary_link = collection($modelsTable->getPrimaryLinks())
      ->filter(function($link) use ($mainTabList) {
        $linkToClass = StringUtilities::foreignKeyToClassName($link);
        return \in_array($linkToClass, $mainTabList, true);
      })->first();
    $foreignKey = StringUtilities::classNameToForeignKey($tab);

    // If the primary link is the co_id, it means this is a root element. As a result, we will construct
    // the link filter key from the controller itself. If not, we will get the primary link directly.
    return ($primary_link === 'co_id')
      ? [$foreignKey => $curId]
      : [$primary_link => $curId];
  }

  /**
   * Get reference to Model Table
   *
   * @param   string  $modelsName
   *
   * @return Table
   */
  public function getModelTableReference(string $modelsName): Table
  {
    return TableRegistry::getTableLocator()->get($modelsName);
  }

  /**
   * Select count(*)
   *
   * @param   string  $modelName       Model name in `group_members` format
   * @param   array   $whereClause     where clause array
   *
   * @return int
   */
  public function getModelTotalCount(string $modelName, array $whereClause): int
  {
    $modelsName = Inflector::camelize($modelName);
    $ModelTable = TableRegistry::getTableLocator()->get($modelsName);
    $count = $ModelTable->find()
                        ->where($whereClause)
                        ->count();

    return $count;
  }

  /**
   * Get Person Status by ID
   * @param   int  $personId
   *
   * @return string
   */
  public function getPersonStatus(int $personId): string
  {
    $peopleTable = TableRegistry::getTableLocator()->get('people');
    $response = $peopleTable
      ->find()
      ->select(['status'])
      ->where(['id' => $personId])
      ->first();

    return $response?->status;
  }
}