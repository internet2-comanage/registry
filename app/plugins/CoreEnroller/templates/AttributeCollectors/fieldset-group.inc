<?php
/**
 * COmanage Registry Fields Set Group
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

use \Cake\Utility\Inflector;

?>

<?php foreach($groupedFieldsArray as $idx => $fields): ?>
  <div class="fieldset-subgroup">
    <?php
    foreach($fields as $field) {
      // Remove the field we render from the permitted list.
      $permitted_fields_list = $permitted_fields_list->filter(fn($value) => str_replace(' ', '_', Inflector::underscore($value)) !== $field);
      include($vv_template_path . DS . 'fieldset-field.inc');
    }
    ?>
  </div>
<?php endforeach; ?>

<?php

// For all the remaining fields we do not need a group
foreach ($permitted_fields_list as $field) {
  include($vv_template_path . DS . 'fieldset-field.inc');
}
?>


