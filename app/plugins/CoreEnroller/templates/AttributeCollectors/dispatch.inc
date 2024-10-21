<?php
/**
 * COmanage Registry Dispatch Fields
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

// This view is intended to work with dispatch
if($vv_action !== 'dispatch') {
  return;
}

// Make the Form fields editable
$this->Field->enableFormEditMode();
$this->Petition->populateAutoViewVars();
// We just populated the AutoViewVars. Add them to the current context
extract($this->viewVars);

foreach($vv_enrollment_attributes as $attr) {
  $options = [];

  if(!empty($vv_petition_attributes)) {
    $curEntity = $vv_petition_attributes->firstMatch(['enrollment_attribute_id' => $attr->id]);

    if(!empty($curEntity->value)) {
      $options['default'] = $curEntity->value;
    }
  }

  $supportedAttributes = $this->Petition->getSupportedEnrollmentAttribute($attr->attribute);

  $formArguments = [
    // We prefix the attribute ID with a string because Cake seems to sometimes have
    // problems with field names that are purely integers (even if cast to strings)
    'fieldName' => 'field-' . $attr->id,
    'fieldOptions' => $options,
    'fieldLabel' => $attr->label,
    'fieldType' => $supportedAttributes['fieldType']
  ];

  print $this->element('form/listItem', [
    'arguments' => $formArguments
  ]);
}