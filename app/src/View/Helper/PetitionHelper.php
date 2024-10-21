<?php
/**
 * COmanage Registry Petition Helper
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

namespace App\View\Helper;

use App\Lib\Util\StringUtilities;
use App\Lib\Util\TableUtilities;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\View\Helper;
use CoreEnroller\Model\Table\EnrollmentAttributesTable;

class PetitionHelper extends Helper
{
  protected ?object $enrollmentAttributesTable = null;

  // The current entity, if edit or view
  protected ?object $entity = null;

  public function initialize(array $config): void
  {
    parent::initialize($config);
    $this->entity = $this->getView()->get('vv_obj');
    $this->enrollmentAttributesTable = new EnrollmentAttributesTable();
  }

    /**
     * Get the
     *
     * @param   string  $attribute
     *
     * @return array
     * @since  COmanage Registry v5.0.0
     */
  public function getSupportedEnrollmentAttribute(string $attribute): array
  {
    return $this->enrollmentAttributesTable->supportedAttributes()[$attribute];
  }

  public function populateAutoViewVars(): void
  {
    foreach ($this->enrollmentAttributesTable->calculateAutoViewVars(2, $this->entity) as $vvar => $value) {
      $this->getView()->set($vvar, $value);
    }
  }
}