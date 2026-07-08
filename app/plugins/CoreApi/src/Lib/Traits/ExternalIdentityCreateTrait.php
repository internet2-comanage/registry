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
use CoreApi\Lib\Utils\MessageFilter;
use CoreApi\Lib\Utils\Utilities;

trait ExternalIdentityCreateTrait
{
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

    // Required field: status (your error shows it cannot be empty)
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

    // Load existing sets for reconcile*() (empty is fine too)
    $loadedEi = $ExternalIdentities->find()
      ->where(['ExternalIdentities.id' => $externalIdentityId])
      ->contain([
        'Addresses',
        'AdHocAttributes',
        'EmailAddresses',
        'Identifiers',
        'Names',
        'Pronouns',
        'TelephoneNumbers',
        'Urls',
        'ExternalIdentityRoles',
      ])
      ->firstOrFail();

    // Address
    if (array_key_exists('Address', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['Address']) ? $externalIdentityRaw['Address'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('Addresses')->getTarget(),
        existing: $loadedEi->addresses ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'Addresses.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // AdHocAttribute
    if (array_key_exists('AdHocAttribute', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['AdHocAttribute']) ? $externalIdentityRaw['AdHocAttribute'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('AdHocAttributes')->getTarget(),
        existing: $loadedEi->ad_hoc_attributes ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: null,
        fieldMap: []
      );
    }

    // EmailAddress
    if (array_key_exists('EmailAddress', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['EmailAddress']) ? $externalIdentityRaw['EmailAddress'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('EmailAddresses')->getTarget(),
        existing: $loadedEi->email_addresses ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'EmailAddresses.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // Identifier
    if (array_key_exists('Identifier', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['Identifier']) ? $externalIdentityRaw['Identifier'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('Identifiers')->getTarget(),
        existing: $loadedEi->identifiers ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'Identifiers.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // Name
    if (array_key_exists('Name', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['Name']) ? $externalIdentityRaw['Name'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('Names')->getTarget(),
        existing: $loadedEi->names ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'Names.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // Pronoun
    if (array_key_exists('Pronoun', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['Pronoun']) ? $externalIdentityRaw['Pronoun'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('Pronouns')->getTarget(),
        existing: $loadedEi->pronouns ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: null,
        fieldMap: []
      );
    }

    // TelephoneNumber
    if (array_key_exists('TelephoneNumber', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['TelephoneNumber']) ? $externalIdentityRaw['TelephoneNumber'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('TelephoneNumbers')->getTarget(),
        existing: $loadedEi->telephone_numbers ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'TelephoneNumbers.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // Url
    if (array_key_exists('Url', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['Url']) ? $externalIdentityRaw['Url'] : [];
      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('Urls')->getTarget(),
        existing: $loadedEi->urls ?? [],
        incoming: $incoming,
        parentFk: 'external_identity_id',
        parentId: $externalIdentityId,
        coId: $coId,
        typeSpec: [
          'field' => 'type',
          'attribute' => 'Urls.type',
          'targetField' => 'type_id',
          'typesTable' => $Types,
        ],
        fieldMap: []
      );
    }

    // ExternalIdentityRole (create-only, no nested role MVEAs yet)
    if (array_key_exists('ExternalIdentityRole', $externalIdentityRaw)) {
      $incoming = is_array($externalIdentityRaw['ExternalIdentityRole']) ? $externalIdentityRaw['ExternalIdentityRole'] : [];

      $this->reconcileExternalIdentityHasMany(
        table: $ExternalIdentities->associations()->get('ExternalIdentityRoles')->getTarget(),
        existing: $loadedEi->external_identity_roles ?? [],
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
        ]
      );
    }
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