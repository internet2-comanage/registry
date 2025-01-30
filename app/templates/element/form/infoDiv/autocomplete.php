<?php
/**
 * COmanage Registry Autocomplete Element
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

unset($vv_field_arguments['autocomplete']);
if (isset($vv_field_arguments['formParams'])) {
  $formParams = $vv_field_arguments['formParams'];
  unset($vv_field_arguments['formParams']);
}

print $this->Field->constructSPAField(
  // The Default field will be used to harvest the attributes
  element:        $this->Field->formField(...$vv_field_arguments),
  // Vue/JS element
  vueElementName: 'peopleAutocomplete',
  formParams:     $formParams ?? []
);
?>
<div class="field-desc field-autocomplete-desc">
  <span class="material-symbols-outlined">info</span>
  <span><?= __d('operation','autocomplete.people.desc',['2']) ?></span>
</div>
