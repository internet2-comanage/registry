/**
 * COmanage Registry MVEA Component JavaScript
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

import {
  constructLanguageString
} from '../utils/helpers.js';

export default {
  props: {
    mvea: Object,
    core: Object,
    txt: Object
  },
  methods: {
    calcLangHR(lang) {
      return constructLanguageString(lang)
    }
  },
  template: `
    <!-- Names -->
    <li class="field-data-container" v-if="this.core.mveaType == 'names'">
      <div class="field-data force-wrap">
        <!-- XXX The following must be fixed after discussion of what we will return from the API. The output 
             can either be properly assembled here (all name components, proper order) or the API can return 
             a display name. The latter would be best. -->
        <a href="#" class="nospin">{{ this.mvea.given }} {{ this.mvea.family }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span v-if="this.mvea.primary_name" class="mr-1 badge bg-outline-secondary primary">{{ this.txt.primary }}</span>
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
        <span v-if="this.mvea.language" class="mr-1 badge bg-light">{{ calcLangHR(this.mvea.language) }}</span>
      </div>
    </li>
    <!-- Email Addresses -->
    <li class="field-data-container" v-if="this.core.mveaType == 'email_addresses'">
      <div class="field-data force-wrap">
        <a href="#" class="nospin">{{ this.mvea.mail }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span v-if="!(this.mvea.verified)" class="mr-1 badge bg-warning unverified">{{ this.txt.unverified }}</span>
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
    <!-- Identifiers -->
    <li class="field-data-container" v-if="this.core.mveaType == 'identifiers'">
      <div class="field-data force-wrap">
        <a href="#" class="nospin">{{ this.mvea.identifier }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span v-if="this.mvea.login" class="mr-1 badge bg-outline-secondary login">{{ this.txt.login }}</span>
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
    <!-- Ad Hoc Attributes -->
    <li class="field-data-container" v-if="this.core.mveaType == 'ad_hoc_attributes'">
      <div class="field-data force-wrap">
        <a href="#" class="nospin">{{ this.mvea.value != '' ? this.mvea.value : this.txt.none }}</a>                                              
      </div>
      <div v-if="this.mvea.tag != ''" class="field-data data-label">
        <span class="mr-1 badge bg-light ad-hoc">{{ this.mvea.tag }}</span>
      </div>
    </li>
    <!-- Addresses -->
    <li class="field-data-container" v-if="this.core.mveaType == 'addresses'">
      <div class="field-data force-wrap">
        <address>
          <a href="#" class="nospin">{{ this.mvea.room }} {{ this.mvea.street }}</a>
          <span v-if="this.mvea.locality != '' || this.mvea.state != ''" class="addr-locality-state">
            <br>{{ this.mvea.locality }}{{ this.mvea.locality != '' && this.mvea.state != '' ? ', ' : ''}}{{ this.mvea.state }}
          </span>
          <span v-if="this.mvea.postal_code != '' || this.mvea.country != ''" class="addr-postalcode-country">
            <br>{{ this.mvea.postal_code }} {{ this.mvea.country }}
          </span>
        </address>                                                
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
    <!-- Telephone Numbers -->
    <li class="field-data-container" v-if="this.core.mveaType == 'telephone_numbers'">
      <div class="field-data force-wrap">
        <a href="#" class="nospin">{{ this.mvea.country_code }} {{ this.mvea.area_code }} {{ this.mvea.number }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
    <!-- Urls -->
    <li class="field-data-container" v-if="this.core.mveaType == 'urls'">
      <div class="field-data force-wrap">
        <a href="#">{{ this.mvea.description != '' ? this.mvea.description : this.mvea.url }}</a>   
        <a :href="this.mvea.url" class="canvas-url-link" :title="this.txt.visit"><span class="material-icons">north_east</span></a>                                      
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
    <!-- Pronouns -->
    <li class="field-data-container" v-if="this.core.mveaType == 'pronouns'">
      <div class="field-data force-wrap">
        <a href="#" class="nospin">{{ this.mvea.type_id }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">{{ this.mvea.type.display_name }}</span>
      </div>
    </li>
  `
}
