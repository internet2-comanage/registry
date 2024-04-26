<?php
/**
 * COmanage Registry Unordered List Element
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

// Make the element configuration available downstream
// XXX Even though we pass the parameters to the view globally
//     they only live in the context of this element and its ancestors
// XXX Unfortunately CAKEPHP doe not create a viewvar space for the element
//     parameters. As a result we do not know which one is which unles we:
//     - add a prefix and create a namespace
//     - wrap them in an array.
//     We choose the latter.
foreach($arguments as $key => $value) {
  $this->set($key, $value);
}
$this->set('vv_field_arguments', $arguments);

// Additional classes calculation
$classes = '';
// XXX Even though i set the view vars above i can not access their values here/yet.
if(in_array($this->Fieeld->getFieldType($arguments['fieldName']), ['date', 'datetime', 'timestamp'])) {
  $classes .= 'fields-datepicker ';
}

?>

<li class="<?= $classes ?>">
  <?= $this->element('form/fieldDiv')?>
</li>
