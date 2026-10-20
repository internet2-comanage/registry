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
  <button type="submit" id="co-tc-continue" class="submit-button btn btn-primary"><?= __d('command','continue') ?></button>
</div>

<?= $this->Form->hidden('co_id', ['value' => $vv_cur_co->id]) ?>
<?= $this->Form->end(); ?>
