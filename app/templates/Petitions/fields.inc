<?php
/**
 * COmanage Registry Petitions Fields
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

use \Cake\Utility\Hash;

// Petitions are read-only, though they can link to other actions
if ($vv_action !== 'view') {
  return;
}

// Start with the petition metadata
print $this->element('form/listItem', [
  'arguments' => [
    'fieldName' => 'status',
  ]
]);

// Enrollee Email, if provided
print $this->element('form/listItem', [
  'arguments' => [
    'fieldName' => 'enrollee_email',
  ]
]);

// Enrollee
if (!empty($vv_obj?->enrollee_person?->id)) {
  $enrolleeStatus = $vv_obj->enrollee_person->primary_name->full_name ?? __d('field', 'Petitions.enrollee.new');
  $enrolleeLink = [
    'url' => [
      'controller' => 'people',
      'action' => 'edit',
      $vv_obj->enrollee_person_id
    ]
  ];
  print $this->element('form/listItem', [
    'arguments' => [
      'fieldName' => 'enrollee_person_id',
      'status' => $enrolleeStatus,
      'link' => !empty($vv_obj->enrollee_person->id) ? $enrolleeLink : [],
    ]
  ]);
}

// Petitioner
if (!empty($vv_obj?->petitioner_person?->id)) {
  $petitionerStatus = $vv_obj?->petitioner_person?->primary_name?->full_name ?? '';
  $petitionerLink = [
    'url' => [
      'controller' => 'people',
      'action' => 'edit',
      $vv_obj->petitioner_person->id
    ]
  ];
  print $this->element('form/listItem', [
    'arguments' => [
      'fieldName' => 'petitioner_person_id',
      'status' => $petitionerStatus,
      'link' => !empty($vv_obj->petitioner_person->id) ? $petitionerLink : []
    ]
  ]);
}

?>

<!-- XXX This needs work -->
<ol>
  <?php foreach($vv_obj->enrollment_flow->enrollment_flow_steps as $step): ?>
    <?php
      $result = Hash::extract($vv_obj->petition_step_results, "{n}[enrollment_flow_step_id=$step->id]");

      if(!empty($result)) {
        $resultLink = [
          'controller' => 'petitions',
          'action' => 'result',
          $vv_obj->id,
          '?' => [
            'enrollment_flow_step_id' => $step->id
          ]
        ];
      }
    ?>

    <li><?= $step->description ?></li>
      <ul>
        <li><?= !empty($result) ? $this->Html->link($result[0]->comment, $resultLink) : "" ?></li>
      </ul>
    </li>
  <?php endforeach; ?>
</ol>
