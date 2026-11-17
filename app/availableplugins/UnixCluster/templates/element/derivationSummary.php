<?php
/**
 * COmanage Registry Unix Cluster Derivation Summary Element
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
 * Renders the derivation summary as a modal dialog. The dialog is rendered
 * with the page and stays hidden until opened via derivationSummaryToggle.
 *
 * Parameters:
 * $vv_derivation : array, required (as returned by UnixClustersTable::derivationSummary())
 */

use UnixCluster\Lib\Enum\DefaultGroupModeEnum;

if(empty($vv_derivation)) {
  return;
}

$account = $vv_derivation['account'];
$group = $vv_derivation['group'];
$defaultGroup = $vv_derivation['default_group'];
$sample = $vv_derivation['sample'];

// Render a configured Type name, or a placeholder if the Type is not set
$typeName = function(?string $name): string {
  return $name !== null
         ? '<strong>' . h($name) . '</strong>'
         : '<em>' . __d('unix_cluster', 'information.UnixClusters.derivation.unset') . '</em>';
};

// Render an example value, or a placeholder if it can't be calculated
$example = function(mixed $value): string {
  return ($value !== null && $value !== '')
         ? '<code>' . h((string)$value) . '</code>'
         : '<em>' . __d('unix_cluster', 'information.UnixClusters.derivation.unset') . '</em>';
};

// Account attribute rows, as [label, source, example]
$accountRows = [
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.username'),
    __d('unix_cluster', 'information.UnixClusters.derivation.username_limit', [
      __d('unix_cluster', 'information.UnixClusters.derivation.person_identifier', [$typeName($account['username']['type'])]),
      32
    ]),
    $example($account['username']['example'])
  ],
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.uid'),
    __d('unix_cluster', 'information.UnixClusters.derivation.person_identifier', [$typeName($account['uid']['type'])]),
    $example($account['uid']['example'])
  ],
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.home_directory'),
    __d('unix_cluster', 'information.UnixClusters.derivation.home_directory', [
      $example($account['home_directory']['prefix']),
      $account['home_directory']['subdivisions']
    ]),
    $example($account['home_directory']['example'])
  ],
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.login_shell'),
    __d('unix_cluster', 'information.UnixClusters.derivation.login_shell'),
    $example($account['login_shell']['example'])
  ],
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.gecos'),
    __d('unix_cluster', 'information.UnixClusters.derivation.gecos'),
    '<em>' . __d('unix_cluster', 'information.UnixClusters.derivation.gecos.example') . '</em>'
  ],
  [
    __d('unix_cluster', 'field.UnixClusterAccounts.sync_mode'),
    __d('unix_cluster', 'information.UnixClusters.derivation.sync_mode'),
    h((string)($account['sync_mode']['label'] ?? ''))
  ]
];

// Group attribute rows, as [label, source]
$groupRows = [
  [
    __d('unix_cluster', 'field.UnixClusterGroups.groupname'),
    __d('unix_cluster', 'information.UnixClusters.derivation.group_identifier', [$typeName($group['groupname']['type'])])
  ],
  [
    __d('unix_cluster', 'field.UnixClusterGroups.gid'),
    __d('unix_cluster', 'information.UnixClusters.derivation.group_identifier', [$typeName($group['gid']['type'])])
  ]
];

?>

<div class="modal fade co-dialog unix-cluster-derivation"
     id="unix-cluster-derivation-dialog"
     tabindex="-1"
     aria-labelledby="unix-cluster-derivation-title"
     aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title" id="unix-cluster-derivation-title">
          <?= __d('unix_cluster', 'information.UnixClusters.derivation.title') ?>
        </h2>
        <button type="button" class="btn-close nospin" data-bs-dismiss="modal" aria-label="<?= __d('operation', 'close') ?>"></button>
      </div>
      <div class="modal-body">
        <p>
          <?= __d('unix_cluster', 'information.UnixClusters.derivation.intro', [
            $example($sample['username']),
            $example($sample['uid'])
          ]) ?>
        </p>

        <h3><?= __d('unix_cluster', 'information.UnixClusters.header.account') ?></h3>
        <table class="table table-sm">
          <thead>
            <tr>
              <th scope="col"><?= __d('unix_cluster', 'information.UnixClusters.derivation.col.attribute') ?></th>
              <th scope="col"><?= __d('unix_cluster', 'information.UnixClusters.derivation.col.source') ?></th>
              <th scope="col"><?= __d('unix_cluster', 'information.UnixClusters.derivation.col.example') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($accountRows as [$label, $source, $value]): ?>
              <tr>
                <th scope="row"><?= $label ?></th>
                <td><?= $source ?></td>
                <td><?= $value ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <h3><?= __d('unix_cluster', 'information.UnixClusters.header.group') ?></h3>
        <p><?= __d('unix_cluster', 'information.UnixClusters.derivation.group.intro') ?></p>
        <table class="table table-sm">
          <thead>
            <tr>
              <th scope="col"><?= __d('unix_cluster', 'information.UnixClusters.derivation.col.attribute') ?></th>
              <th scope="col"><?= __d('unix_cluster', 'information.UnixClusters.derivation.col.source') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($groupRows as [$label, $source]): ?>
              <tr>
                <th scope="row"><?= $label ?></th>
                <td><?= $source ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <h3><?= __d('unix_cluster', 'information.UnixClusters.header.default_group') ?></h3>
        <p>
          <?= __d('unix_cluster', 'field.UnixClusters.default_group_mode') ?>:
          <strong><?= h((string)($defaultGroup['label'] ?? '')) ?></strong>
        </p>

        <?php if($defaultGroup['mode'] == DefaultGroupModeEnum::Existing): ?>
          <p>
            <?php if(!empty($defaultGroup['group'])): ?>
              <?= __d('unix_cluster', 'information.UnixClusters.derivation.existing', [
                $this->Html->link(
                  (string)($defaultGroup['group']['name'] ?? $defaultGroup['group']['id']),
                  [
                    'plugin'     => null,
                    'controller' => 'Groups',
                    'action'     => 'edit',
                    $defaultGroup['group']['id']
                  ]
                )
              ]) ?>
            <?php else: ?>
              <em><?= __d('unix_cluster', 'information.UnixClusters.derivation.existing.none') ?></em>
            <?php endif; ?>
          </p>
        <?php elseif($defaultGroup['mode'] == DefaultGroupModeEnum::Personal && !empty($defaultGroup['personal'])): ?>
          <?php
            $personal = $defaultGroup['personal'];
            [$groupnameIdentifier, $gidIdentifier] = $personal['identifiers'];
          ?>
          <ol>
            <li>
              <?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.lookup', [
                $typeName($personal['lookup']['type']),
                $example($personal['lookup']['value'])
              ]) ?>
            </li>
            <li>
              <?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.create', [
                $example($personal['name']),
                h($personal['description'])
              ]) ?>
              <ul>
                <li>
                  <?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.identifier', [
                    $typeName($groupnameIdentifier['type']),
                    $example($groupnameIdentifier['value'])
                  ]) ?>
                </li>
                <li>
                  <?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.identifier', [
                    $typeName($gidIdentifier['type']),
                    $example($gidIdentifier['value'])
                  ]) ?>
                </li>
                <li><?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.member') ?></li>
                <li><?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.mapped') ?></li>
              </ul>
            </li>
            <li><?= __d('unix_cluster', 'information.UnixClusters.derivation.personal.assign') ?></li>
          </ol>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn nospin" data-bs-dismiss="modal">
          <?= __d('operation', 'close') ?>
        </button>
      </div>
    </div>
  </div>
</div>
