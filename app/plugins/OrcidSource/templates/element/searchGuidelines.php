<?php
/**
 * COmanage Registry ORCID Source Search Guidelines Element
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
 * @package       registry-plugin
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);
?>

<div class="alert alert-info co-alert mb-4" role="alert">
  <div class="alert-body d-flex flex-column gap-2">
    <div class="d-flex align-items-center gap-1">
      <span class="material-symbols-outlined alert-icon">info</span>
      <strong><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.title') ?></strong>
    </div>
    <div class="alert-message">
      <p class="mb-2"><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.intro') ?></p>
      <ul class="mb-2">
        <li><strong><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.orcid') ?></strong>: <code>orcid:0000-0002-1825-0097</code></li>
        <li><strong><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.name') ?></strong>: <code>given-names:Josiah AND family-name:Carberry</code></li>
        <li><strong><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.email') ?></strong>: <code>email:jcarberry@example.edu</code></li>
        <li><strong><?= __d('orcid_source', 'information.OrcidSources.search.guidelines.affiliation') ?></strong>: <code>affiliation-org-name:"Brown University"</code></li>
      </ul>
      <p class="mb-0">
        <?= __d(
          'orcid_source',
          'information.OrcidSources.search.guidelines.docs',
          $this->Html->link(
            __d('orcid_source', 'information.OrcidSources.search.guidelines.docs_link'),
            'https://info.orcid.org/documentation/api-tutorials/api-tutorial-searching-the-orcid-registry/',
            ['target' => '_blank', 'rel' => 'noopener noreferrer']
          )
        ) ?>
      </p>
    </div>
  </div>
</div>
