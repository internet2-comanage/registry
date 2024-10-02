<?php
/**
 * COmanage Registry Supertitle Subnav Element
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

extract($vv_sub_nav_attributes, EXTR_PREFIX_ALL, 'vv_subnavigation');

$supertitle = match (true) {
  !empty($vv_subnavigation_tabsSupertitle)               => $vv_subnavigation_tabsSupertitle,
  !empty($vv_bc_parent_obj?->$vv_bc_parent_displayfield) => $vv_bc_parent_obj?->$vv_bc_parent_displayfield,
  !empty($vv_supertitle)                                 => $vv_supertitle,
  !empty($vv_obj->$vv_display_field)                     => $vv_obj->$vv_display_field,
  !empty($vv_primary_link_obj->name)                     => $vv_primary_link_obj->name,
  !empty($vv_bc_title_links)                             => $vv_bc_title_links[0]['label'],
  !empty($vv_title)                                      => $vv_title,
  default                                                => __d('information','global.title.none')
};

// This allows us to know that we have subnavigation in the
// Standard views (index.php, add-edit-view.php).
$this->set('hasSupertitle', true);

?>

<h1><?= $supertitle ?></h1>
