<?php
  /**
   * COmanage Registry Terms and Conditions Review View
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
   * @since         COmanage Registry v5.3.0
   * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
   */

  use App\Lib\Enum\TAndCStatusEnum;
  use App\Lib\Util\StringUtilities;

?>

<div class="page-title-container">
  <div class="page-title">
    <h1><?= $vv_title; ?></h1>
  </div>
</div>

<?= $this->element('flash') // Flash messages  ?>
<?php // Insert an exposable alert for error messages from ajax calls. ?>
<div id="xhr-alerts" class="invisible">
  <?= $this->element('notify/alert', [
    'message' => __d('error','TermsAndConditions.agreement.failed'),
    'type' => 'danger',
    'dismissible' => false
  ]) ?>
</div>
  
<?= $this->Form->create(null); // We don't need an object for this form ?>
<div class="table-container">
  <?php
    // extract the T&Cs for handoff to the tandcs.inc template
    $vv_tandc = [];
    foreach($vv_tandc_statuses as $t) {
      $vv_tandc[] = $t['tandc'];
    }
    // The following template is also used the by the TermsAgreer enrollment flow plugin
    include ROOT . DS . 'templates' . DS . 'TermsAndConditions' . DS . 'tandcs.inc';
  ?>
</div>

<div id="tandc-review-submit" class="submit">
  <button id="co-tc-continue" class="submit-button btn btn-primary"><?= __d('command','continue') ?></button>
</div>
<?= $this->Form->end(); ?>

<?php
  // Create the URL for the CO Dashboard.
  $continueUrl = $this->Url->build([
    'plugin'       => null,
    'controller'   => 'Dashboards',
    'action'       => 'dashboard',
    '?' => ['co_id' => $vv_cur_co->id]],
    ['escape' => false]
  );

  // Get the CSRF Token in JavaScript  
  $token = $this->request->getAttribute('csrfToken');
?>

<script nonce="<?= $vv_js_nonce ?>">
  
  function sendAgreement(id, co_id) {
    const url = '<?= $this->Url->build(['controller' => 'api/ajax', 'action' => 'v2'])
      ?>/terms_and_conditions/record/' + id + '?co_id=' + co_id;
    const agreementData = {
      "personId": <?= $vv_person_id // personId and actorPersonId will always be the same here ?>,
      "actorPersonId":  <?= $vv_person_id ?>,
      "identifier": "<?= $vv_user['username'] ?>"
    };
    let xhr = callRegistryAPI(
      url,
      'POST',
      'json',
      function(xhr, entityId) {
        // The XHR succeeded.
      },
      function(xhr, entityId) {
        // The XHR failed. Re-disable the checkbox for the problem TandC, 
        // and disable the continue button.
        $('#tc'+ id).prop('checked', false).prop('disabled', true);
        $('button#co-tc-continue').prop('disabled', true);
      },
      agreementData
    );
    return xhr;
  }
    
  $(function() {
    <?php /* Each agreement in a CO-Level T&C Review is confirmed via the REST APIv2 when the "Continue"
             button is clicked. If successful, the browser will redirect to the CO dashboard. */ ?>
    $('#co-tc-continue').click(function(e) {
      e.preventDefault();

      const requests = [];
      $('input.tc-agree-checkbox').each(function(){
        const status = $(this).data('status');
        if(status === '<?= TAndCStatusEnum::NotAgreed ?>') {
          // Send agreements for those not currently agreed (status 'N').
          const id = $(this).data('id');
          const co_id = $(this).data('coid');
          requests.push(sendAgreement(id, co_id));
        }
      });

      // Wait for all agreements to complete.
      $.when.apply($, requests)
      .done(function() {
        // All succeeded - return to the dashboard.
        displaySpinner();
        window.location = "<?= $continueUrl ?>";
      })
      .fail(function() {
        // Something failed. Expose the error message.
        $('#xhr-alerts').removeClass('invisible');
      });
    });
  });
</script>
