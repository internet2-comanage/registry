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

use App\Lib\Enum\StatusEnum;
use \Cake\Utility\Inflector;

// This field is called attribute_type and not attribute_type_id because we want this
// to behave as a hidden value populated by the appropriate select, and we don't want
// Cake to implement foreign key automagic.
$mveaAutoPopulatedVariable = $attr->attribute . 'Types';
// Check if this mvea model supports types, if it does then render the attribute type
// dropdown list
$fieldLabel = 'Not found';
if ($this->get($mveaAutoPopulatedVariable) !== null) {
  $fieldLabel = $this->get($mveaAutoPopulatedVariable)[$attr->attribute_type] . ' ' . ucfirst($attr->attribute);
}

$required_fields_variable_name = "required_fields_$attr->attribute";
$permitted_fields_variable_name = "permitted_fields_$attr->attribute";
$permitted_fields_list = [];
$required_fields_list = [];
if (!empty($cosettings[0][$required_fields_variable_name])) {
  $required_fields_list = explode(',', $cosettings[0][$required_fields_variable_name]);
}

if (!empty($cosettings[0][$permitted_fields_variable_name])) {
  $permitted_fields_list = explode(',', $cosettings[0][$permitted_fields_variable_name]);
}
?>

<li class="fields-<?= $attr->attribute?>">
    <fieldset>
        <legend class="fieldset-<?= $attr->attribute?>">
          <?= $fieldLabel ?>
        </legend>
        <div class="fieldset-info">

<?php foreach (explode(',', $attr->attribute_required_fields) as $field) : ?>
<?php if(!\in_array($field, $permitted_fields_list, true)) { continue; } ?>
<?php
  // Construct the field arguments
  $formArguments = [
    // We prefix the attribute ID with a string because Cake seems to sometimes have
    // problems with field names that are purely integers (even if cast to strings)
    'fieldName'        => "field-$field-$attr->id",
    'fieldLabel'       => $attr->label,   // fieldLabel is only applicable to checkboxes
    'fieldType'        => $supportedAttributes['fieldType'],
    'fieldNameAlias'   => $attr->attribute  // the field name to its enrollment attribute field name
  ];
?>

  <div class="fieldset-field field-type-<?=$field?>">
    <label for="<?= $field ?>"><?= ucfirst($field) . ' ' . ucfirst($attr->attribute)  ?></label>
    <?= \in_array($field, $required_fields_list, true) ? $this->element('form/requiredSpan') : ''?>
    <div class="input text">
      <?= $this->Field->formField(...$formArguments) ?>
    </div>
  </div>
<?php endforeach; ?>

        </div>
    </fieldset>
</li>
