<?php
  /**
   * COmanage Registry T&C Review Form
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

  declare(strict_types = 1);

  use App\Lib\Enum\TAndCAgreementModeEnum;
  use App\Lib\Enum\TAndCStatusEnum;

  print $this->element('flash', []);

  // Make the Form fields editable
  $this->Field->enableFormEditMode();
?>

<p><?= __d('information', 'tandc.review') ?></p>

<?php

  // Begin the form
  print $this->Form->create(null, [
    'id'   => 'agreement-form',
    'type' => 'post'
  ]);


?>
<div class="table-container">
  <table class="index-table">
    <thead>
      <tr>
        <th><?= __d('controller','TermsAndConditions',[99]) ?></th>
        <?php if(!empty($vv_tandc_statuses)): // we are in CO-level T&C review ?>
          <th><?= __d('field', 'status'); ?></th>
          <th><?= __d('field', 'changelog.actor_identifier'); ?></th>
          <th><?= __d('field', 'timestamp.tz', [$vv_tz->getName()]); ?></th>
        <?php endif; ?>
        <th class="center"><?= __d('operation','review')  ?></th>
        <th><?= __d('operation','agreement') ?></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($vv_tandc as $i => $tc): ?>
      <tr class="<?= !empty($tc->url) ? 'tc-url' : 'tc-msp' ?>">
        <td>
          <div class="cell-first-content">
            <?= $tc['description'] ?>
          </div>
        </td>
        <?php if(!empty($vv_tandc_statuses)): // we are in CO-level T&C review ?>
          <td>
            <div class="cell-label"><?= __d('field', 'status'); ?></div>
            <div class="cell-content">
              <?= __d('enumeration', 'TAndCStatusEnum.'.$vv_tandc_statuses[$i]['status']); ?>
            </div>
          </td>
          <td>
            <div class="cell-label"><?= __d('field', 'changelog.actor_identifier'); ?></div>
            <div class="cell-content">
              <?= $vv_tandc_statuses[$i]['agreement']->identifier ?? "" ?>
            </div>
          </td>
          <td>
            <div class="cell-label"><?= __d('field', 'timestamp.tz', [$vv_tz->getName()]); ?></div>
            <div class="cell-content">
            <?=
              !empty($vv_tandc_statuses[$i]['agreement']->created)
                ? $this->Time->nice($vv_tandc_statuses[$i]['agreement']->created, $vv_tz)
                : "";
            ?>
            </div>
          </td>
        <?php endif; ?>
        <td class="center">
          <div class="cell-label"><?= __d('operation','review')  ?></div>
          <div class="cell-content">
            <button
              data-tc-id="tc<?= $tc['id'] ?>"
              class="btn btn-primary btn-sm tc-review-button"
              type="button">
              <?= __d('operation','review') ?>
            </button>
            <?php if(!empty($tc->url)): // We have a URL based T&C ?>
              <button
                data-tc-id="tc<?= $tc['id'] ?>"
                id="tc<?= $tc['id'] ?>-window-launcher"
                class="tc-window-launcher invisible"
                data-tc-url="<?= $tc->url ?>"
                type="button">
                <?= __d('operation','review') . ' tc' . $tc['id'] ?>
              </button>
            <?php else: // We have a Mostly Static Page based T&C ?>
              <?= $this->element('tandcAgreeDialog', ['vv_tc' => $tc]); ?>
            <?php endif; ?>
          </div>
        </td>
        <td>
          <div class="cell-label"><?= __d('operation','agreement') ?></div>
          <div class="cell-content">
            <div class="form-check tc-agree">
              <?=
                $this->Form->checkbox(
                  'tc'.$tc['id'],
                  [
                    'id' => 'tc'.$tc['id'],
                    'class' => 'form-check-input tc-agree-checkbox',
                    'checked' => !empty($vv_tandc_statuses) && $vv_tandc_statuses[$i]['status'] === TAndCStatusEnum::Agreed ? true : false,
                    'data-id' => $tc['id'],
                    'data-status' => !empty($vv_tandc_statuses) && $vv_tandc_statuses[$i]['status'] === TAndCStatusEnum::Agreed ? TAndCStatusEnum::Agreed : TAndCStatusEnum::NotAgreed,
                    'data-coid' => !empty($vv_cur_co) ? $vv_cur_co?->id : -1
                  ]
                ) .
                $this->Form->label(
                  'tc'.$tc['id'],
                  __d('operation','agree'),
                  [
                    'class' => 'form-check-label'
                  ]
                )
              ?>
            </div>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<script nonce="<?= $vv_js_nonce ?>">
  // Iterate over our T&Cs to see if they're all checked.
  function checkAgreements(mode) {
    let allAgreed = true;
    $('.tc-agree-checkbox').each(function() {
      if(!$(this).prop('checked')) {
        allAgreed = false;
        if(mode === '<?= TAndCAgreementModeEnum::ExplicitConsent ?>') {
          // We're in Explicit Consent mode, so disable 
          // the current checkbox; its T&C must be reviewed.
          $(this).prop('disabled', true);
        }
      }
    });

    // Enable / disable the "Continue" button.
    if(allAgreed) {
      <?php if(!empty($vv_tandc_statuses)): // we are in CO-level T&C review and need a regular button ?>
        $('button#co-tc-continue').prop('disabled', false); 
      <?php else: // enrollment flow uses a submit input ?>
        $('.submit input[type="submit"]').prop('disabled', false);
      <?php endif; ?>
    } else {
      <?php if(!empty($vv_tandc_statuses)): // CO-level T&C review ?>
        $('button#co-tc-continue').prop('disabled', true);
      <?php else: // enrollment flow ?>
        $('.submit input[type="submit"]').prop('disabled', true);
      <?php endif; ?>
    }
  }

  // On page load: check agreement states and attach event handlers.
  $(function() {
    // Explicit Consent mode ("EC") will disable "I Agree" checkboxes until review.
    const tcmode = '<?= $vv_tandc_mode ?>';

    // Run on first load.
    checkAgreements(tcmode);

    // Handle "Review" button for URL-based terms and conditions.
    $('tr.tc-url button.tc-review-button').click(function(e) {
      e.preventDefault();
      jsConfirmGeneric(
        '<?= __d('information', 'tandc.review.external') ?>',
        '',
        $(this).data('tc-id')+'-window-launcher',
        '<?= __d('operation','continue') ?>',
        '<?= __d('operation','cancel') ?>',
        '<?= __d('information','tandc.review.dialog.title') ?>'
      );
    });

    // Launch the external window for URL-based terms and conditions
    $('tr.tc-url button.tc-window-launcher').click(function(e) {
      e.preventDefault();

      // Calculate window size based on screen size so that we 
      // can handle mobile and to center the window.
      const winWidth = window.outerWidth / 1.5;
      const winHeight = window.outerHeight / 1.5;
      const left = window.screenLeft + ((window.outerWidth - winWidth) / 2);
      const top = window.screenTop + ((window.outerHeight - winHeight) / 2);

      // Launch the T&C window with the external URL
      let tandcExternalWindow = window.open(
        $(this).data('tc-url'),
        'tandcExternalWindow',
        'width=' + winWidth + ',height=' + winHeight + ',left=' + left + ',top=' + top +
        ',resizable=yes,scrollbars=yes,toolbar=no,menubar=no,location=no,status=no'
      );

      // Enable the T&C checkbox
      $('#'+$(this).data('tc-id')).prop('disabled', false);
    });

    // Handle "Review" button for Mostly Static Page-based terms and conditions.
    // Clicking this will reveal the T&C agree dialog.
    $('tr.tc-msp button.tc-review-button').click(function(e) {
      e.preventDefault();
      $('#'+$(this).data('tc-id')+'-agree-dialog').modal('show');
    });

    // Handle "Agree" button click from MSP Dialog
    $('.tc-agree-button').click(function(e) {
      // Enable and check the T&C checkbox
      $('#'+$(this).data('tc-id'))
        .prop('checked', true)
        .prop('disabled', false)
        .trigger('change');
    });

    // Check agreements when a checkbox is clicked.
    // If all agreements are checked, we'll enable "Continue".
    $('.tc-agree-checkbox').change(function() {
      checkAgreements(tcmode);
    });
  });
</script>
