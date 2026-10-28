<?php
/**
 * COmanage Registry Unix Cluster Derivation Summary Toggle Element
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
 * @package       registry-plugins
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

/*
 * Renders an information alert with a short message and the button that opens
 * the derivation summary dialog rendered by the derivationSummary element. This
 * is a button rather than a link since it opens a dialog instead of navigating,
 * and type="button" ensures it never submits the surrounding form. The button
 * omits the btn class so that its label keeps its normal (not uppercase) case.
 */

?>

<div class="alert alert-information co-alert unix-cluster-derivation-alert" role="alert">
  <div class="alert-body d-flex align-items-center gap-1">
    <span class="alert-title d-flex align-items-center">
      <span class="material-symbols-outlined alert-icon" aria-hidden="true"><?= $this->Alert->getAlertIcon('information') ?></span>
    </span>
    <span class="alert-message">
      <?= __d('unix_cluster', 'information.UnixClusters.derivation.notice') ?>
      <button type="button"
              class="btn-link bg-transparent nospin unix-cluster-derivation-toggle p-0 border-0 align-baseline"
              data-bs-toggle="modal"
              data-bs-target="#unix-cluster-derivation-dialog"
              aria-haspopup="dialog"
              aria-controls="unix-cluster-derivation-dialog">
        <?= __d('unix_cluster', 'information.UnixClusters.derivation.open') ?>
      </button>
    </span>
  </div>
</div>
