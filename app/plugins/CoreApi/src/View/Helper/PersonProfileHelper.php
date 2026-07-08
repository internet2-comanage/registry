<?php
declare(strict_types=1);

/**
 * COmanage Registry Core API Person Profiles API v2 View Helper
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

namespace CoreApi\View\Helper;

use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\View\Helper;
use CoreApi\Lib\Utils\MessageFilter;

class PersonProfileHelper extends Helper
{
  /**
   * Cache for resolved type labels keyed by type_id.
   *
   * @var array<int, string>
   *
   * @since COmanage v5.3.0
   */
  protected array $typeLabelCache = [];

  /**
   * Cache for schema columns keyed by model key (eg "EmailAddress") and by table alias.
   *
   * @var array<string, array<int, string>>
   */
  protected array $schemaColumnsCache = [];

  /**
   * Resolve a type_id to a human label using the Types table.
   *
   * @param int|null $typeId
   * @return string|null
   *
   * @since COmanage v5.3.0
   */
  public function typeLabel(?int $typeId): ?string
  {
    if (empty($typeId)) {
      return null;
    }

    if (isset($this->typeLabelCache[$typeId])) {
      return $this->typeLabelCache[$typeId];
    }

    $Types = TableRegistry::getTableLocator()->get('Types');

    try {
      $label = (string)$Types->getTypeLabel($typeId);
    } catch (\Exception $e) {
      $label = null;
    }

    if ($label !== null) {
      $this->typeLabelCache[$typeId] = $label;
    }

    return $label;
  }

  /**
   * Format a full Person profile payload dynamically:
   * - uses whatever schema columns/associations are present on the entity
   * - moves metadata/system fields into "meta" (via MessageFilter)
   * - keeps schema columns as first class keys
   * - adds "type" label when a "type_id" field exists (keeps type_id too)
   *
   * @param object $person
   * @return array<string, mixed>
   *
   * @since COmanage v5.3.0
   */
  public function formatPersonProfile(object $person): array
  {
    $raw = $this->splitRootRecord($person, 'Person');

    $out = [];
    foreach ($raw as $modelName => $record) {
      $filtered = MessageFilter::filterMetadataOutbound([$modelName => $record], $modelName);
      $out[$modelName] = $filtered[$modelName] ?? [];
    }

    return $this->addDerivedFieldsRecursive($out);
  }

  /**
   * Split the root Person entity into the v2-ish response shape:
   *   [
   *     'Person' => [columns...],
   *     'EmailAddress' => [[...], ...],
   *     'Identifier' => [[...], ...],
   *     ...
   *   ]
   *
   * Associations are detected dynamically based on arrays returned by toArray().
   *
   * IMPORTANT:
   * normalizeEntityToArray() already converts association property names
   * (eg email_addresses) into model keys (eg EmailAddress). Do not inflect again here.
   *
   * @param object $entity
   * @param string $rootModelName
   * @return array<string, mixed>
   */
  protected function splitRootRecord(object $entity, string $rootModelName): array
  {
    $arr = $this->normalizeEntityToArray($entity, $rootModelName);

    $root = [];
    $associations = [];

    foreach ($arr as $k => $v) {
      if (is_array($v)) {
        $associations[$k] = $v;
        continue;
      }

      $root[$k] = $v;
    }

    $out = [
      $rootModelName => $root,
    ];

    foreach ($associations as $modelKey => $value) {
      $out[(string)$modelKey] = $value;
    }

    return $out;
  }

  /**
   * Convert an entity into an array, recursively:
   * - converts association property names to Model keys (eg email_addresses => EmailAddress)
   * - normalizes enums to scalars
   * - restricts scalar keys to schema columns for the resolved table
   *
   * @param object $entity
   * @param string $modelName
   * @return array<string, mixed>
   */
  protected function normalizeEntityToArray(object $entity, string $modelName): array
  {
    $arr = method_exists($entity, 'toArray') ? (array)$entity->toArray() : (array)$entity;

    return $this->normalizeRecordArray($arr, $modelName);
  }

  /**
   * Normalize a record array recursively, renaming association keys to model keys.
   * Scalar keys are restricted to the model's schema columns.
   *
   * @param array<string, mixed> $record
   * @param string $modelName
   * @return array<string, mixed>
   */
  protected function normalizeRecordArray(array $record, string $modelName): array
  {
    $out = [];

    $schemaColumns = $this->getSchemaColumnsForModelKey($modelName);
    $schemaColumnSet = $schemaColumns !== null ? array_fill_keys($schemaColumns, true) : null;

    foreach ($record as $k => $v) {
      $key = (string)$k;

      if ($v instanceof \BackedEnum) {
        if ($schemaColumnSet === null || isset($schemaColumnSet[$key])) {
          $out[$key] = $v->value;
        }
        continue;
      }

      if (is_array($v)) {
        $assocModel = Inflector::classify($key);

        if (array_is_list($v)) {
          $items = [];
          foreach ($v as $idx => $item) {
            if (is_object($item)) {
              $items[$idx] = $this->normalizeEntityToArray($item, $assocModel);
            } elseif (is_array($item)) {
              $items[$idx] = $this->normalizeRecordArray($item, $assocModel);
            } else {
              $items[$idx] = $item;
            }
          }
          $out[$assocModel] = $items;
          continue;
        }

        $out[$assocModel] = $this->normalizeRecordArray($v, $assocModel);
        continue;
      }

      if ($schemaColumnSet === null || isset($schemaColumnSet[$key])) {
        $out[$key] = $v;
      }
    }

    return $out;
  }

  /**
   * Get schema columns for a given API model key (eg "PersonRole" or "EmailAddress").
   *
   * Returns null if the table cannot be resolved (fallback: do not enforce schema).
   *
   * @param string $modelKey
   * @return array<int,string>|null
   */
  protected function getSchemaColumnsForModelKey(string $modelKey): ?array
  {
    if (isset($this->schemaColumnsCache[$modelKey])) {
      return $this->schemaColumnsCache[$modelKey];
    }

    $tableAlias = $this->modelKeyToTableAlias($modelKey);
    if ($tableAlias === null) {
      return null;
    }

    $cacheKey = 'table:' . $tableAlias;
    if (isset($this->schemaColumnsCache[$cacheKey])) {
      $this->schemaColumnsCache[$modelKey] = $this->schemaColumnsCache[$cacheKey];
      return $this->schemaColumnsCache[$modelKey];
    }

    try {
      $table = TableRegistry::getTableLocator()->get($tableAlias);
      $columns = $table->getSchema()->columns();
    } catch (\Throwable $e) {
      return null;
    }

    $this->schemaColumnsCache[$cacheKey] = $columns;
    $this->schemaColumnsCache[$modelKey] = $columns;

    return $columns;
  }

  /**
   * Map API model keys to Cake table aliases.
   *
   * @param string $modelKey
   * @return string|null
   */
  protected function modelKeyToTableAlias(string $modelKey): ?string
  {
    if ($modelKey === 'Person') {
      return 'People';
    }

    return Inflector::pluralize($modelKey);
  }

  /**
   * Add derived fields recursively.
   * Current behavior:
   * - if "type_id" is present and no "type" exists, add "type" label (keeps type_id too)
   *
   * @param mixed $node
   * @return mixed
   */
  protected function addDerivedFieldsRecursive(mixed $node): mixed
  {
    if (!is_array($node)) {
      return $node;
    }

    if (!$this->isAssoc($node)) {
      foreach ($node as $i => $item) {
        $node[$i] = $this->addDerivedFieldsRecursive($item);
      }
      return $node;
    }

    foreach ($node as $k => $v) {
      $node[$k] = $this->addDerivedFieldsRecursive($v);
    }

    if (array_key_exists('type_id', $node) && !array_key_exists('type', $node)) {
      $typeId = $node['type_id'];
      $typeId = is_int($typeId) ? $typeId : (is_numeric($typeId) ? (int)$typeId : null);

      $node['type'] = $this->typeLabel($typeId);
    }

    // PersonRole / ExternalIdentityRole: expose affiliation as the Types.value for affiliation_type_id
    if (array_key_exists('affiliation_type_id', $node) && !array_key_exists('affiliation', $node)) {
      $affTypeId = $node['affiliation_type_id'];
      $affTypeId = is_int($affTypeId) ? $affTypeId : (is_numeric($affTypeId) ? (int)$affTypeId : null);

      $node['affiliation'] = $this->typeLabel($affTypeId);

      // Remove the *_type_id field per desired API shape
      unset($node['affiliation_type_id']);
    }

    // If any affiliation object slipped in (eg due to contain), remove it
    if (array_key_exists('AffiliationType', $node) && is_array($node['AffiliationType'])) {
      unset($node['AffiliationType']);
    }

    return $node;
  }

  /**
   * @param array<mixed> $arr
   * @return bool
   */
  protected function isAssoc(array $arr): bool
  {
    return !array_is_list($arr);
  }
}
