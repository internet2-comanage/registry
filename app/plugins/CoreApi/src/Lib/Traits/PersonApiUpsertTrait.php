<?php
/**
 * COmanage Registry Core API Person APIs Upsert Trait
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace CoreApi\Lib\Traits;

use App\Model\Entity\GroupMember;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use CoreApi\Lib\Utils\MessageFilter;
use CoreApi\Lib\Utils\Utilities;
use CoreApi\Model\Table\PersonApisTable;

/**
 * Trait PersonApiUpsertTrait
 *
 * Provides functionality to handle operations related to upserting Person API data, such as normalizing
 * inbound data, extracting identifiers, and reconciling related associations (e.g., EmailAddresses, Identifiers,
 * PersonRoles, etc.).
 *
 *  Upsert rules (Person API v2) — how inbound payload is applied.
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
 *  - 'ExternalIdentity' is read-only for this API and rejected with 400 on both create and update.
 *
 *  ## Person (People) handling
 *  - 'Person' is required in the payload.
 *  - 'co_id' is forced from the route (payload cannot override CO scoping).
 *  - Other 'Person' fields are patched onto the existing 'People' entity (update) or used for the new entity (create),
 *    subject to the metadata filtering rules above.
 *
 *  ## Association blocks ('replace these sets' semantics)
 *  Applies to each allowed top-level block ONLY if that key is present in the payload
 *  (PersonApisTable::ALLOWED_PERSON_BLOCKS, and role-level PersonApisTable::ALLOWED_ROLE_BLOCKS).
 *
 *  For a given association block that is present:
 *  - Existing records are loaded for that set and reconciled against the inbound list.
 *  - Protected records (read-only, source-managed, or memberships of automatic groups) are skipped on update and delete.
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

trait PersonApiUpsertTrait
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
   * @since  COmanage Registry v5.4.0
   */
  protected function applyPersonApiAssociations(int $personId, int $coId, array $payload, ?object $loadedPerson = null): void
  {
    /** @var \App\Model\Table\PeopleTable $People */
    $People = Utilities::getPeopleTable();

    /** @var \App\Model\Table\TypesTable $Types */
    $Types = Utilities::getTypesTable();

    if ($loadedPerson === null) {
      $contain = Utilities::getPersonApisTable()->getPersonApiContain();

      $loadedPerson = $People->find()
        ->where(['People.id' => $personId, 'People.co_id' => $coId])
        ->contain($contain)
        ->firstOrFail();
    }

    foreach (PersonApisTable::ALLOWED_PERSON_BLOCKS as $model) {
      if (!array_key_exists($model, $payload)) {
        continue;
      }

      $modelPayload = $payload[$model];
      $incoming = is_array($modelPayload) ? $modelPayload : [];
      $models = Inflector::pluralize($model);

      // For People-level existing sets, entity properties are plural + tableized (eg telephone_numbers)
      $modelToProperty = Inflector::tableize($models);

      $modelsTable = $People->associations()->get($models)->getTarget();

      // Use the schema (works regardless of validators/behaviors)
      $hasTypeId = $modelsTable->getSchema()->hasColumn('type_id');

      if ($model === 'PersonRole') {
        $roleIdMap = $this->reconcileHasMany(
          table: $modelsTable,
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

          // Reject any array key inside a role that is not meta or an allowed role block
          foreach ($incomingRoleRaw as $childKey => $childPayload) {
            if ($childKey === 'meta' || !is_array($childPayload)) {
              continue;
            }

            if (!in_array((string)$childKey, PersonApisTable::ALLOWED_ROLE_BLOCKS, true)) {
              throw new BadRequestException(
                __d('core_api', 'error.PersonApis.block.unsupported', [(string)$childKey])
              );
            }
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

          // Skip nested blocks for protected Person Roles
          if ($existingRoleEntity !== null && $this->isProtectedRecord($existingRoleEntity)) {
            continue;
          }

          // Reconcile allowed role-level children when present in payload
          foreach (PersonApisTable::ALLOWED_ROLE_BLOCKS as $childKey) {
            if (!array_key_exists($childKey, $incomingRoleRaw) || !is_array($incomingRoleRaw[$childKey])) {
              continue;
            }

            $childAssoc = Inflector::pluralize($childKey);
            $incomingChildren = $incomingRoleRaw[$childKey];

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
          table: $modelsTable,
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
          table: $modelsTable,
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
   * Determine whether an existing entity is protected from API modification or deletion.
   *
   * Protected records are read-only, source-managed, or memberships of automatic groups.
   *
   * @param  EntityInterface $entity Entity to inspect
   * @return bool True if the record must be skipped during reconciliation
   * @since  COmanage Registry v5.4.0
   */
  protected function isProtectedRecord(EntityInterface $entity): bool
  {
    $sourceFk = $entity->sourceAttributeName();

    return $entity->isReadOnly()
      || !empty($entity->$sourceFk)
      || ($entity instanceof GroupMember && !empty($entity->group) && $entity->group->isAutomatic());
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
   * @since  COmanage Registry v5.4.0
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
          $seenIds[$id] = true;

          // 1) Protected existing record: mark seen and leave untouched
          if ($this->isProtectedRecord($entity)) {
            continue;
          }

          unset($data['id']); // avoid primary key reassignment
          $entity = $table->patchEntity($entity, $data);
          $table->saveOrFail($entity);
        } else {
          // 3) GroupMember without meta.id: skip nested memberships and automatic groups
          if ($table->getAlias() === 'GroupMembers') {
            if (!empty($data['group_nesting_id'])) {
              continue;
            }

            if (!empty($data['group_id'])) {
              $Groups = TableRegistry::getTableLocator()->get('Groups');
              $group = $Groups->find()->where(['Groups.id' => (int)$data['group_id']])->first();
              if ($group !== null && $group->isAutomatic()) {
                continue;
              }
            }

            // Avoid triggering a failing save by checking if manual membership already exists.
            $conditions = [
              $parentFk => $parentId,
            ];

            if (array_key_exists('group_id', $data)) {
              $conditions['group_id'] = (int)$data['group_id'];
            }

            $conditions[] = function (\Cake\Database\Expression\QueryExpression $exp) {
              return $exp->isNull('group_nesting_id');
            };

            $existingEntity = $table->find()->where($conditions)->first();
            if (!empty($existingEntity?->id)) {
              $seenIds[(int)$existingEntity->id] = true;
              continue;
            }
          }

          // 4) Identifier without meta.id: match by type_id and identifier
          if ($table->getAlias() === 'Identifiers') {
            $incomingTypeId = $data['type_id'] ?? null;
            $incomingIdent = $data['identifier'] ?? null;

            if ($incomingTypeId !== null && $incomingIdent !== null) {
              foreach ($existingById as $eid => $existingEntity) {
                if (
                  (int)$existingEntity->type_id === (int)$incomingTypeId
                  && (string)$existingEntity->identifier === (string)$incomingIdent
                ) {
                  $seenIds[(int)$eid] = true;
                  if (!$this->isProtectedRecord($existingEntity)) {
                    unset($data['id']);
                    $existingEntity = $table->patchEntity($existingEntity, $data);
                    $table->saveOrFail($existingEntity);
                  }
                  continue 2;
                }
              }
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

    // Delete any existing editable records not present in incoming set
    foreach ($existingById as $eid => $entity) {
      if (!isset($seenIds[(int)$eid]) && !$this->isProtectedRecord($entity)) {
        $table->deleteOrFail($entity);
      }
    }

    return $newIdMap;
  }
}
