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

import MveaItem from './mvea-item.js';

export default {
  props: {
    mveas: Object,
    core: Object,
    txt: Object
  },
  components: {
    MveaItem
  },
  data() {
    return {
      mveaTypeLookup: ''
    }
  },
  computed: {
    mveaModel: function() {
      switch(this.core.mveaType) {
        case 'names':
          return this.mveas.Names;
          break;
        case 'email_addresses':
          return this.mveas.EmailAddresses;
          break;  
        case 'identifiers':
          return this.mveas.Identifiers;
          break;
        case 'ad_hoc_attributes':
          return this.mveas.AdHocAttributes;
          break;
        case 'addresses':
          return this.mveas.Addresses;
          break;
        case 'telephone_numbers':
          return this.mveas.TelephoneNumbers;
          break;
        case 'urls':
          return this.mveas.Urls;
          break;
        case 'pronouns':
          return this.mveas.Pronouns;
          break;
      }
    }
  },
  template: `
    <ul class="cm-mvea fields data-list">
      <mvea-item 
        :txt="this.txt"
        :core="this.core"
        v-for='mvea in mveaModel'
        :mvea="mvea">
      </mvea-item>
    </ul>
  `
}