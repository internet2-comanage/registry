<?php
  /**
   * COmanage Registry People Autocomplete Vue.js Component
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

  // Get parameters
  $fieldName = $fieldName ?? '';
  $type = $type ?? '';
  $htmlId = $htmlId ?? '';
  
  // Get the CSRF Token in JavaScript  
  $token = $this->request->getAttribute('csrfToken');
  // Load my helper functions
  $vueHelper = $this->loadHelper('Vue');
    
  // Create a people autocomplete text input.
?>

<script type="module">
  <?php if(Cake\Core\Configure::read('debug')): ?>
    import AutocompletePeople from "<?= $this->Url->script('comanage/components/autocomplete/cm-autocomplete-people.js') ?>?time=<?= time() ?>";
  <?php else: ?>
    import AutocompletePeople from "<?= $this->Url->script('comanage/components/autocomplete/cm-autocomplete-people.js') ?>";
  <?php endif; ?>

  // XXX We can not access the object of the provided directive in the component that they are declared
  //     As a result we create the provided properties list outside of the application and we both provide and
  //     explode in the data
  const provided = {
    txt: JSON.parse('<?= json_encode($vueHelper->locales()) ?>'),
    app: {
      coId: <?= $vv_cur_co->id ?>,
      types: <?= json_encode($types) ?>,
      cosettings: <?= json_encode($cosettings) ?>
    },
    api: {
      webroot: '<?= $this->request->getAttribute('webroot') ?>',
      searchPeople: `<?= $this->request->getAttribute('webroot') ?>api/ajax/v2/people?co_id=<?= $vv_cur_co->id ?>&extended=PrimaryName,Identifiers,EmailAddresses&picker=on`
    }
  }

  const app = Vue.createApp({
    data() {
      return {
        autocompleteOptions: {
          fieldName: '<?= $fieldName ?>',
          type: '<?= $type ?>',
          minLength: 2, // XXX probably should be set by config and default to 3
          htmlId: '<?= $htmlId ?>'
        },
        error: '',
        ...provided
      }
    },
    components: {
      AutocompletePeople
    },
    methods: {
      setError(txt) {
        this.error = txt;
      },
      handleNetworkError () {
        this.successTxt = '';
        this.setError('Network Error')
        console.log('Status Code: 400')
      },
      handleError (res) {
        this.successTxt = '';
        this.setError(res?.message ?? this.txt.error500)
        console.error(res);
        console.log('Status Code: ', res.status)
      }
    }
  });


  app.use(primevue.config.default, {unstyled: true});
  // For core configurations and texts globally
  for (const [key, value] of Object.entries(provided)) {
    app.provide( key, value);
  }

  // Mount the component and provide a global reference for this app instance.
  window.<?= $htmlId ?> = app.mount("#<?= $htmlId ?>-container");
</script>

<div id="<?= $htmlId ?>-container" class="cm-autocomplete-container">
  <autocomplete-people
    :options="this.autocompleteOptions"
    :core="this.core"
    :txt="this.txt">
  </autocomplete-people>
</div>
