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
 * http://www.apache.org/licenses/LICENSE-2.0.html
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

use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use CoreApi\Lib\Utils\MessageFilter;
use CoreApi\Lib\Utils\Utilities;

/**
 * Trait PersonProfileUpsertTrait
 *
 * Provides functionality to handle operations related to upserting Person profile data, such as normalizing
 * inbound data, extracting identifiers, and reconciling related associations (e.g., EmailAddresses, Identifiers,
 * PersonRoles, etc.).
 *
 *  Upsert rules (Person Profiles API v2) — how inbound payload is applied.
 *
 *  ## Scope / target selection
 *  - Create (POST): creates a new 'People' row in the CO from 'Person' fields, then applies any provided
 *    association blocks.
 *  - Update (PUT): the URL identifier resolves the target 'Person.id' (via the configured identifier type).
 *    If 'Person.meta.id' is present in the payload, it must match the resolved 'Person.id' or the request fails.
 *
 *  ## Metadata handling (all models)
 *  - Inbound 'meta.*' is treated as system metadata and is ignored, except 'meta.id'.
 *  - If 'meta.id' is present, it is used as the record identifier for update semantics (ie 'update this row').
 *  - Any attempt to supply other metadata/system fields does not get persisted.
 *
 *  ## ExternalIdentity handling
 *  - 'ExternalIdentity' is read-only for this API.
 *  - If the payload includes 'ExternalIdentity', it is ignored entirely (no update/delete).
 *
 *  ## Person (People) handling
 *  - 'Person' is required in the payload.
 *  - 'co_id' is forced from the route (payload cannot override CO scoping).
 *  - Other 'Person' fields are patched onto the existing 'People' entity (update) or used for the new entity (create),
 *    subject to the metadata filtering rules above.
 *
 *  ## Association blocks ('replace these sets' semantics)
 *  Applies to each supported top-level block ONLY if that key is present in the payload:
 *  'EmailAddress', 'Identifier', 'Name', 'Url', 'GroupMember', 'PersonRole' (and role-level 'Address',
 *  'AdHocAttribute', 'TelephoneNumber').
 *
 *  For a given association block that is present:
 *  - Existing records are loaded for that set and reconciled against the inbound list.
 *  - Update: if an incoming element has 'meta.id' (=> 'id'), that exact existing record is patched and saved.
 *    - If an 'id' is provided but does not belong to the current Person / parent set, the request fails (400).
 *  - Create: if an incoming element has no 'meta.id', a new record is created and linked to the parent.
 *  - Delete missing: any existing record in that set whose 'id' is not present in the inbound list is deleted.
 *
 *  For association blocks that are omitted from the payload:
 *  - No reconciliation occurs (the existing DB set is left unchanged).
 *  - To delete all records for an association, include the association key with an empty list (eg 'EmailAddress': []).
 *  - To delete some records, include only the records you want to keep; any existing records not referenced by 'meta.id'
 *    in the inbound list will be deleted.
 *
 *
 *  ## Nested role MVEAs (PersonRole children)
 *  - 'PersonRole' itself is reconciled using the same replace-set rules above.
 *  - For each incoming 'PersonRole', nested blocks ('Address', 'AdHocAttribute', 'TelephoneNumber') are reconciled
 *    against that specific role, using the same update/create/delete-missing rules, but only when the nested key
 *    is present under that role in the payload.
 *
 *  ## Type label mapping
 *  - Where supported, inbound string labels like 'type' / 'affiliation' are mapped to '*_type_id' via the Types table.
 *    (eg 'EmailAddress.type' -> 'email_addresses.type_id', 'PersonRole.affiliation' -> 'person_roles.affiliation_type_id').
 *
 *  ## Date/time normalization
 *  - Inbound 'valid_from' / 'valid_through' strings (where present) are normalized to 'Y-m-d H:i:s' before save;
 *    empty string becomes 'null'.
 */

trait PersonProfileUpsertTrait
{
  /**
   * Apply related objects (hasMany + nested role MVEAs) as "replace these sets":
   * - meta.* ignored except meta.id
   * - if incoming record has id => update that record
   * - if incoming record has no id => create new record
   * - if an existing record id is not present in incoming list => delete it
   *
   * NOTE: associations are only reconciled when the corresponding top-level key is present.
   *
   * @param int $personId
   * @param int $coId
   * @param array<string,mixed> $payload
   * @param object|null $loadedPerson Optional preloaded Person (with contain)
   * @return void
   * @since  COmanage Registry v5.3.0
   */
  protected function applyPersonProfileAssociations(int $personId, int $coId, array $payload, ?object $loadedPerson = null): void
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = Utilities::getPeopleTable();

    /** @var \App\Model\Table\TypesTable $Types */
    $Types = Utilities::getTypesTable();

    if ($loadedPerson === null) {
      $contain = Utilities::getPersonProfilesTable()->getPersonProfileContain();

      $loadedPerson = $People->find()
        ->where(['People.id' => $personId, 'People.co_id' => $coId])
        ->contain($contain)
        ->firstOrFail();
    }

    foreach ($payload as $model => $modelPayload) {
      if ($model === 'Person' || $model === 'ExternalIdentity') {
        continue;
      }

      $incoming = is_array($modelPayload) ? $modelPayload : [];
      $models = Inflector::pluralize((string)$model);

      // Skip unknown/non-owned top-level blocks (eg embedded Group in GroupMember payload)
      if (!$People->associations()->has($models)) {
        continue;
      }

      // For People-level existing sets, entity properties are plural + tableized (eg telephone_numbers)
      $modelToProperty = Inflector::tableize($models);

      $modelsTable = $People->associations()->get($models)->getTarget();

      // Use the schema (works regardless of validators/behaviors)
      $hasTypeId = $modelsTable->getSchema()->hasColumn('type_id');

      if ($model === 'PersonRole') {
        $roleIdMap = $this->reconcileHasMany(
          table: $People->associations()->get($models)->getTarget(),
          existing: $loadedPerson->{$modelToProperty} ?? [],
          incoming: $incoming,
          parentFk: 'person_id',
          parentId: $personId,
          coId: $coId,
          typeSpec: [
            'field' => 'affiliation',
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

        /** @var \App\Model\Table\PersonRolesTable $PersonRoles */
        $PersonRoles = TableRegistry::getTableLocator()->get('PersonRoles');

        $existingRolesById = [];
        foreach (($loadedPerson->person_roles ?? []) as $er) {
          if (!empty($er->id)) {
            $existingRolesById[(int)$er->id] = $er;
          }
        }

        foreach ($incoming as $idx => $incomingRoleRaw) {
          if (!is_array($incomingRoleRaw)) {
            continue;
          }

          $incomingRole = Utilities::extractInboundId($incomingRoleRaw, 'PersonRole');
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
            // Skip metadata/scalars; only nested association blocks are arrays (eg Address, Url, Identifier, etc)
            if ($childKey === 'meta' || !is_array($childPayload)) {
              continue;
            }

            $childAssoc = Inflector::pluralize((string)$childKey);

            if (!$PersonRoles->associations()->has($childAssoc)) {
              continue;
            }

            $incomingChildren = $childPayload;

            $childTable = $PersonRoles->associations()->get($childAssoc)->getTarget();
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

            $this->reconcileHasMany(
              table: $childTable,
              existing: $existingRoleEntity->{$childProp} ?? [],
              incoming: $incomingChildren,
              parentFk: 'person_role_id',
              parentId: (int)$roleId,
              coId: $coId,
              typeSpec: $typeSpec,
              fieldMap: []
            );
          }
        }

        continue;
      }

      if ($hasTypeId) {
        $this->reconcileHasMany(
          table: $People->associations()->get($models)->getTarget(),
          existing: $loadedPerson->{$modelToProperty} ?? [],
          incoming: $incoming,
          parentFk: 'person_id',
          parentId: $personId,
          coId: $coId,
          typeSpec: [
            'field' => 'type',
            'attribute' => $models . '.type',
            'targetField' => 'type_id',
            'typesTable' => $Types,
          ],
          fieldMap: []
        );
      } else {
        $this->reconcileHasMany(
          table: $People->associations()->get($models)->getTarget(),
          existing: $loadedPerson->{$modelToProperty} ?? [],
          incoming: $incoming,
          parentFk: 'person_id',
          parentId: $personId,
          coId: $coId,
          typeSpec: null,
          fieldMap: []
        );
      }
    }
  }

  /**
   * Reconcile a hasMany set using "id-present => update, id-absent => insert, missing => delete".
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
  protected function reconcileHasMany(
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

      $data = Utilities::extractInboundId($raw, $table->getAlias());
      $data = MessageFilter::filterMetadataInbound($data, $table->getAlias());

      // Apply field mapping (API field => DB field)
      foreach ($fieldMap as $apiField => $dbField) {
        if (array_key_exists($apiField, $raw)) {
          $data[$dbField] = $raw[$apiField];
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

          $data[$targetField] = $Types->getTypeId($coId, $attribute, $raw[$apiTypeField]);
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
          // Special-case: for GroupMembers creates, avoid triggering a failing save
          // (which may rollback nested transactions) by checking if it already exists.
          if ($table->getAlias() === 'GroupMembers') {
            $conditions = [
              $parentFk => $parentId,
            ];

            if (array_key_exists('group_id', $data)) {
              $conditions['group_id'] = (int)$data['group_id'];
            }

            // For manual memberships, group_nesting_id is typically NULL.
            if (!array_key_exists('group_nesting_id', $data) || $data['group_nesting_id'] === null || $data['group_nesting_id'] === '') {
              $conditions[] = function (\Cake\Database\Expression\QueryExpression $exp) {
                return $exp->isNull('group_nesting_id');
              };
            } else {
              $conditions['group_nesting_id'] = (int)$data['group_nesting_id'];
            }

            $existingEntity = $table->find()->where($conditions)->first();
            if (!empty($existingEntity?->id)) {
              $seenIds[(int)$existingEntity->id] = true;
              continue;
            }
          }

          $entity = $table->newEntity($data);
          $table->saveOrFail($entity);

          if ($returnsNewIdMap) {
            $newIdMap[(int)$idx] = (int)$entity->id;
          }
        }
      } catch (PersistenceFailedException $e) {
        $errors = $e->getEntity()->getErrors();
        $flat = [];

        $walk = function (array $node, string $prefix = '') use (&$walk, &$flat): void {
          foreach ($node as $k => $v) {
            $key = $prefix === '' ? (string)$k : ($prefix . '.' . (string)$k);
            if (is_array($v)) {
              $isLeaf = true;
              foreach ($v as $vv) {
                if (is_array($vv)) {
                  $isLeaf = false;
                  break;
                }
              }

              if ($isLeaf) {
                foreach ($v as $msg) {
                  if ($msg !== null && $msg !== '') {
                    $flat[] = $key . ': "' . (string)$msg . '"';
                  }
                }
              } else {
                $walk($v, $key);
              }
            } elseif ($v !== null && $v !== '') {
              $flat[] = $key . ': "' . (string)$v . '"';
            }
          }
        };

        if (is_array($errors) && !empty($errors)) {
          $walk($errors);
        }

        $model = $table->getAlias();
        $op = !empty($id) ? 'update' : 'create';
        $detail = !empty($flat) ? implode(', ', $flat) : $e->getMessage();

        throw new BadRequestException("Invalid {$model} at index {$idx} during {$op}: {$detail}");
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
