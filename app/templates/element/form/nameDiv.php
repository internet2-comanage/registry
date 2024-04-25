<?php
/**
 * COmanage Registry Name Div Element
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

// $fieldName: parameter

$fieldType = $vv_field_types[$fieldName];

// We'll accept a fieldName of the form other_models.0.foo for forms that
// request associated data. Note, however, that model names for language
// keys are OtherModel, so we'll need to inflect.

$mn = $this->name;
$fn = $fieldName;

if(str_contains($fieldName, '.')) {
  // othermodels.0.field

  $bits = explode('.', $fieldName, 3);
  $mn = Inflector::classify($bits[0]);
  $fn = $bits[2];
}

// First, try to autogenerate the field label (if we weren't given one).
$pluginDomain = (!empty($this->Fieeld->pluginName())
  ? Inflector::underscore($this->Fieeld->pluginName())
  : null);

[$label, $desc] = $this->Fieeld->calculateLabelAndDescription($pluginDomain, $mn, $fn);
$label = $labelText ?? $label;

?>

<div class="field-name">
  <div class="field-title">
    <!-- Will this work for accessibility? -->
    <?php if((isset($labelIsTextOnly) && !$labelIsTextOnly)
             && $fieldType != 'boolean'): ?>
      <?= $this->Form->label($fn, $label) ?>
    <?php else: ?>
      <?= $label ?>
    <?php endif; ?>
    <?php
    // Required Field
    if($this->Fieeld->isEditable() && in_array($fn, $vv_required_fields, true)) {
      print $this->element('form/requiredSpan');
    }
    ?>
    </div>
  <?php if(isset($desc)): ?>
  <div class="field-desc"><?= $desc ?></div>
  <?php endif; ?>
</div>