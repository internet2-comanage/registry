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

export default {
  props: {
    mvea: Object,
    core: Object,
    txt: Object
  },
  template: `
    <!-- Names -->
    <li class="field-data-container" v-if="this.core.mveaType == 'names'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">names</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Email Addresses -->
    <li class="field-data-container" v-if="this.core.mveaType == 'email_addresses'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">email</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Identifiers -->
    <li class="field-data-container" v-if="this.core.mveaType == 'identifiers'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">urls</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Ad Hoc Attributes -->
    <li class="field-data-container" v-if="this.core.mveaType == 'ad_hoc_attributes'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">ad_hoc</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Addresses -->
    <li class="field-data-container" v-if="this.core.mveaType == 'addresses'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">addresses</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Telephone Numbers -->
    <li class="field-data-container" v-if="this.core.mveaType == 'telephone_numbers'">
      <div class="field-data force-wrap">
        <a href="/registry/email_addresses/edit/1935" class="">phone</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Urls -->
    <li class="field-data-container" v-if="this.core.mveaType == 'urls'">
      <div class="field-data force-wrap">
        <a :href="this.mvea.url">{{ this.mvea.description }}</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
    <!-- Pronouns -->
    <li class="field-data-container" v-if="this.core.mveaType == 'pronouns'">
      <div class="field-data force-wrap">
        <a href="{{this.mveas.Urls.}}" class="">pronouns</a>                                              
      </div>
      <div class="field-data data-label">
        <span class="mr-1 badge bg-light">Personal</span>
      </div>
    </li>
  `
}