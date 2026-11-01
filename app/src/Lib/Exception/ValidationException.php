<?php
/**
 * COmanage Registry Validation Exception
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Lib\Exception;

use Cake\Datasource\EntityInterface;
use Cake\Utility\Hash;

class ValidationException extends \InvalidArgumentException {
  // Validation errors, keyed on field (or label), each an array of rule => message
  protected array $errors = [];

  /**
   * Constructor.
   *
   * @since  COmanage Registry v5.4.0
   * @param  array  $errors   Validation errors, keyed on field (or label), each an array of rule => message
   */

  public function __construct(array $errors) {
    $this->errors = $errors;

    parent::__construct(implode('; ', $this->getMessages()));
  }

  /**
   * Construct a Validation Exception from the errors of an entity, eg after a failed save.
   *
   * @since  COmanage Registry v5.4.0
   * @param  EntityInterface $entity  Entity with errors
   * @return static                   Validation Exception
   */

  public static function fromEntity(EntityInterface $entity): static {
    return new static($entity->getErrors());
  }

  /**
   * Obtain the validation errors.
   *
   * @since  COmanage Registry v5.4.0
   * @return array  Validation errors, keyed on field (or label), each an array of rule => message
   */

  public function getErrors(): array {
    return $this->errors;
  }

  /**
   * Obtain the validation errors as a list of human readable messages.
   *
   * @since  COmanage Registry v5.4.0
   * @return array  Messages, each formatted as "<field or label>: <message>"
   */

  public function getMessages(): array {
    $messages = [];

    foreach($this->errors as $label => $fieldErrors) {
      foreach((array)$fieldErrors as $msg) {
        // Nested entity errors (eg associated records) are flattened
        if(is_array($msg)) {
          $msg = implode(', ', array_filter(array_map(
            fn($m) => is_scalar($m) ? (string)$m : null,
            Hash::flatten($msg)
          )));
        }

        $messages[] = $label . ': ' . $msg;
      }
    }

    return $messages;
  }
}
