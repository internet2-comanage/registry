<?php
/**
 * COmanage Registry Fields Set Description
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

use \Cake\Utility\Inflector;

// $attr: object

// Only optional attributes need the hint
if(!empty($attr->required)) {
  return;
}

$permitted_fields_list = [];
$permitted_fields_variable_name = 'permitted_fields_' . Inflector::underscore($attr->attribute);
if (!empty($cosettings[0][$permitted_fields_variable_name])) {
  $permitted_fields_list = explode(',', $cosettings[0][$permitted_fields_variable_name]);
}
// Address has no permitted fields configuration at CO level. We will get them from
// the model configuration
$supportedAttributes = $this->Petition->getSupportedEnrollmentAttribute($attr->attribute);
$modelTable = $this->Petition->getTable($supportedAttributes['mveaModel']);
if(empty($permitted_fields_list) && !empty($modelTable?->getPermittedFields())) {
  $permitted_fields_list = $modelTable->getPermittedFields();
}

$required_fields_list = [];
$validator = $modelTable->getValidator();
foreach($permitted_fields_list as $field) {
  if(!$validator->field($field)->isEmptyAllowed()) {
    $required_fields_list[] = Inflector::humanize($field);
  }
}

if(empty($required_fields_list)) {
  return;
}
?>

<div class="field-desc">
  <?= h(__d(
    'core_enroller',
    'information.AttributeCollectors.mvea_optional',
    [$attr->label, implode(', ', $required_fields_list)]
  )) ?>
</div>
