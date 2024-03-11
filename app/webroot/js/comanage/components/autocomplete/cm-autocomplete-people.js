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
    core: Object
  },
  inject: ['txt', 'api', 'app'],
  components: {
    AutoComplete : primevue.autocomplete
  },
  data() {
    return {
      people: [],
      rawData: [],
      person: '',
      identifierType: {},
      emailType: {},
      loading: false,
      error: null
    }
  },
  methods: {
    shortenString(str) {
      if(str.length > 30) {
        return str.substring(0,30) + '...'
      }
      return str
    },
    calculateTypeValue(types, settings, field) {
      let ppadr_id = -1
      if(field == 'mail') {
        ppadr_id = settings[0].person_picker_email_address_type_id
      } else if(field == 'identifier') {
        ppadr_id = settings[0].person_picker_identifier_type_id
      }

      const type = types.filter((item) => ppadr_id == item.id)

      return {
        'value': type[0].value,
        'desplay_name': type[0].display_name
      }
    },
    async searchPeople(event) {
      this.loading = true;
      this.error = null;
      this.emailType = this.calculateTypeValue(this.app.types, this.app.cosettings, 'mail')
      this.identifierType = this.calculateTypeValue(this.app.types, this.app.cosettings, 'identifier')

      // construct the query params list
      const queryParams =
        `identifier=${event.query}` +
        `&mail=${event.query}` +
        `&name=${event.query}` +
        `&identype=${this.identifierType.value}` +
        `&mailtype=${this.emailType.value}` +
        `&limit=10`

      // todo: The backend need to verify the settings. Else through bad request exception

      // AJAX Request
      const request = new Request(`${this.api.searchPeople}&${queryParams}`, {
        headers: new Headers({
          'X-Requested-With': 'XMLHttpRequest',
          "Accept": "application/json",
        }),
        method: "GET"
      });

      const resp = await fetch(request);

      if (resp.ok) {
        this.rawData = await resp.json();
        // I am pushing the new data instead of replacing since we want to implement
        // progressive loading
        this.people = this.parseResponse(this.rawData)
      } else {
        this.error = resp;
      }
      this.loading = false;
    },
    parseResponse(data) {
      // Sample:
      // [
      //   {
      //           "value": 16,
      //           "label": "Test J Testington IV",
      //           "email": "test.testington@myvo.org 1",
      //           "emailLabel": "Email (official): ",
      //           "identifier": "50010",
      //           "identifierLabel": "Identifier (employeenumber): "
      //    }, ...
      // ]

      // todo: Add fetch more data at the end of the options list
      return data?.People?.map((item) => {
       return {
         "value": item.id,
         "label": `${item?.primary_name?.given} ${item?.primary_name?.family}`,
         "email": item?.email_addresses?.map((ma) => ma.mail)?.join(","),
         "emailPretty": this.shortenString(item?.email_addresses?.map((ma) => ma.mail)?.join(",")),
         "emailLabel": "Email: ",
         "identifier": item?.identifiers?.[0].identifier,
         "identifierPretty": this.shortenString(item?.identifiers?.[0].identifier),
         "identifierLabel": `Identifier: `
        }
      })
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
      @complete="searchPeople"
      inputClass="cm-autocomplete"
      panelClass="cm-autocomplete-panel"
      :inputId="this.options.htmlId" 
      :suggestions="this.people" 
      optionLabel="label"
      :minLength="this.options.minLength"
      :placeholder="this.txt['autocomplete.people.placeholder']"
      :loading="loading"
      :delay="500"
      @item-select="setPerson">
      <template #option="slotProps">
        <div class="cm-ac-item">
          <div class="cm-ac-item-primary cm-ac-name">{{ slotProps.option.label }} (ID: {{ slotProps.option.value }})</div>
          <div class="cm-ac-subitems">
            <div class="cm-ac-subitem cm-ac-email" v-if="slotProps.option.email">
              <span class="cm-ac-label" v-if="slotProps.option.emailLabel">{{ slotProps.option.emailLabel }}</span>
              <span class="cm-ac-value">{{ slotProps.option.emailPretty }}</span>
            </div>
            <div class="cm-ac-subitem cm-ac-id" v-if="slotProps.option.identifier">
              <span class="cm-ac-label" v-if="slotProps.option.identifierLabel">{{ slotProps.option.identifierLabel }}</span>
              <span class="cm-ac-value">{{ slotProps.option.identifierPretty }}</span>
            </div>
          </div>
        </div>
      </template>
    </AutoComplete>
  `
}