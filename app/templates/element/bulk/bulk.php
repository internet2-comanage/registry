<?php
/**
 * COmanage Registry Bulk Actions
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
 * Bulk actions are set for an index view in columns.inc by setting the 
 * $bulkActions array with a simple list of actions.
 *  
 * Full list of available Bulk Actions:
 * $bulkActions = [
 *   'delete'
 * ];
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */
  
// Get parameters
$bulkActions = $bulkActions;
?>

<fieldset id="bulk-actions">
  <legend><?= __d('operation','bulk.actions') ?></legend>
  
  <?php /* We may need a select box here to select different actions */ ?>
  
  <?php if(in_array('delete', $bulkActions)): ?>
    <button class="btn btn-secondary btn-sm"><?= __d('operation','delete') ?></button>
  <?php endif; ?>
  
</fieldset>
