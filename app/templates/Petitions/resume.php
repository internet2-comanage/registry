<?php
/**
 * COmanage Registry Petitions Resume View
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

declare(strict_types = 1);

// Track when we've rendered the current/next step so we know when to stop rendering links
$seenNextStep = false;
?>
<table>
<tr>
  <th><?= __d('field', 'ordr') ?></th>
  <th><?= __d('controller', 'EnrollmentFlowSteps', [1]) ?></th>
  <th><?= __d('result', 'result') ?></th>
  <th><?= __d('field', 'EnrollmentFlows.authz_type') ?></th>
  <th><?= __d('field', 'action') ?></th>
</tr>
<?php foreach($vv_steps as $step): ?>
<tr>
  <td><?= $step->ordr ?? "" ?></td>
  <td><?= $step->description ?></td>
<!-- this could be a link to the detailed step result -->
  <td><?= $step->petition_step_results[0]->comment ?? "" ?></td>
  <td><?= __d('enumeration', 'EnrollmentActorEnum.'.$step->actor_type) ?></td>
  <td><?php
    if(!$seenNextStep && !empty($vv_dispatch_urls[ $step->id ])) {
      print $this->Html->link(
        ($step->id == $vv_next_step_id) ? __d('operation', 'continue') : __d('operation', 'Petitions.rerun'),
        $vv_dispatch_urls[ $step->id ]
      );

      if($step->id == $vv_next_step_id) {
        $seenNextStep = true;
      }
    }
  ?></td>
</tr>
<?php endforeach; // $vv_steps ?>
</table>