<?php
/**
 * COmanage Registry Unix Clusters Fields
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

use UnixCluster\Lib\Enum\DefaultGroupModeEnum;
use UnixCluster\Lib\Enum\UnixClusterSyncModeEnum;
use UnixCluster\Lib\Enum\UnixShellEnum;

$fields = [];

// Once the configuration has been saved, offer a dialog describing how values
// will be derived from it. The dialog itself is rendered below, outside the form.
if(!empty($vv_derivation)) {
  $fields['HTML.derivation'] = [
    'html' => [
      'element' => 'UnixCluster.derivationSummaryToggle'
    ]
  ];
}

$fields += [
  'SUBTITLE.account' => [
    'subtitle' => __d('unix_cluster', 'information.UnixClusters.header.account')
  ],
  'sync_mode' => [
    'default' => UnixClusterSyncModeEnum::Full
  ],
  'username_type_id',
  'uid_type_id',
  'default_shell' => [
    'default' => UnixShellEnum::Bash
  ],
  'homedir_prefix' => [
    'default' => '/home'
  ],
  'homedir_subdivisions' => [
    'default' => 0
  ],
  'SUBTITLE.group' => [
    'subtitle' => __d('unix_cluster', 'information.UnixClusters.header.group')
  ],
  'groupname_type_id',
  'gid_type_id',
  'SUBTITLE.default_group' => [
    'subtitle' => __d('unix_cluster', 'information.UnixClusters.header.default_group')
  ],
  'default_group_mode' => [
    'default' => DefaultGroupModeEnum::Specific
  ],
  'default_group_id'
];

$subnav = [
  'tabs' => ['Clusters', 'UnixCluster.UnixClusters'],
  'action' => [
    'Clusters' => ['edit'],
    'UnixCluster.UnixClusters' => ['edit', 'view']
  ],
  'counter' => []
];

// As for core Hierarchy tabs, only link to the Unix Cluster Groups and Accounts
// when those models support views
foreach(['UnixCluster.UnixClusterGroups', 'UnixCluster.UnixClusterAccounts'] as $childModel) {
  if($this->Tab->modelSupportsView($childModel)) {
    $subnav['tabs'][] = $childModel;
    $subnav['action'][$childModel] = ['index'];
    $subnav['counter'][] = $childModel;
  }
}

// Warnings that apply to the saved configuration
$alerts = [];

foreach($vv_derivation['warnings'] ?? [] as $warning) {
  if($warning == 'information.UnixClusters.default_group.none') {
    // Point the admin to where a Default Group can be made available
    $link = $this->Html->link(
      __d('unix_cluster', 'information.UnixClusters.default_group.manage'),
      [
        'plugin'     => 'UnixCluster',
        'controller' => 'UnixClusterGroups',
        'action'     => 'index',
        '?'          => ['unix_cluster_id' => $vv_obj->id]
      ]
    );
    $message = __d('unix_cluster', $warning, [$link]);
  } else {
    $message = __d('unix_cluster', $warning);
  }

  $alerts[] = [
    'type'    => 'warning',
    'message' => $message
  ];
}

?>

<?php if(!empty($vv_derivation)): ?>
  <?= $this->element('UnixCluster.derivationSummary', ['vv_derivation' => $vv_derivation]) ?>
<?php endif; ?>

<script nonce="<?= $vv_js_nonce ?>">
  // JS specific to these fields

  function updateGadgets(isPageLoad) {
    // Hide or show gadgets according to current state
    var mode = document.getElementById('default-group-mode');

    if(mode === null) {
      // Not an editable form (eg: view)
      return;
    }

    // A Default Group only applies when using a specific Group
    if(mode.value == "<?= DefaultGroupModeEnum::Specific ?>") {
      showFields(['default-group-id'], isPageLoad);
    } else {
      hideFields(['default-group-id'], isPageLoad);
    }
  }

  $(function() {
    // run on first load
    updateGadgets(true);

    // register onchange events
    // note that underscores in field names above must be represented with hyphens here.
    $('#default-group-mode').change(function() {
      updateGadgets();
    });
  });
</script>
