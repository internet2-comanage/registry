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
import MiniLoader from "../common/mini-loader.js";
import ItemWithType from "./item-with-type.js";

export default {
  props: {
    options: Object,
    core: Object
  },
  inject: ['txt', 'api', 'app'],
  components: {
    AutoComplete : primevue.autocomplete,
    ItemWithType,
    MiniLoader
  },
  data() {
    return {
      people: [],
      rawData: [],
      person: '',
      identifierType: {},
      emailType: {},
      loading: false,
      page: 1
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
        'id': type?.[0]?.id,
        'value': type?.[0]?.value,
        'display_name': type?.[0]?.display_name
      }
    },
    constructEmailCsv(emailList) {
      const emailWithType = emailList.map( (mail) => {
          return mail.mail + " (" + this.app.types?.find((t) => t.id == mail.type_id)?.display_name + ")"
        }
      )

      return emailWithType.join(", ")
    },
    constructIdentifierCsv(identifierList) {
      const emailWithType = identifierList.map( (ident) => {
          return ident.identifier + " (" + this.app.types?.find((t) => t.id == ident.type_id)?.display_name + ")"
        }
      )

      return emailWithType.join(", ")
    },
    async searchPeople(event) {
      this.loading = true;
      this.emailType = this.calculateTypeValue(this.app.types, this.app.cosettings, 'mail')
      this.identifierType = this.calculateTypeValue(this.app.types, this.app.cosettings, 'identifier')
      // Construct the url
      const urlString = window.location.protocol + "//" + window.location.host + this.api.searchPeople;
      const url = new URL(urlString);
      let queryParams = url.searchParams;
      // Query parameters
      queryParams.append('identifier', event.query)
      queryParams.append('mail', event.query)
      queryParams.append('given', event.query)
      queryParams.append('family', event.query)
      // Pagination
      // XXX Move this to configuration
      queryParams.append('limit', '7')
      queryParams.append('page', this.page)
      // Even though this is the default I will add it here
      // XXX Move this to configuration
      queryParams.append('direction', 'desc')

      // AJAX Request
      const request = new Request(url, {
        headers: new Headers({
          'X-Requested-With': 'XMLHttpRequest',
          "Accept": "application/json",
        }),
        method: "GET"
      });

      const resp = await (fetch(request).catch(error => this.$parent.handleNetworkError()));

      if(!resp.ok) {
        this.$parent.handleError(resp)
        this.loading = false;
        return;
      }

      this.rawData = await resp.json();
      this.people = this.parseResponse(this.rawData)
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

      return data?.People?.map((item) => {
       return {
         "value": item.id,
         "label": `${item?.primary_name?.given} ${item?.primary_name?.family}`,
         //"email": this.constructEmailCsv(item?.email_addresses),
         "email": item?.email_addresses,
         "emailPretty": this.shortenString(this.constructEmailCsv(item?.email_addresses)),
         "emailLabel": this.txt['email'] + ": ",
         //"identifier": this.constructIdentifierCsv(item?.identifiers),
         "identifier": item?.identifiers,
         "identifierPretty": this.shortenString(this.constructIdentifierCsv(item?.identifiers)),
         "identifierLabel": this.txt['Identifiers'] + ": "
        }
      })
    },
    setPerson() {
      const field = document.getElementById(this.options.fieldName);
      field.value = this.person.value;
    }
  },
  template: `
    <label class="mr-2" :for="this.inputId">{{ this.txt['autocomplete.people.label'] }}</label>
    <MiniLoader :isLoading="loading" classes="d-inline ms-1"/>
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
      :delay="500"
      loadingIcon=null
      forceSelection
      @item-select="setPerson">
      <template #option="slotProps">
        <div class="cm-ac-item">
          <div class="cm-ac-item-primary cm-ac-name">{{ slotProps.option.label }} (ID: {{ slotProps.option.value }})</div>
          <div class="cm-ac-subitems">
            <div class="cm-ac-subitem cm-ac-email" v-if="slotProps.option.email">
              <span class="cm-ac-label" v-if="slotProps.option.emailLabel">{{ slotProps.option.emailLabel }}</span>
              <span class="cm-ac-value">
                <ItemWithType 
                  v-for="item in slotProps.option.email" 
                  :item="item"
                  kind="email"  
                />
              </span>
            </div>
            <div class="cm-ac-subitem cm-ac-id" v-if="slotProps.option.identifier">
              <span class="cm-ac-label" v-if="slotProps.option.identifierLabel">{{ slotProps.option.identifierLabel }}</span>
              <span class="cm-ac-value">
                <ItemWithType 
                  v-for="item in slotProps.option.identifier" 
                  :item="item"
                  kind="identifier" 
                />
              </span>
            </div>
          </div>
        </div>
      </template>
    </AutoComplete>
  `
}