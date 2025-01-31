<?php
/*
 * COmanage Registry Attibutte Collectors Step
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
 * @since         COmanage Registry v5.1.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 *
 * This generic modal dialog stub is used for confirmations, e.g. when deleting a record.
 * The text of the box is overridden with JavaScript, and the confirm button is intended to
 * click a CakePHP postLink or postButton in the DOM. Use jsConfirmGeneric() to call it.
 */

declare(strict_types = 1);

use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query;
use Cake\Utility\Hash;

use function Aws\filter;

// Extract unique enrollment attribute IDs
$vv_enrollment_atttributes_ids = Hash::extract($vv_obj->petition_attributes, '{n}.enrollment_attribute_id');
$vv_enrollment_atttributes_ids = array_unique($vv_enrollment_atttributes_ids);

$enrollmentAttributesTable = $this->Petition->getTable('EnrollmentAttributes');
$vv_enrollment_attributes = $enrollmentAttributesTable->find()
  ->where(fn(QueryExpression $exp, Query $q) => $exp->in('id', $vv_enrollment_atttributes_ids))
  ->toArray();

?>

<div class="field-info">
  <div class="petition-attribute-collector-container">
    <p class="step-message">Petition Attributes recorded</p>
    <?php foreach ($vv_enrollment_attributes as $attribute): ?>
      <h3><?= h($attribute->label ?? 'N/A') ?></h3>
      <?php $vv_petition_atttributes = collection($vv_obj->petition_attributes)->filter(fn($attr) => $attr->enrollment_attribute_id === $attribute->id) ?>
      <?php foreach ($vv_petition_atttributes as $attr): ?>
        <?php
        $value = $attr->value ?? 'N/A';
        if(!empty($value) && str_ends_with($attribute->attribute, 'person_id')) {
          // We need to load the associated model data
          $associatedModel = $this->Petition->getRecordForId('person_id', $attr->value, ['PrimaryName']);
          $value = $associatedModel[0]->primary_name->given . ' '
            . $associatedModel[0]->primary_name->family . ' '
            .  '(' . $associatedModel[0]->id . ')';
          $value = $this->Html->link($value,
                                     ['controller' => \App\Lib\Util\StringUtilities::foreignKeyToController($attribute->attribute), 'action' => 'edit', $attr->value]);
        } elseif(!empty($value) && str_ends_with($attribute->attribute, '_id')) {
          // We need to load the associated model data
          $associatedModel = $this->Petition->getRecordForId($attribute->attribute, $attr->value);
          $value = $associatedModel['name'] ?? $associatedModel['value'] ?? $associatedModel['description'] ?? 'N/A';
          $value = $this->Html->link($value,
                                     ['controller' => \App\Lib\Util\StringUtilities::foreignKeyToController($attribute->attribute), 'action' => 'edit', $attr->value]);
        }
        ?>
        <ul class="petition-attribute-collector-items">
          <li>
            <?php if($attr->column_name !== null): ?>
            <span class="petition-attribute-collector-item-name">
              <?= h($attr->column_name) ?>
            </span>
            <?php endif; ?>
            <span class="petition-attribute-collector-item-value">
              <?= $value ?>
            </span>
          </li>
        </ul>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </div>
</div>