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
use App\Lib\Util\TableUtilities;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\View\Helper;

class TabHelper extends Helper
{
  /**
   * @var string|null
   */
  private ?string $pluginName;

  /**
   * @var string|null
   */
  private ?string $association;

  /**
   * Only one group of actions is allowed under the subnavigation. For example:
   * - view/edit but not index
   * - index but not view/edit
   * todo: we do not take into account readonly flag.
   *
   * @param   string      $tab
   * @param   string|int  $curId
   * @param   bool        $isNested
   *
   * @return array
   */
  public function constructLinkUrl(string $tab, string|int $curId, bool $isNested = false): array
  {
    $vv_sub_nav_attributes = $this->getView()->get('vv_sub_nav_attributes');
    $vv_subnavigation_action = $isNested ?
      $vv_sub_nav_attributes['nested']['action']
      : $vv_sub_nav_attributes['action'];
    $linkFilter = $this->getLinkFilter($tab, $curId);

    $modelName = $tab;
    $controller = $modelName;
    $plugin = null;

    $action = $vv_subnavigation_action[$tab][0] ?? null;
    if(str_contains($tab, '.Plugin')) {
      $modelName = $this->retrievePluginName($tab, (int)$curId);
      [$plugin, $controller] = explode('.', $modelName);
      $this->setPluginName($modelName);
    } else if (str_contains($tab, '.Hierarchy')) {
      $modelName = $this->retrievePluginName($tab, (int)$curId);
      [$plugin, ] = explode('.', $modelName);
      foreach ($this->getHasManyAssociationModels($modelName) as $association) {
        [$plugin, $controller] = explode('.', $association);
        break;
      }
    } else if (str_contains($tab, '@action')) {
      // We have a plugin path
      [$controller,] = explode('@', $modelName);
      [, $action] = explode('.', $modelName);
    } else if (str_contains($tab, '.')) {
      // We have a plugin path
      [$plugin, $controller] = explode('.', $modelName);
    }

    // XXX Even though we use the model name above, here we need to use the tab name
    //     since we want to access the configuration. As a result we want the actual configuration
    //     and not the plugin name we calculated above
    $url = [
      'plugin' => $plugin,
      'controller' => $controller,
      'action' => $action
    ];

    if (
      $action === 'index'
      && \in_array('index', $vv_subnavigation_action[$tab], true)
    ) {
      $url['?'] = $linkFilter;
    } else {
      $url[] = $curId;
    }

    return $url;
  }

  /**
   * Calculate the link Class
   *
   * @param   string  $tab
   * @param   bool    $isNested
   *
   * @return string
   */
  public function getLinkClass(string $tab, bool $isNested = false): string
  {
    $vv_sub_nav_attributes = $this->getView()->get('vv_sub_nav_attributes');

    $curController = $this->getView()->getRequest()->getParam('controller');
    $curAction = $this->getView()->getRequest()->getParam('action');
    $plugin = $this->getView()->getPlugin();
    $fullModelName = $curController;
    if(isset($plugin)) {
      $fullModelName = "{$plugin}.{$curController}";
    }
//    $associationDepth = 0;
//    $isParent = $this->tabBelongsToModelPath($tab, $fullModelName, $associationDepth);

    // The list of Nested models is in order. Which means that the first tab is always the parent and the one
    // that will be set as active
    $parentModelForNested = $vv_sub_nav_attributes['nested']['tabs'][0] ?? 0;

    // Calculate Tab Style Class(es)
    return match(true) {
      // Matches the tab to the current controller. It addresses the simple subnavigation
      // The fullModelName can either be a simple Model or a Plugin with the path.
      $tab === $fullModelName && \in_array($curAction, ['index', 'edit', 'view']),
      // Always mark active the parent Tab
      !$isNested && $parentModelForNested !== null && $tab === $parentModelForNested,
      // Matches the action tab links, e.g. FileSource/search
      $tab === "{$curController}@action.{$curAction}" => 'nav-link active',
      default => 'nav-link'
    };
  }

  /**
   * Check the belongsTo tree hierarchy
   *
   * @param   string  $tab
   * @param   string  $modelFullName
   * @param   int     $depth
   *
   * @return bool
   */
  public function tabBelongsToModelPath(string $tab, string $modelFullName, int &$depth = 0): bool
  {
    $model = TableRegistry::getTableLocator()->get($modelFullName);
    // We'll start by obtaining the set of models directly associated with the CO model.
    $associations = $model->associations();

    $depth++;
    foreach($associations->getByType(['belongsTo', 'belongsToMany']) as $ta) {
      if($ta->getClassName() === $tab) {
        return true;
      }
      return $this->tabBelongsToModelPath($tab, $ta->getClassName(), $depth);
    }

    return false;
  }

  /**
   * Calculate the ID for the tab link
   *
   * @param   string|null  $tabName
   * @param   bool         $isNested
   *
   * @return int
   */
  public function getCurrentId(string $tabName = null, bool $isNested = false): int
  {
    $vv_obj = $this->getView()->get('vv_obj');
    $vv_primary_link = $this->getView()->get('vv_primary_link');
    $vv_bc_title_links = $this->getView()->get('vv_bc_title_links');
    $request = $this->getView()->getRequest();
    $curController = $request->getParam('controller');
    $vv_sub_nav_attributes = $this->getView()->get('vv_sub_nav_attributes');
    $tab_actions = !$isNested ? $vv_sub_nav_attributes['action'] :  $vv_sub_nav_attributes['nested']['action'];
    $tabs = !$isNested ? $vv_sub_nav_attributes['tabs'] :  $vv_sub_nav_attributes['nested']['tabs'];

    $tid = $request->getQuery($vv_primary_link)
      ?? $vv_obj->id
      ?? end($vv_bc_title_links[0]['target']);

    // Get the ids of all the associated Model records
    $results = [];
    if ($request->getQuery($vv_primary_link) !== null) {
      TableUtilities::treeTraversalFromPrimaryLink($vv_primary_link, (int)$tid, $results, );
    } else {
      TableUtilities::treeTraversalFromId($curController, (int)$tid, $results);
    }

    $tabAction = !empty($tab_actions[$tabName][0]) ? $tab_actions[$tabName][0] : null;

    if (
      $tabAction === null
      && str_contains($tabName, '@action')
    ) {
      return (int)$results[ $tabs[0] ];
    } else if(
      !$isNested
      && ($tabAction === 'index' || $curController !== $tabName)
      && \in_array($tabName, $tabs, true)
    ) {
      return (int)$results[ $tabs[0] ];
    } else if (
      !$isNested
      && ($tabAction !== 'index' || $curController === $tabName)
      && \in_array($tabName, $tabs, true)
    ) {
      return (int)$tid;
    }

    return (int)$tid;
  }



  /**
   * Check the belongsTo tree hierarchy
   *
   * @param   string  $modelName
   *
   * @return \Generator
   */
  public function getHasManyAssociationModels(string $modelName): \Generator
  {
    $model = TableRegistry::getTableLocator()->get($modelName);
    // We'll start by obtaining the set of models directly associated with the CO model.
    $associations = $model->associations();

    foreach($associations->getByType(['hasMany', 'hasOne']) as $ta) {
      $this>$this->setAssociation($ta->getClassName());
      yield $ta->getClassName();
    }
  }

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
    $vv_sub_nav_attributes    = $this->getView()->get('vv_sub_nav_attributes');
    $subnav_tabs    = $vv_sub_nav_attributes['tabs'];
    $subnav_allowed_actions    = $vv_sub_nav_attributes['action'];
    $vv_action      = $this->getView()->get('vv_action');
    $fullModelsName = $tab;
    $modelName      = $tab;
    $curController  = $this->getView()->getRequest()->getParam('controller');

    // We have two use cases. The first one is for the Core models and the second one is for the
    // plugins. In case we have a plugin we need to retrieve the name from the database
    if(str_contains($tab, '.Plugin')) {
      $modelName = $this->retrievePluginName($tab, (int)$curId);
      $this->setPluginName($modelName);
      $fullModelsName = $modelName;
    } else if (str_contains($tab, '.Hierarchy')) {
      $modelName = $this->retrievePluginName($tab, (int)$curId);
      [$plugin, ] = explode('.', $modelName);
      foreach ($this->getHasManyAssociationModels($modelName) as $association) {
        $fullModelsName = $association;
        break;
      }
    } else if(str_contains($tab, '@action')) {
      [$modelName, ] = explode('@', $tab);
      $fullModelsName = $modelName;
    } else if(str_contains($tab, '.')) {
      [$plugin, $modelName] = explode('.', $tab);
    }

    $modelsTable = TableRegistry::getTableLocator()->get($fullModelsName);
    $primary_link_list = $modelsTable->getPrimaryLinks();
    $primary_link = null;
    if(count($primary_link_list) > 1) {
      $primary_link = collection($primary_link_list)
        ->filter(function($link) use ($subnav_tabs) {
          $linkToClass = StringUtilities::foreignKeyToClassName($link);
          return \in_array($linkToClass, $subnav_tabs, true);
        })->first();
    } else if (\is_array($primary_link_list) && !empty($primary_link_list)) {
      $primary_link = $primary_link_list[0];
    }

    $foreignKey = StringUtilities::classNameToForeignKey($modelName);

    // - If the primary link is the co_id, it means this is a root element. As a result, we will construct
    //   the link filter key from the controller itself.
    // - The action the endpoint url action is edit, and we allow edit for this sub-navigation element we will
    //   return the id instead of any foreign key
    // - We will fallback to the primary link directly.
    return match(true) {
      $fullModelsName === $curController
      && $vv_action === 'edit'
      && \in_array($vv_action, $subnav_allowed_actions[$fullModelsName], true)  => ['id' => $curId],
      $primary_link === 'co_id'                                                 => [$foreignKey => $curId],
      default                                                                   => [$primary_link => $curId]
    };
  }

  /**
   * @return string|null
   */
  public function getPluginName(): ?string
  {
    return $this->pluginName;
  }

  /**
   * @param   string|null  $pluginName
   *
   * @return void
   */
  public function setPluginName(?string $pluginName): void
  {
    $this->pluginName = $pluginName;
  }

  /**
   * Get the plugin name from the database
   *
   * @param   string  $tab
   * @param   int     $curId
   *
   * @return string
   */
  public function retrievePluginName(string $tab, int $curId): string
  {
    // Get the name of the Core Model
    [$coreModel, $dummy] = explode('.', $tab);
    $ModelTable = TableRegistry::getTableLocator()->get($coreModel);
    $response = $ModelTable
      ->find()
      ->select(['plugin'])
      ->where(['id' => $curId])
      ->first();

    return $response?->plugin;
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

  /**
   * @return string|null
   */
  public function getAssociation(): ?string
  {
    return $this->association;
  }

  /**
   * @param   string|null  $association
   *
   * @return void
   */
  public function setAssociation(?string $association): void
  {
    $this->association = $association;
  }
}