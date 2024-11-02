<?php
/**
 * COmanage Registry Attribute Fields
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

use \Cake\Utility\Inflector;

// This field is called attribute_type and not attribute_type_id because we want this
// to behave as a hidden value populated by the appropriate select, and we don't want
// Cake to implement foreign key automagic.
$mveaAutoPopulatedVariable = $attr->attribute . 'Types';
// Check if this mvea model supports types, if it does then render the attribute type
// dropdown list
$fieldLabel = 'Not found';
if ($this->get($mveaAutoPopulatedVariable) !== null) {
  $fieldLabel = $this->get($mveaAutoPopulatedVariable)[$attr->attribute_type]
    . ' '
    . Inflector::humanize(Inflector::underscore($attr->attribute));
}

$required_fields_variable_name = 'required_fields_' . Inflector::underscore($attr->attribute);
$permitted_fields_variable_name = 'permitted_fields_' . Inflector::underscore($attr->attribute);
$permitted_fields_list = [];
$required_fields_list = [];

if (!empty($cosettings[0][$permitted_fields_variable_name])) {
  $permitted_fields_list = explode(',', $cosettings[0][$permitted_fields_variable_name]);
}

// Required fields
// - first look at the enrollment flow level
// - if not set look at the co level
$required_fields = match(true) {
  // Enrollment Flow
  !empty($attr?->attribute_required_fields) => $attr?->attribute_required_fields,
  // Co Level
  !empty($cosettings[0][$required_fields_variable_name]) => $cosettings[0][$required_fields_variable_name],
  // XXX Do i need CMP level here?
  default => ''
};
// List of the required fields
$required_fields_list = explode(',', $required_fields);

// Address has not permitted fields configuration at CO level. And according to our design,
// the permitted fields are found in CoSettings. As a result, if we do not have any we need to get
// For all the attributes that have no
// permitted configuration at the CO level we will get all the fields that we support
$requiredDropDownListVar = $attr->attribute . 'RequiredFields';
if(empty($permitted_fields_list) && !empty($$requiredDropDownListVar)) {
  usort($$requiredDropDownListVar, static fn($a, $b) => count(explode(',', $a)) <=>  count(explode(',', $b)));
  $permitted_fields = end($$requiredDropDownListVar);
  $permitted_fields_list = collection(explode(',', $permitted_fields))->map(fn($value) => trim($value));
}

// Grouped fields
$groupedFieldsVar = $attr->attribute . 'GroupedFields';
$groupedFieldsArray = [];
if(!empty($$groupedFieldsVar)) {
  $groupedFieldsArray = collection(array_keys($$groupedFieldsVar))->map(static fn($fields) => explode(',', $fields))->toArray();
}
// Now that we have the permitted fields array and the grouped fields array, we need to put the permitted fields to groups

?>

<li class="fields-<?= $attr->attribute?>">
    <fieldset>
        <legend class="fieldset-<?= $attr->attribute?>">
          <?= $fieldLabel ?>
        </legend>
        <div class="fieldset-info">
        <?php
        if(!empty($groupedFieldsArray)) {
          include( $vv_template_path . DS . 'fieldset-group.inc');
        } else {
          // fieldset-fields
          foreach ($permitted_fields_list as $field) {
            include($vv_template_path . DS . 'fieldset-field.inc');
          }
        }
        ?>
        </div>
    </fieldset>
</li>
