/**
 * COmanage Registry Bulk Actions Vue.js Component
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

import Alert from './alert.js'
import {capitalize} from "../utils/helpers.js?t=3"

export default {
  data() {
    return {
      loading: false,
      num: 0,
      progress: 0,
      ids: [],
      selected: null,
      failed: 0,
      succeeded: 0
    }
  },
  components: {
    Alert
  },
  props: {
    label: {
      type: String,
      default: "Apply"
    },
    legend: {
      type: String,
      default: "Not provided"
    },
    bulkactions: {
      type: Array,
      default: []
    }
  },
  inject: ['txt', 'api', 'app'],
  methods: {
    capitalize,
    async allProgress(fetches, progress_cb) {
      let d = 0;
      progress_cb(0);
      for (const p of fetches) {
        p.then(()=> {
          d ++;
          progress_cb( (d * 100) / fetches.length );
        });
      }
      return Promise.all(fetches);
    },
    async run() {
      this.loading = true;
      // Construct the url
      const urlString = window.location.protocol
        + "//" + window.location.host
        + this.api.webroot
        + this.app.controller + "/"
        + this.selected;

      this.allProgress(
        this.ids.map((index, id) => {
          let finalUrl = urlString + "/" + id
          // AJAX Request
          let request = new Request(finalUrl, {
            headers: new Headers({
              'X-Requested-With': 'XMLHttpRequest',
              "Accept": "application/json",
            }),
            method: this.selected
          });

          return fetch(request)
        }),
        (prog) => this.progress = prog
      ).then((responses) => {
        this.failed = responses.filter((index, resp) => !resp.ok).length
        this.succeeded = responses.filter((index, resp) => resp.ok).length
        this.loading = false
      }).catch((error) => {
        this.loading = false
        console.error(error.message);
      });
    },
    items() {
      let checked = $('.bulk-action-checkbox-container input.form-check-input[type=checkbox]:checked');
      this.ids = checked.map((index, item) => item.getAttribute('data-entity-id'))
      this.num = this.ids.length;
    }
  },
  computed: {
    calculateStyle() {
      return "width: " + this.progress + "%;"
    },
    disable() {
      return this.ids.length == 0 || this.selected == undefined
    },
    failedMessage() {
      return `Failed to "${capitalize(this.selected)}" #${this.failed} records`
    },
    succeededMessage() {
      return `Successfully "${capitalize(this.selected)}" #${this.failed} records`
    }
  },
  template: `
    <Alert v-if="this.succeeded > 0"
           :succeed="this.succeeded"
           :message="succeededMessage"
           :action="this.selected"/>
    <Alert v-if="this.failed > 0"
           :failed="this.failed"
           :message="failedMessage"
           :action="this.selected"/>
    <legend>{{ this.legend }}</legend>
    <select id="bulk-action-select" v-model="selected">
      <template v-if="bulkactions.length > 0">
        <option v-for="bulkaction in bulkactions" :value="bulkaction">{{ capitalize(bulkaction) }}</option>
      </template>
    </select>
    <span v-if="this.loading == false" class="w-100">
      <button class="btn btn-primary"
              :disabled="disable"
              @click="run"
              v-clickout="items">
        {{ this.label }}
        <span class='tab-count'>
          <span class='tab-count-item'>{{ this.num }}</span>
        </span>
      </button>
    </span>
    <div v-if="this.loading == true" class="progress">
      <div class="progress-bar"
           role="progressbar"
           :style="this.calculateStyle"
           :aria-valuenow="progress"
           aria-valuemin="0"
           aria-valuemax="100">{{ this.progress }}%</div>
    </div>
  `
}