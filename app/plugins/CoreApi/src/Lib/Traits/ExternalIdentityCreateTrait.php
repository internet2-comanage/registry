<?php
/**
 * COmanage Registry Core API Person Profiles API v2 Controller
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

namespace CoreApi\Lib\Traits;

use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use CoreApi\Lib\Utils\MessageFilter;
use CoreApi\Lib\Utils\Utilities;

trait ExternalIdentityCreateTrait
{
  protected const EXTERNAL_IDENTITY_CONTAIN_BLACKLIST = [
    'ExtIdentitySourceRecords',
    'HistoryRecords',
    'JobHistoryRecords',
  ];

  /**
   * Create ExternalIdentity records (and their associations) from a Person Profile API payload.
   *
   * This helper is intentionally create-only: call it only after a new Person is created.
   *
   * @param int $personId
   * @param int $coId
   * @param array<string,mixed> $payload
   * @return void
   * @since  COmanage Registry v5.3.0
   */
  protected function createExternalIdentitiesFromPayload(int $personId, int $coId, array $payload): void
  {
    if (!array_key_exists('ExternalIdentity', $payload)) {
      return;
    }

    $incomingEis = is_array($payload['ExternalIdentity']) ? $payload['ExternalIdentity'] : [];

    foreach ($incomingEis as $eiRaw) {
      if (!is_array($eiRaw)) {
        continue;
      }

      $this->createExternalIdentityWithAssociations($personId, $coId, $eiRaw);
    }
  }

  /**
   * Create one ExternalIdentity and then save its associations incrementally.
   *
   * This is intentionally "create-only" and not reconcile/replace semantics.
   *
   * @param int $personId
   * @param int $coId
   * @param array<string,mixed> $externalIdentityRaw
   * @return int ExternalIdentity.id
   * @since  COmanage Registry v5.3.0
   */
  protected function createExternalIdentityWithAssociations(int $personId, int $coId, array $externalIdentityRaw): int
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = Utilities::getPeopleTable();

    $ExternalIdentities = $People->associations()->get('ExternalIdentities')->getTarget();

    // 1) Create ExternalIdentity row (only scalar/root fields)
    $ei = MessageFilter::filterMetadataInbound($externalIdentityRaw, 'ExternalIdentity', [
      'person_id',
      'external_identity_source_id',
    ]);

    $ei = Utilities::normalizeInboundDateTimes($ei);
    $ei['person_id'] = $personId;

    // Required field: status
    if (!array_key_exists('status', $ei) || $ei['status'] === null || $ei['status'] === '') {
      $ei['status'] = 'A';
    }

    try {
      $entity = $ExternalIdentities->newEntity($ei);
      $ExternalIdentities->saveOrFail($entity);
    } catch (PersistenceFailedException $e) {
      $errors = $e->getEntity()->getErrors();
      $detail = json_encode($errors);
      throw new BadRequestException("Invalid ExternalIdentity during create: " . ($detail ?: $e->getMessage()));
    }

    $externalIdentityId = (int)$entity->id;

    // 2) Add top-level EI associations one by one (create-only)
    $this->applyExternalIdentityAssociations(
      externalIdentityId: $externalIdentityId,
      coId: $coId,
      externalIdentityRaw: $externalIdentityRaw
    );

    return $externalIdentityId;
  }

  /**
   * Create-only association saves for an ExternalIdentity.
   *
   * @param int $externalIdentityId
   * @param int $coId
   * @param array<string,mixed> $externalIdentityRaw
   * @return void
   * @since  COmanage Registry v5.3.0
   */
  protected function applyExternalIdentityAssociations(int $externalIdentityId, int $coId, array $externalIdentityRaw): void
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = Utilities::getPeopleTable();

    /** @var \App\Model\Table\TypesTable $Types */
    $Types = Utilities::getTypesTable();

    $ExternalIdentities = $People->associations()->get('ExternalIdentities')->getTarget();

    // Load existing sets for reconcile*() using model associations (no hardcoding)
    $contain = $this->getExternalIdentityContain($ExternalIdentities);

    $loadedEi = $ExternalIdentities->find()
      ->where(['ExternalIdentities.id' => $externalIdentityId])
      ->contain($contain)
      ->firstOrFail();

    foreach ($externalIdentityRaw as $model => $modelPayload) {
      // Skip metadata/scalars; only nested association blocks are arrays
      if ($model === 'meta' || !is_array($modelPayload)) {
        continue;
      }

      $incoming = $modelPayload;
      $models = Inflector::pluralize((string)$model);

      // Skip unknown/non-owned blocks
      if (!$ExternalIdentities->associations()->has($models)) {
        continue;
      }

      $modelsAssoc = $ExternalIdentities->associations()->get($models);
      $modelsTable = $modelsAssoc->getTarget();

      // For EI-level existing sets, entity properties are plural + tableized
      $modelToProperty = Inflector::tableize($models);

      // Use the schema (works regardless of validators/behaviors)
      $hasTypeId = $modelsTable->getSchema()->hasColumn('type_id');

      // ExternalIdentityRole is special: affiliation => affiliation_type_id, and supports nested role MVEAs
      if ($model === 'ExternalIdentityRole') {
        $roleIdMap = $this->reconcileExternalIdentityHasMany(
          table: $modelsTable,
          existing: $loadedEi->{$modelToProperty} ?? [],
          incoming: $incoming,
          parentFk: 'external_identity_id',
          parentId: $externalIdentityId,
          coId: $coId,
          typeSpec: [
            'field' => 'affiliation',
            // IMPORTANT: types are configured under PersonRoles.affiliation_type, not ExternalIdentityRoles.affiliation_type
            'attribute' => 'PersonRoles.affiliation_type',
            'targetField' => 'affiliation_type_id',
            'typesTable' => $Types,
          ],
          fieldMap: [
            'o' => 'organization',
            'ou' => 'department',
          ],
          returnsNewIdMap: true
        );

        /** @var \App\Model\Table\ExternalIdentityRolesTable $ExternalIdentityRoles */
        $ExternalIdentityRoles = TableRegistry::getTableLocator()->get('ExternalIdentityRoles');

        $existingRolesById = [];
        foreach (($loadedEi->external_identity_roles ?? []) as $er) {
          if (!empty($er->id)) {
            $existingRolesById[(int)$er->id] = $er;
          }
        }

        foreach ($incoming as $idx => $incomingRoleRaw) {
          if (!is_array($incomingRoleRaw)) {
            continue;
          }

          $incomingRole = Utilities::extractInboundId($incomingRoleRaw, 'ExternalIdentityRole');
          $roleId = $incomingRole['id'] ?? null;

          if (empty($roleId) && isset($roleIdMap[$idx])) {
            $roleId = (int)$roleIdMap[$idx];
          }

          if (empty($roleId)) {
            continue;
          }

          $existingRoleEntity = $existingRolesById[(int)$roleId] ?? null;

          // Reconcile role-level children dynamically for any nested association key present in payload
          foreach ($incomingRoleRaw as $childKey => $childPayload) {
            if ($childKey === 'meta' || !is_array($childPayload)) {
              continue;
            }

            $childAssoc = Inflector::pluralize((string)$childKey);

            if (!$ExternalIdentityRoles->associations()->has($childAssoc)) {
              continue;
            }

            $childTable = $ExternalIdentityRoles->associations()->get($childAssoc)->getTarget();
            $childHasTypeId = $childTable->getSchema()->hasColumn('type_id');
            $childProp = Inflector::tableize($childAssoc);

            $typeSpec = null;
            if ($childHasTypeId) {
              $typeSpec = [
                'field' => 'type',
                'attribute' => $childAssoc . '.type',
                'targetField' => 'type_id',
                'typesTable' => $Types,
              ];
            }

            $this->reconcileExternalIdentityHasMany(
              table: $childTable,
              existing: $existingRoleEntity->{$childProp} ?? [],
              incoming: $childPayload,
              parentFk: 'external_identity_role_id',
              parentId: (int)$roleId,
              coId: $coId,
              typeSpec: $typeSpec,
              fieldMap: []
            );
          }
        }

        continue;
      }

      $typeSpec = null;
      if ($hasTypeId) {
        $typeSpec = [
          'field' => 'type',
          'attribute' => $models . '.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ];
      }

      $this->reconcileExternalIdentityHasMany(
        table: $modelsTable,
        existing: $loadedEi->{$modelToProperty} ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: $typeSpec,
        fieldMap: []
      );
    }
  }

  /**
   * Build the contain graph for ExternalIdentity loads for reconciliation.
   *
   * This keeps the logic intentionally simple:
   * - include all ExternalIdentities hasOne/hasMany associations
   * - for ExternalIdentityRoles, include their hasOne/hasMany associations as a second level
   *
   * @param Table $externalIdentitiesTable
   * @return array
   * @since COmanage Registry v5.3.0
   */
  protected function getExternalIdentityContain(Table $externalIdentitiesTable): array
  {
    $contain = $this->getOwnedAssociationNames($externalIdentitiesTable);

    if ($externalIdentitiesTable->associations()->has('ExternalIdentityRoles')) {
      $externalIdentityRolesTarget = $externalIdentitiesTable->associations()->get('ExternalIdentityRoles')->getTarget();

      $externalIdentityRolesContain = $this->getOwnedAssociationNames($externalIdentityRolesTarget);

      // Do NOT include the PersonRoles hasOne here. In ExternalIdentityRolesTable this is
      // exposed via property "pipelined_person_role" and becomes "PipelinedPersonRole" in output.
      $externalIdentityRolesContain = array_values(array_filter(
        $externalIdentityRolesContain,
        static fn(string $name): bool => $name !== 'PersonRoles'
      ));

      $contain = $this->replaceContainEntry($contain, 'ExternalIdentityRoles', $externalIdentityRolesContain);
    }

    return $contain;
  }

  /**
   * Return the names of hasMany/hasOne associations for a table.
   *
   * @param Table $table
   * @return array<int,string>
   * @since COmanage Registry v5.3.0
   */
  protected function getOwnedAssociationNames(Table $table): array
  {
    $names = [];

    $associations = $table->associations()->getByType(['hasMany', 'hasOne']);

    foreach ($associations as $assoc) {
      $asocName = $assoc->getName();
      if (!in_array($asocName, self::EXTERNAL_IDENTITY_CONTAIN_BLACKLIST, true)) {
        $names[] = $asocName;
      }
    }

    sort($names);

    return $names;
  }

  /**
   * Replace a top-level contain entry (eg "ExternalIdentityRoles") with a nested contain definition.
   *
   * Works whether the entry is a numeric element ("ExternalIdentityRoles") or already keyed.
   *
   * @param array $contain
   * @param string $name
   * @param array $nested
   * @return array
   * @since COmanage Registry v5.3.0
   */
  protected function replaceContainEntry(array $contain, string $name, array $nested): array
  {
    $out = [];
    foreach ($contain as $k => $v) {
      if (is_int($k) && $v === $name) {
        continue;
      }
      if (is_string($k) && $k === $name) {
        continue;
      }
      $out[$k] = $v;
    }

    $out[$name] = $nested;

    return $out;
  }

  /**
   * Reconcile a hasMany set using "id-present => update, id-absent => insert, missing => delete".
   *
   * Named uniquely to avoid trait collision with PersonProfileUpsertTrait::reconcileHasMany().
   *
   * @param \Cake\ORM\Table $table
   * @param iterable $existing
   * @param array<int,mixed> $incoming
   * @param string $parentFk
   * @param int $parentId
   * @param int $coId
   * @param array<string,mixed>|null $typeSpec
   * @param array<string,string> $fieldMap
   * @param bool $returnsNewIdMap
   * @return array<int,int> Map of incoming index => newly created id (only when $returnsNewIdMap=true)
   * @since  COmanage Registry v5.3.0
   */
  protected function reconcileExternalIdentityHasMany(
    \Cake\ORM\Table $table,
    iterable $existing,
    array $incoming,
    string $parentFk,
    int $parentId,
    int $coId,
    ?array $typeSpec,
    array $fieldMap,
    bool $returnsNewIdMap = false
  ): array {
    $existingById = [];
    foreach ($existing as $e) {
      if (!empty($e->id)) {
        $existingById[(int)$e->id] = $e;
      }
    }

    $seenIds = [];
    $newIdMap = [];

    foreach ($incoming as $idx => $raw) {
      if (!is_array($raw)) {
        continue;
      }

      $data = Utilities::extractInboundId($raw);
      $data = MessageFilter::filterMetadataInbound($data, $table->getAlias());

      // Apply field mapping (API field => DB field)
      foreach ($fieldMap as $apiField => $dbField) {
        if (array_key_exists($apiField, $raw)) {
          $data[$dbField] = $raw[$apiField];
        }
      }

      // Default required status for ExternalIdentityRoles if missing/empty
      if ($table->getAlias() === 'ExternalIdentityRoles') {
        if (!array_key_exists('status', $data) || $data['status'] === null || $data['status'] === '') {
          $data['status'] = 'A';
        }
      }

      // Type mapping (API "type"/etc label => type_id)
      if ($typeSpec !== null) {
        $apiTypeField = (string)$typeSpec['field'];
        $attribute = (string)$typeSpec['attribute'];
        $targetField = (string)$typeSpec['targetField'];

        if (array_key_exists($apiTypeField, $raw) && is_string($raw[$apiTypeField]) && $raw[$apiTypeField] !== '') {
          /** @var \App\Model\Table\TypesTable $Types */
          $Types = $typeSpec['typesTable'];

          try {
            $data[$targetField] = $Types->getTypeId($coId, $attribute, $raw[$apiTypeField]);
          } catch (RecordNotFoundException $e) {
            throw new BadRequestException(
              "Unknown type label for {$table->getAlias()} at index {$idx}: "
              . "attribute='{$attribute}', value='{$raw[$apiTypeField]}', coId={$coId}"
            );
          }
        }
      }

      $data = Utilities::normalizeInboundDateTimes($data);
      $data[$parentFk] = $parentId;

      $id = $data['id'] ?? null;

      try {
        if (!empty($id)) {
          $id = (int)$id;

          if (!isset($existingById[$id])) {
            throw new BadRequestException(__d('error', 'invalid.request'));
          }

          $entity = $existingById[$id];
          unset($data['id']); // avoid primary key reassignment
          $entity = $table->patchEntity($entity, $data);
          $table->saveOrFail($entity);

          $seenIds[$id] = true;
        } else {
          $entity = $table->newEntity($data);
          $table->saveOrFail($entity);

          if ($returnsNewIdMap) {
            $newIdMap[(int)$idx] = (int)$entity->id;
          }
        }
      } catch (PersistenceFailedException $e) {
        $errors = $e->getEntity()->getErrors();
        $detail = json_encode($errors);

        $model = $table->getAlias();
        $op = !empty($id) ? 'update' : 'create';

        throw new BadRequestException("Invalid {$model} at index {$idx} during {$op}: " . ($detail ?: $e->getMessage()));
      }
    }

    // Delete any existing records not present in incoming set
    foreach ($existingById as $eid => $entity) {
      if (!isset($seenIds[(int)$eid])) {
        $table->deleteOrFail($entity);
      }
    }

    return $newIdMap;
  }
}