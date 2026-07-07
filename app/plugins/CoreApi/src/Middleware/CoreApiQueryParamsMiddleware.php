<?php
/**
 * COmanage Registry Person Profiles Table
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
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreApi\Middleware;

use Cake\Utility\Inflector;
use Cake\Validation\Validation;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware to validate and normalize Core API query parameters.
 *
 * This middleware:
 * - Removes query parameters that are not in an allowlist
 * - Validates/casts allowed parameters
 * - Optionally transforms model_field query params into Model.field with enum values
 *
 * @since COmanage Registry v5.3.0
 */
class CoreApiQueryParamsMiddleware implements MiddlewareInterface
{
  /**
   * Allowed query parameter rules.
   *
   * Format (intentionally mirrors the v4 structure):
   * - 'limit' => ['integer' => ['range' => [1, 1001]]]
   * - 'direction' => ['string' => ['inList' => [['asc','desc']]]]
   * - 'identifier' => ['string' => []]  // no rule
   *
   * @var array<string, array<string, array<string, array<int, mixed>>|array<int, mixed>>>
   * @since COmanage Registry v5.3.0
   */
  protected array $allowedQueryParams = [
    'limit' => ['integer' => ['range' => [1, 1001]]],
    'direction' => ['string' => ['inList' => [['asc', 'desc']]]],
    'page' => ['integer' => ['comparison' => ['>=', 1]]],
    'person_status' => ['string' => ['customRegex' => ['regex' => '/^[A-Za-z]{1,10}$/']]],
    'organization_type' => ['string' => ['customRegex' => ['regex' => '/^[A-Za-z]{1,10}$/']]],
    'identifier' => ['string' => []],
  ];

  /**
   * Map request query params to internal "Model.field" names and (optionally) enum classes.
   *
   * If enumClass is provided, the middleware will map request value "active" to
   * EnumClass::Active and replace the query param value with the enum constant value.
   *
   * @var array<string, array{field: string, enumClass?: class-string}>
   * @since COmanage Registry v5.3.0
   */
  protected array $queryParamTransformMap = [
    // v4 style -> v5 internal
    'person_status' => [
      'field' => 'People.status',
      'enumClass' => \App\Lib\Enum\StatusEnum::class,
    ],
    // If you later add an OrganizationTypeEnum, you can wire it here similarly.
    // 'organization_type' => [
    //   'field' => 'Organizations.type',
    //   'enumClass' => \App\Lib\Enum\OrganizationTypeEnum::class,
    // ],
  ];

  /**
   * Whether to transform model_field parameters (eg person_status)
   * into Model.field and enum constant values.
   *
   * If enabled, a parameter like:
   * - person_status=active
   * becomes:
   * - CoPerson.status = StatusEnum::Active (resolved via constant())
   *
   * If the enum constant cannot be resolved, the parameter is dropped.
   *
   * @var bool
   * @since COmanage Registry v5.3.0
   */
  protected bool $transformModelFieldToEnum;

  /**
   * Constructor.
   *
   * @param bool $transformModelFieldToEnum Whether to transform model_field params into Model.field enum values
   * @since COmanage Registry v5.3.0
   */
  public function __construct(bool $transformModelFieldToEnum = true)
  {
    $this->transformModelFieldToEnum = $transformModelFieldToEnum;
  }

  /**
   * Process an incoming server request.
   *
   * @param ServerRequestInterface $request PSR-7 request
   * @param RequestHandlerInterface $handler PSR-15 request handler
   * @return ResponseInterface PSR-7 response
   * @since COmanage Registry v5.3.0
   */
  public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
  {
    $queryParams = $request->getQueryParams();

    if (!empty($queryParams)) {
      $queryParams = $this->validateQueryParams($queryParams);

      if ($this->transformModelFieldToEnum) {
        $queryParams = $this->parseQueryParams($queryParams);
      }

      $request = $request->withQueryParams($queryParams);
    }

    return $handler->handle($request);
  }

  /**
   * Validate and normalize query parameters based on the allowlist.
   *
   * Behavior:
   * - Unknown params are removed
   * - Allowed params are type-cast (integer/string)
   * - Validation rules are applied; invalid params are removed
   *
   * @param array<string, mixed> $queryParams Raw query parameters
   * @return array<string, mixed> Sanitized query parameters
   * @since COmanage Registry v5.3.0
   */
  protected function validateQueryParams(array $queryParams): array
  {
    if (empty($queryParams)) {
      return [];
    }

    $allowedNames = array_keys($this->allowedQueryParams);

    foreach (array_keys($queryParams) as $key) {
      if (!in_array($key, $allowedNames, true)) {
        unset($queryParams[$key]);
      }
    }

    foreach ($this->allowedQueryParams as $param => $validationRule) {
      if (!array_key_exists($param, $queryParams) || $queryParams[$param] === null || $queryParams[$param] === '') {
        continue;
      }

      $type = (string)key($validationRule);

      if (!$this->castType($queryParams, $param, $type)) {
        unset($queryParams[$param]);
        continue;
      }

      $rulesForType = $validationRule[$type] ?? [];

      if (empty($rulesForType)) {
        continue;
      }

      $ruleName = (string)key($rulesForType);

      if ($ruleName === '') {
        continue;
      }

      if (!$this->applyRule($ruleName, $queryParams[$param], $rulesForType[$ruleName])) {
        unset($queryParams[$param]);
      }
    }

    return $queryParams;
  }

  /**
   * Attempt to cast a query parameter to a given type.
   *
   * @param array<string, mixed> $queryParams Query parameters (modified in-place)
   * @param string $param Parameter name
   * @param string $type Target type ('integer'|'string' supported)
   * @return bool True on success, false on failure
   * @since COmanage Registry v5.3.0
   */
  protected function castType(array &$queryParams, string $param, string $type): bool
  {
    $value = $queryParams[$param];

    switch ($type) {
      case 'integer':
        if (is_int($value)) {
          return true;
        }

        if (is_string($value) && preg_match('/^-?[0-9]+$/', $value)) {
          $queryParams[$param] = (int)$value;
          return true;
        }

        return false;

      case 'string':
        if (is_scalar($value)) {
          $queryParams[$param] = (string)$value;
          return true;
        }

        return false;

      default:
        return false;
    }
  }

  /**
   * Apply a validation rule to a value.
   *
   * Supported rules:
   * - range (Cake Validation)
   * - inList (Cake Validation)
   * - comparison (Cake Validation)
   * - customRegex (preg_match)
   *
   * @param string $ruleName Rule name
   * @param mixed $value Value to validate
   * @param mixed $options Rule options (varies by rule)
   * @return bool True if valid, false otherwise
   * @since COmanage Registry v5.3.0
   */
  protected function applyRule(string $ruleName, mixed $value, mixed $options): bool
  {
    switch ($ruleName) {
      case 'range':
        if (!is_array($options) || count($options) < 2) {
          return false;
        }
        return Validation::range($value, $options[0], $options[1]);

      case 'inList':
        if (!is_array($options) || empty($options[0]) || !is_array($options[0])) {
          return false;
        }
        return Validation::inList($value, $options[0]);

      case 'comparison':
        if (!is_array($options) || count($options) < 2) {
          return false;
        }
        return Validation::comparison($value, $options[0], $options[1]);

      case 'customRegex':
        if (!is_array($options) || empty($options['regex']) || !is_string($options['regex'])) {
          return false;
        }
        return (bool)preg_match($options['regex'], (string)$value);

      default:
        return false;
    }
  }

  /**
   * Parse query parameters into internal field names, and map values to enum constants where configured.
   *
   * Notes:
   * - This does NOT attempt to guess enum classes from field names.
   * - Only parameters listed in $queryParamTransformMap are transformed.
   * - Unmapped parameters (limit/page/direction/identifier) pass through unchanged.
   *
   * @param array<string, mixed> $queryParams Validated query parameters
   * @return array<string, mixed> Parsed query parameters
   * @since COmanage Registry v5.3.0
   */
  protected function parseQueryParams(array $queryParams): array
  {
    if (empty($queryParams)) {
      return $queryParams;
    }

    $out = [];

    foreach ($queryParams as $attr => $reqValue) {
      if (!isset($this->queryParamTransformMap[$attr])) {
        $out[$attr] = $reqValue;
        continue;
      }

      $map = $this->queryParamTransformMap[$attr];
      $targetField = $map['field'];

      if (isset($map['enumClass'])) {
        $enumValue = $this->resolveEnumValue($map['enumClass'], $reqValue);

        if ($enumValue === null) {
          // If we cannot resolve the enum, drop the filter entirely
        continue;
      }

        $out[$targetField] = $enumValue;
        continue;
      }

      $out[$targetField] = $reqValue;
    }

    return $out;
  }

  /**
   * Resolve an enum constant value from a request value.
   *
   * Example:
   * - enumClass: App\Lib\Enum\StatusEnum::class
   * - reqValue:  "active"
   * Produces:
   * - constant("App\\Lib\\Enum\\StatusEnum::Active") => "A"
   *
   * Returns null if the class/constant is not defined.
   *
   * @param class-string $enumClass Enum class name (FQCN)
   * @param mixed $reqValue Request value (eg "active")
   * @return string|null Enum constant value, or null if not resolvable
   * @since COmanage Registry v5.3.0
   */
  protected function resolveEnumValue(string $enumClass, mixed $reqValue): ?string
  {
    if (!is_string($reqValue) || $reqValue === '') {
      return null;
    }

    if (!class_exists($enumClass)) {
      return null;
    }

    $constName = $enumClass . '::' . ucfirst($reqValue);

    if (!defined($constName)) {
      return null;
    }

    $val = constant($constName);

    return is_string($val) ? $val : null;
  }
}
