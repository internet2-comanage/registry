/**
 * COmanage Registry PeoplePicker Component JavaScript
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

import { camelize } from '../utils/helpers.js';

export default {
  props: {
    options: Object,
    core: Object,
    txt: Object
  },
  components: {
    AutoComplete : primevue.autocomplete
  },
  data() {
    return {
      people: [],
      person: ''
    }
  },
  methods: {
    search() {
      this.people = [
        {
          "value": 16,
          "label": "Test J Testington IV",
          "email": "test.testington@myvo.org 1",
          "emailLabel": "Email (official): ",
          "identifier": "50010",
          "identifierLabel": "Identifier (employeenumber): "
        },
        {
          "value": 17,
          "label": "Test JR Testington V",
          "email": "test.testington@myvo.org 1",
          "emailLabel": "Email (official): ",
          "identifier": "50002",
          "identifierLabel": "Identifier (employeenumber): "
        },
        {
          "value": 280,
          "label": "Test C Testington",
          "email": "test.testington@myvo.org 1",
          "emailLabel": "Email (official): ",
          "identifier": "50052",
          "identifierLabel": "Identifier (employeenumber): "
        }
      ];
    },
    setPerson() {
      const field = document.getElementById(this.options.fieldName);
      field.value = this.person.value;
    }
  },
  template: `
    <label :for="this.inputId">{{ this.txt['autocomplete.people.label'] }}</label>
    <AutoComplete 
      v-model="person" 
      inputClass="cm-autocomplete"
      panelClass="cm-autocomplete-panel"
      :inputId="this.options.htmlId" 
      :suggestions="this.people" 
      optionLabel="label"
      @complete="search" 
      :minLength="this.options.minLength"
      :placeholder="this.txt['autocomplete.people.placeholder']"
      forceSelection
      @item-select="setPerson">
      <template #option="slotProps">
        <div class="cm-ac-item">
          <div class="cm-ac-item-primary cm-ac-name">{{ slotProps.option.label }}</div>
          <div class="cm-ac-subitems">
            <div class="cm-ac-subitem cm-ac-email" v-if="slotProps.option.email">
              <span class="cm-ac-label" v-if="slotProps.option.emailLabel">{{ slotProps.option.emailLabel }}</span>
              <span class="cm-ac-value">{{ slotProps.option.email }}</span>
            </div>
            <div class="cm-ac-subitem cm-ac-id" v-if="slotProps.option.identifier">
              <span class="cm-ac-label" v-if="slotProps.option.identifierLabel">{{ slotProps.option.identifierLabel }}</span>
              <span class="cm-ac-value">{{ slotProps.option.identifier }}</span>
            </div>
          </div>
        </div>
      </template>
    </AutoComplete>
  `
}