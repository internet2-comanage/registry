<?php
/**
 * COmanage Registry Fields Set Group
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

// $attr: object


// Grouped fields
$groupedFieldsVar = $attr->attribute . 'GroupedFields';
$groupedFieldsArray = [];
if(!empty($$groupedFieldsVar)) {
  $groupedFieldsArray = collection(array_keys($$groupedFieldsVar))->map(static fn($fields) => explode(',', $fields))->toArray();
}

$permitted_fields_list = [];
$permitted_fields_variable_name = 'permitted_fields_' . Inflector::underscore($attr->attribute);
if (!empty($cosettings[0][$permitted_fields_variable_name])) {
  $permitted_fields_list = explode(',', $cosettings[0][$permitted_fields_variable_name]);
}
// Address has no permitted fields configuration at CO level. And according to our design,
// the permitted fields are found in CoSettings.
// For all the attributes that have no permitted configuration at the CO level,
// we will get all the fields that we support
// We will construct the list of permitted fields from the list of required fields.
// The permitted fields will be the set that contains all the required fields.
$requiredDropDownListVar = $attr->attribute . 'RequiredFields';
if(empty($permitted_fields_list) && !empty($$requiredDropDownListVar)) {
  usort($$requiredDropDownListVar, static fn($a, $b) => count(explode(',', $a)) <=>  count(explode(',', $b)));
  $permitted_fields = end($$requiredDropDownListVar);
  $permitted_fields_list = collection(explode(',', $permitted_fields))->map(fn($value) => trim($value));
}

?>

<?php foreach($groupedFieldsArray as $idx => $fields): ?>
  <div class="fieldset-subgroup">
    <?php
    $permitted_fields_list = $permitted_fields_list->map(static fn($value) => str_replace(' ', '_', Inflector::underscore($value)));
    foreach($fields as $field) {
      if($permitted_fields_list->contains($field)) {
        // Print the element
        print $this->element('CoreEnroller.mveas/fieldset-field', compact('field', 'attr'));
      }
      // Remove the field we render from the permitted list.
      $permitted_fields_list = $permitted_fields_list->filter(fn($value) => $value !== $field);
    }
    ?>
  </div>
<?php endforeach; ?>

<?php

// For all the remaining fields we do not need a group
foreach ($permitted_fields_list as $field) {
  print $this->element('CoreEnroller.mveas/fieldset-field', compact('field', 'attr'));
}
?>


