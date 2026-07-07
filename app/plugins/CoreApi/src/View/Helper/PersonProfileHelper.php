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
use Cake\View\Helper;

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
   * Format standard COmanage entity metadata.
   *
   * @param object $entity
   * @return array<string, mixed>
   *
   * @since COmanage v5.3.0
   */
  public function formatMeta(object $entity): array
  {
    $meta = [];

    if (isset($entity->id)) {
      $meta['id'] = (int)$entity->id;
    }
    if (isset($entity->created)) {
      $meta['created'] = $entity->created;
    }
    if (isset($entity->modified)) {
      $meta['modified'] = $entity->modified;
    }
    if (isset($entity->deleted)) {
      $meta['deleted'] = (bool)$entity->deleted;
    }
    if (isset($entity->revision)) {
      $meta['revision'] = (int)$entity->revision;
    }
    if (isset($entity->actor_identifier)) {
      $meta['actor_identifier'] = (string)$entity->actor_identifier;
    }

    return $meta;
  }

  /**
   * Format an Address list.
   *
   * @param iterable $addresses
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatAddressList(iterable $addresses): array
  {
    $out = [];

    foreach ($addresses as $a) {
      $out[] = [
        'meta' => $this->formatMeta($a),
        'country' => $a->country ?? null,
        'description' => $a->description ?? null,
        'language' => $a->language ?? null,
        'locality' => $a->locality ?? null,
        'postal_code' => $a->postal_code ?? null,
        'room' => $a->room ?? null,
        'state' => $a->state ?? null,
        'street' => $a->street ?? null,
        'type' => $this->typeLabel($a->type_id ?? null),
      ];
    }

    return $out;
  }

  /**
   * Format an AdHocAttribute list.
   *
   * @param iterable $attrs
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatAdHocAttributeList(iterable $attrs): array
  {
    $out = [];

    foreach ($attrs as $aha) {
      $out[] = [
        'meta' => $this->formatMeta($aha),
        'tag' => $aha->tag ?? null,
        'value' => $aha->value ?? null,
      ];
    }

    return $out;
  }

  /**
   * Format a TelephoneNumber list.
   *
   * @param iterable $tels
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatTelephoneNumberList(iterable $tels): array
  {
    $out = [];

    foreach ($tels as $tn) {
      $out[] = [
        'meta' => $this->formatMeta($tn),
        'country_code' => $tn->country_code ?? null,
        'area_code' => $tn->area_code ?? null,
        'number' => $tn->number ?? null,
        'extension' => $tn->extension ?? null,
        'description' => $tn->description ?? null,
        'type' => $this->typeLabel($tn->type_id ?? null),
      ];
    }

    return $out;
  }

  /**
   * Format an EmailAddress list.
   *
   * @param iterable $emails
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatEmailAddressList(iterable $emails): array
  {
    $out = [];

    foreach ($emails as $ea) {
      $out[] = [
        'meta' => $this->formatMeta($ea),
        'mail' => $ea->mail ?? null,
        'type' => $this->typeLabel($ea->type_id ?? null),
        'verified' => isset($ea->verified) ? (bool)$ea->verified : null,
      ];
    }

    return $out;
  }

  /**
   * Format an Identifier list.
   *
   * @param iterable $identifiers
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatIdentifierList(iterable $identifiers): array
  {
    $out = [];

    foreach ($identifiers as $id) {
      $out[] = [
        'meta' => $this->formatMeta($id),
        'identifier' => $id->identifier ?? null,
        'login' => isset($id->login) ? (bool)$id->login : null,
        'status' => $id->status ?? null,
        'type' => $this->typeLabel($id->type_id ?? null),
      ];
    }

    return $out;
  }

  /**
   * Format a Name list.
   *
   * @param iterable $names
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatNameList(iterable $names): array
  {
    $out = [];

    foreach ($names as $n) {
      $out[] = [
        'meta' => $this->formatMeta($n),
        'family' => $n->family ?? null,
        'formatted' => $n->display_name ?? null,
        'given' => $n->given ?? null,
        'language' => $n->language ?? null,
        'middle' => $n->middle ?? null,
        'prefix' => $n->honorific ?? null,
        'primary_name' => isset($n->primary_name) ? (bool)$n->primary_name : null,
        'suffix' => $n->suffix ?? null,
        'type' => $this->typeLabel($n->type_id ?? null),
      ];
    }

    return $out;
  }

  /**
   * Format a Url list.
   *
   * @param iterable $urls
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatUrlList(iterable $urls): array
  {
    $out = [];

    foreach ($urls as $u) {
      $out[] = [
        'meta' => $this->formatMeta($u),
        'description' => $u->description ?? null,
        'url' => $u->url ?? null,
        'type' => $this->typeLabel($u->type_id ?? null),
      ];
    }

    return $out;
  }

  /**
   * Format a PersonRole list, including role-level MVEAs if present.
   *
   * @param iterable $personRoles
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatPersonRoleList(iterable $personRoles): array
  {
    $out = [];

    foreach ($personRoles as $pr) {
      $role = [
        'meta' => $this->formatMeta($pr),
        'cou_id' => $pr->cou_id ?? null,
        'title' => $pr->title ?? null,
        'o' => $pr->organization ?? null,
        'ou' => $pr->department ?? null,
        'valid_from' => $pr->valid_from ?? null,
        'valid_through' => $pr->valid_through ?? null,
        'status' => $pr->status ?? null,
        'sponsor_person_id' => $pr->sponsor_person_id ?? null,
        'affiliation' => $pr->affiliation_type->value ?? null,
        'ordr' => $pr->ordr ?? null,
      ];

      // Include role-level MVEAs whenever the association is present on the entity
      if (isset($pr->addresses)) {
        $role['Address'] = !empty($pr->addresses) ? $this->formatAddressList($pr->addresses) : [];
      }
      if (isset($pr->ad_hoc_attributes)) {
        $role['AdHocAttribute'] = !empty($pr->ad_hoc_attributes) ? $this->formatAdHocAttributeList($pr->ad_hoc_attributes) : [];
      }
      if (isset($pr->telephone_numbers)) {
        $role['TelephoneNumber'] = !empty($pr->telephone_numbers) ? $this->formatTelephoneNumberList($pr->telephone_numbers) : [];
      }

      $out[] = $role;
    }

    return $out;
  }

  /**
   * Format an ExternalIdentityRole list, including role-level MVEAs if present.
   *
   * @param iterable $externalIdentityRoles
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatExternalIdentityRoleList(iterable $externalIdentityRoles): array
  {
    $out = [];

    foreach ($externalIdentityRoles as $eir) {
      $role = [
        'meta' => $this->formatMeta($eir),
        'title' => $eir->title ?? null,
        'o' => $eir->organization ?? null,
        'ou' => $eir->department ?? null,
        'valid_from' => $eir->valid_from ?? null,
        'valid_through' => $eir->valid_through ?? null,
        'status' => $eir->status ?? null,
        'affiliation' => $eir->affiliation_type->value ?? null,
        'ordr' => $eir->ordr ?? null,
      ];

      // Include EIR-level MVEAs whenever the association is present on the entity
      if (isset($eir->addresses)) {
        $role['Address'] = !empty($eir->addresses) ? $this->formatAddressList($eir->addresses) : [];
      }
      if (isset($eir->ad_hoc_attributes)) {
        $role['AdHocAttribute'] = !empty($eir->ad_hoc_attributes) ? $this->formatAdHocAttributeList($eir->ad_hoc_attributes) : [];
      }
      if (isset($eir->telephone_numbers)) {
        $role['TelephoneNumber'] = !empty($eir->telephone_numbers) ? $this->formatTelephoneNumberList($eir->telephone_numbers) : [];
      }

      $out[] = $role;
    }

    return $out;
  }

  /**
   * Format an ExternalIdentity list, including nested associations when present.
   *
   * @param iterable $externalIdentities
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatExternalIdentityList(iterable $externalIdentities): array
  {
    $out = [];

    foreach ($externalIdentities as $ei) {
      $ext = [
        'meta' => $this->formatMeta($ei),
        'co_id' => $ei->co_id ?? null,
        'title' => $ei->title ?? null,
        'o' => $ei->organization ?? null,
        'ou' => $ei->department ?? null,
        'valid_from' => $ei->valid_from ?? null,
        'valid_through' => $ei->valid_through ?? null,
        'status' => $ei->status ?? null,
        'affiliation' => null,
        'date_of_birth' => $ei->date_of_birth ?? null,
      ];

      // Cake hasMany ExternalIdentityRoles => entity field external_identity_roles
      if (isset($ei->external_identity_roles)) {
        $ext['ExternalIdentityRole'] = !empty($ei->external_identity_roles)
          ? $this->formatExternalIdentityRoleList($ei->external_identity_roles)
          : [];
      }

      if (!empty($ei->addresses)) {
        $ext['Address'] = $this->formatAddressList($ei->addresses);
      }

      if (!empty($ei->ad_hoc_attributes)) {
        $ext['AdHocAttribute'] = $this->formatAdHocAttributeList($ei->ad_hoc_attributes);
      }

      if (!empty($ei->email_addresses)) {
        $ext['EmailAddress'] = $this->formatEmailAddressList($ei->email_addresses);
      }

      if (!empty($ei->identifiers)) {
        $ext['Identifier'] = $this->formatIdentifierList($ei->identifiers);
      }

      if (!empty($ei->names)) {
        $ext['Name'] = $this->formatNameList($ei->names);
      }

      if (!empty($ei->telephone_numbers)) {
        $ext['TelephoneNumber'] = $this->formatTelephoneNumberList($ei->telephone_numbers);
      }

      if (!empty($ei->urls)) {
        $ext['Url'] = $this->formatUrlList($ei->urls);
      }

      $out[] = $ext;
    }

    return $out;
  }

  /**
   * Format a GroupMember list.
   *
   * @param iterable $groupMembers
   * @return array<int, array<string, mixed>>
   *
   * @since COmanage v5.3.0
   */
  public function formatGroupMemberList(iterable $groupMembers): array
  {
    $out = [];

    foreach ($groupMembers as $gm) {
      $out[] = [
        'meta' => $this->formatMeta($gm),
        'group_id' => (int)($gm->group_id ?? 0),
        'member' => isset($gm->member) ? (bool)$gm->member : null,
        'owner' => isset($gm->owner) ? (bool)$gm->owner : null,
        'group_nesting_id' => $gm->group_nesting_id ?? null,
      ];
    }

    return $out;
  }

  /**
   * Format a full Person profile payload.
   *
   * @param object $person
   * @return array<string, mixed>
   *
   * @since COmanage v5.3.0
   */
  public function formatPersonProfile(object $person): array
  {
    $out = [
      'Person' => [
        'meta' => $this->formatMeta($person),
        'co_id' => (int)($person->co_id ?? 0),
        'date_of_birth' => $person->date_of_birth ?? null,
        'status' => (string)($person->status ?? ''),
        'timezone' => $person->timezone ?? null,
      ],
    ];

    if (!empty($person->group_members)) {
      $out['GroupMember'] = $this->formatGroupMemberList($person->group_members);
    }

    if (!empty($person->email_addresses)) {
      $out['EmailAddress'] = $this->formatEmailAddressList($person->email_addresses);
    }

    if (!empty($person->identifiers)) {
      $out['Identifier'] = $this->formatIdentifierList($person->identifiers);
    }

    if (!empty($person->names)) {
      $out['Name'] = $this->formatNameList($person->names);
    }

    if (!empty($person->urls)) {
      $out['Url'] = $this->formatUrlList($person->urls);
    }

    if (!empty($person->person_roles)) {
      $out['PersonRole'] = $this->formatPersonRoleList($person->person_roles);
    }

    if (!empty($person->external_identities)) {
      $out['ExternalIdentity'] = $this->formatExternalIdentityList($person->external_identities);
    }

    return $out;
  }
}
