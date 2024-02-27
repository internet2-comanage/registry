<?php
/**
 * COmanage Registry Enrollment Attribute Fields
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
?>
<script type="text/javascript">
  // JS specific to these fields

  var attrConfig = <?= json_encode($vv_supported_attributes); ?>;

  function populateFields() {
    // Populate selects that have values actually stored in other fields, only on page load.
    // Specifically this sets selects from default-value and attribute-type.

    var attr = document.getElementById('attribute').value;

    if(attr == 'address') {
      document.getElementById('address-type-id').value = document.getElementById('attribute-type').value;
      document.getElementById('address-required-fields').value = document.getElementById('attribute-required-fields').value;
    } else if(attr == 'affiliation_type_id') {
      document.getElementById('default-value-affiliation-type-id').value = document.getElementById('default-value').value;
    } else if(attr == 'cou_id') {
      document.getElementById('default-value-cou-id').value = document.getElementById('default-value').value;
    } else if(attr == 'emailAddress') {
      document.getElementById('email-address-type-id').value = document.getElementById('attribute-type').value;
    } else if(attr == 'group_id') {
      document.getElementById('default-value-group-id').value = document.getElementById('default-value').value;
    } else if(attr == 'identifier') {
      document.getElementById('identifier-type-id').value = document.getElementById('attribute-type').value;
    } else if(attr == 'name') {
      document.getElementById('name-type-id').value = document.getElementById('attribute-type').value;
      document.getElementById('name-required-fields').value = document.getElementById('attribute-required-fields').value;
    } else if(attr == 'pronoun') {
      document.getElementById('pronoun-type-id').value = document.getElementById('attribute-type').value;
    } else if(attr == 'telephoneNumber') {
      document.getElementById('telephone-number-type-id').value = document.getElementById('attribute-type').value;
    } else if(attr == 'valid_from' || attr == 'valid_through') {
      if(document.getElementById('default-value').value) {
        document.getElementById('default-value-validity-type').value = 'after';
      } else if(document.getElementById('default-value-datetime').value) {
        document.getElementById('default-value-validity-type').value = 'on';
      }
      updateValidityGadgets(true);
    } else if(attr == 'url') {
      document.getElementById('url-type-id').value = document.getElementById('attribute-type').value;
    }

    // We don't need to set the value of the MVEA selector since the form should
    // render initially with all possible options, then maybe have them reduced by
    // updatedGadgets()
  }

  function updateGadgets(isPageLoad) {
    // Hide or show gadgets according to current state
    var attr = document.getElementById('attribute').value;

    // These fields are used behind the scenes, and so never render to the user
    hideFields(['attribute-required-fields', 'attribute-type'], isPageLoad);

    if(attr) {
      // Whenever the attribute changes, we need to reset the default value.
      // As an approximation, we'll do this whenever we're called with isPageLoad != true.
      // We _also_ reset the selects. Since their values aren't actually stored,
      // it'll be confusing if the attribute is set back, the select has the old value,
      // but the actual value of default-value is blank.

      if(!isPageLoad) {
        document.getElementById('address-required-fields').value = "";
        document.getElementById('address-type-id').value = "";
        document.getElementById('attribute-language').value = "";
        document.getElementById('attribute-required-fields').value = "";
        document.getElementById('attribute-type').value = "";
        document.getElementById('default-value').value = "";
        document.getElementById('default-value-affiliation-type-id').value = "";
        document.getElementById('default-value-cou-id').value = "";
        document.getElementById('default-value-datetime').value = "";
        document.getElementById('default-value-group-id').value = "";
        document.getElementById('email-address-type-id').value = "";
        document.getElementById('identifier-type-id').value = "";
        document.getElementById('name-required-fields').value = "";
        document.getElementById('name-type-id').value = "";
        document.getElementById('pronoun-type-id').value = "";
        document.getElementById('telephone-number-type-id').value = "";
        document.getElementById('url-type-id').value = "";
      }

      if(attrConfig[attr]['model'] == 'Group') {
        // This is group_id, ie a Group to attach a memberships to

        hideFields(['address-required-fields',
                    'address-type-id',
                    'attribute-language',
                    'attribute-mvea-parent',
                    'attribute-tag',
                    'default-value',
                    'default-value-affiliation-type-id',
                    'default-value-cou-id',
                    'default-value-datetime',
                    'default-value-env-name',
                    'default-value-validity-type',
                    'email-address-type-id',
                    'identifier-type-id',
                    'name-required-fields',
                    'name-type-id',
                    'pronoun-type-id',
                    'telephone-number-type-id',
                    'url-type-id'], 
                   isPageLoad);
        showFields(['default-value-group-id', 'modifiable', 'hidden'], isPageLoad);

        updateMveaParentSelect([]);
      } else if(attrConfig[attr]['model'] == 'Person') {
        // This is a single valued attribute attached to the Person, eg date_of_birth

        hideFields(['address-required-fields',
                    'address-type-id',
                    'attribute-language',
                    'attribute-mvea-parent',
                    'attribute-tag',
                    'default-value',  // date_of_birth does not use default value
                    'default-value-affiliation-type-id',
                    'default-value-cou-id',
                    'default-value-datetime',
                    'default-value-env-name',
                    'default-value-group-id',
                    'default-value-validity-type',
                    'email-address-type-id',
                    'identifier-type-id',
                    'name-required-fields',
                    'name-type-id',
                    'pronoun-type-id',
                    'telephone-number-type-id',
                    'url-type-id'], 
                   isPageLoad);
        showFields(['modifiable', 'hidden'], isPageLoad);

        updateMveaParentSelect([]);
      } else if(attrConfig[attr]['model'] == 'PersonRole') {
        // This is a single valued attribute attached to the PersonRole, eg title
        hideFields(['address-required-fields',
                    'address-type-id',
                    'attribute-language', 
                    'attribute-mvea-parent',
                    'attribute-tag',
                    'default-value-group-id',
                    'email-address-type-id',
                    'identifier-type-id',
                    'name-required-fields',
                    'name-type-id',
                    'pronoun-type-id',
                    'telephone-number-type-id',
                    'url-type-id'], 
                   isPageLoad);
        showFields(['modifiable', 'hidden'], isPageLoad);

        if(attr == 'affiliation_type_id') {
          hideFields(['default-value',
                      'default-value-cou-id',
                      'default-value-datetime',
                      'default-value-env-name',
                      'default-value-validity-type'],
                     isPageLoad);
          showFields(['default-value-affiliation-type-id'], isPageLoad);
        } else if(attr == 'cou_id') {
          hideFields(['default-value',
                      'default-value-affiliation-type-id',
                      'default-value-datetime',
                      'default-value-env-name',
                      'default-value-validity-type'],
                     isPageLoad);
          showFields(['default-value-cou-id'], isPageLoad);
        } else if(attr == 'valid_from' || attr == 'valid_through') {
          hideFields(['default-value-affiliation-type-id',
                      'default-value-cou-id',
                      'default-value-env-name'],
                     isPageLoad);
          showFields(['default-value-validity-type'], isPageLoad);
          
          updateValidityGadgets(isPageLoad);
        } else {
          hideFields(['default-value-affiliation-type-id',
                      'default-value-cou-id',
                      'default-value-datetime',
                      'default-value-validity-type'],
                     isPageLoad);
          showFields(['default-value', 'default-value-env-name'], isPageLoad);
        }

        updateMveaParentSelect([]);
      } else if(attrConfig[attr]['model'] == 'Petition') {
        // This is an attribute that is used for Petition purposes only

        hideFields(['address-required-fields',
                    'address-type-id',
                    'attribute-language',
                    'attribute-mvea-parent',
                    'attribute-tag',
                    'default-value',
                    'default-value-affiliation-type-id',
                    'default-value-cou-id',
                    'default-value-datetime',
                    'default-value-env-name',
                    'default-value-group-id',
                    'default-value-validity-type',
                    'email-address-type-id',
                    'identifier-type-id',
                    'hidden',
                    'modifiable',
                    'name-required-fields',
                    'name-type-id',
                    'pronoun-type-id',
                    'telephone-number-type-id',
                    'url-type-id'],
                   isPageLoad);
        
        updateMveaParentSelect([]);
      } else {
        // This is a multi valued attribute, eg Name
        hideFields(['default-value', 
                    'default-value-affiliation-type-id',
                    'default-value-cou-id',
                    'default-value-datetime',
                    'default-value-group-id',
                    'default-value-validity-type',
                    'modifiable', 
                    'hidden'],
                   isPageLoad);

        updateMveaParentSelect(attrConfig[attr]['mveaParents']);

        showFields(['attribute-mvea-parent'], isPageLoad);
        
        if(attr == 'address') {
          hideFields(['attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'default-value-env-name'],
                     isPageLoad);
        } else if(attr == 'adHocAttribute') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'email-address-type-id',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['attribute-tag',
                      'default-value-env-name'],
                     isPageLoad);
        } else if(attr == 'emailAddress') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['default-value-env-name',
                      'email-address-type-id'],
                     isPageLoad);
        } else if(attr == 'identifier') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['default-value-env-name',
                      'identifier-type-id'],
                     isPageLoad);
        } else if(attr == 'name') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'identifier-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['attribute-language',
                      'default-value-env-name',
                      'name-required-fields',
                      'name-type-id'],
                     isPageLoad);
        } else if(attr == 'pronoun') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'telephone-number-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['attribute-language',
                      'default-value-env-name',
                      'pronoun-type-id'],
                     isPageLoad);
        } else if(attr == 'telephoneNumber') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'url-type-id'],
                     isPageLoad);
          showFields(['default-value-env-name',
                      'telephone-number-type-id'],
                     isPageLoad);
        } else if(attr == 'url') {
          hideFields(['address-required-fields',
                      'address-type-id',
                      'attribute-language',
                      'attribute-tag',
                      'email-address-type-id',
                      'identifier-type-id',
                      'name-required-fields',
                      'name-type-id',
                      'pronoun-type-id',
                      'telephone-number-type-id'],
                     isPageLoad);
          showFields(['default-value-env-name',
                      'url-type-id'],
                     isPageLoad);
        } else {
          // All attributes should be defined above, so we shouldn't get here
        }
      }
    } else {
      // If there is no Attribute selected yet hide some fields
      hideFields(['address-required-fields',
                  'address-type-id',
                  'attribute-language',
                  'attribute-mvea-parent',
                  'attribute-tag',
                  'default-value', 
                  'default-value-affiliation-type-id',
                  'default-value-cou-id',
                  'default-value-datetime',
                  'default-value-env-name',
                  'default-value-group-id',
                  'default-value-validity-type',
                  'email-address-type-id',
                  'hidden',
                  'identifier-type-id',
                  'modifiable',
                  'name-required-fields',
                  'name-type-id',
                  'pronoun-type-id',
                  'telephone-number-type-id',
                  'url-type-id'],
                 isPageLoad);

      updateMveaParentSelect([]);
    }
  }

  function updateMveaParentSelect(potentialParents) {
    var select = document.getElementById('attribute-mvea-parent');
    // Cache the current value
    var value = select.value;

    // Reset current options    
    select.innerHTML = "";

    // We need to make sure there's at least one option so SecurityComponent
    // doesn't freak out.
    var newOptions = '<option value=""></option>';

    potentialParents.forEach(parentModel => {
      newOptions += '<option value="'+parentModel+'">'+parentModel+'</option>';
    })

    select.innerHTML = newOptions;

    // Reset the current value (which may or may not still be valid)
    select.value = value;
  }

  function updateValidityGadgets(isPageLoad) {
    var vtype = document.getElementById('default-value-validity-type').value;

    if(vtype == 'after') {
      hideFields(['default-value-datetime'], isPageLoad);
      showFields(['default-value'], isPageLoad);
    } else if(vtype == 'on') {
      hideFields(['default-value'], isPageLoad);
      showFields(['default-value-datetime'], isPageLoad);
    } else {
      hideFields(['default-value', 'default-value-datetime'], isPageLoad);
    }
  }

  function jsLocalOnLoad() {
    updateGadgets(true);
    populateFields();
  }

  function jsLocalOnSubmit() {
// comanage.js references this in jsOnSubmitCallHooks() (copied from v4)
// but nothing calls that funciton
    // Reset the MVEA Parent Select for SecurityComponent
//    showFields(['attribute-mvea-parent'], false);
//    updateMveaParentSelect(['Person', 'PersonRole']);
  }
</script>
  
<?php
// This view does currently not support read-only
if($vv_action == 'add' || $vv_action == 'edit') {
  print $this->Field->control('label');

  print $this->Field->control('description');

  print $this->Field->control(
    fieldName: 'attribute',
    options: [
      'onChange' => 'updateGadgets()'
    ]
  );

  print $this->Field->control(
    fieldName: 'attribute_mvea_parent',
    controlType: 'select',
    /* options: [
      // We default to an empty list then dynamically populate it
      'options' => ['Person', 'PersonRole']
    ]*/
  );

  // This field is called attribute_type and not attribute_type_id because we want this
  // to behave as a hidden value populated by the appropriate select, and we don't want
  // Cake to implement foreign key automagic.
  print $this->Field->control(
    fieldName: 'attribute_type',
    controlType: 'text'
  );

  // These are the actual selects that will render for the appropriate Attribute
  print $this->Field->control(
    fieldName: 'address_type_id',
    // Because these fields don't exist in the database, we need to explicitly set the controlType
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('address-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'email_address_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('email-address-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'identifier_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('identifier-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'name_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('name-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'pronoun_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('pronoun-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'telephone_number_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('telephone-number-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'url_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-type').value = document.getElementById('url-type-id').value"
    ]
  );

  print $this->Field->control('attribute_language');

  print $this->Field->control('attribute_tag');

  print $this->Field->control('status');

  print $this->Field->control('ordr');

  print $this->Field->control(
    fieldName: 'default_value_validity_type',
    controlType: 'select',
    options: [
      'options' => [
        'on'    => __d('core_enroller', 'enumeration.DefaultValueValidityType.on'),
        'after' => __d('core_enroller', 'enumeration.DefaultValueValidityType.after')
      ],
//      'empty' => false,
      'onChange' => 'updateValidityGadgets()'
    ]
  );

  // The default value is always stored in default_value, however for select based fields
  // (such as cou_id or affiliation) the value is copied into default_value and the
  // field specific attribute is used for display purposes only
  print $this->Field->control('default_value');

  print $this->Field->control(
    fieldName: 'default_value_affiliation_type_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('default-value').value = document.getElementById('default-value-affiliation-type-id').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'default_value_cou_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('default-value').value = document.getElementById('default-value-cou-id').value"
    ]
  );

  print $this->Field->dateControl(
    fieldName: 'default_value_datetime',
    options: [
    ]
  );

  print $this->Field->control('default_value_env_name');

  print $this->Field->control(
    fieldName: 'default_value_group_id',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('default-value').value = document.getElementById('default-value-group-id').value"
    ]
  );

  print $this->Field->control('required', ['default' => true]);

  // Like attribute_type, this is a "behind the scenes" field that is not directly edited
  print $this->Field->control('attribute_required_fields');

  print $this->Field->control(
    fieldName: 'address_required_fields',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-required-fields').value = document.getElementById('address-required-fields').value"
    ]
  );

  print $this->Field->control(
    fieldName: 'name_required_fields',
    controlType: 'select',
    options: [
      'onChange' => "document.getElementById('attribute-required-fields').value = document.getElementById('name-required-fields').value"
    ]
  );

  print $this->Field->control('modifiable', ['default' => true]);

  print $this->Field->control('hidden');
}
