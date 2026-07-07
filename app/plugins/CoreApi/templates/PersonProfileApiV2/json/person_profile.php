<?php
declare(strict_types=1);

use Cake\ORM\TableRegistry;

/**
 * Person Profile JSON formatter template.
 *
 * Inputs (set by controller):
 * - $vv_person: a single Person entity (read endpoint)
 * - $vv_people: list of Person entities (index endpoint)
 * - $vv_page, $vv_limit, $vv_total: paging values (index endpoint)
 *
 * Output:
 * - sets $vv_results (array) for JsonView serialization
 */

$typeLabelCache = [];

$typeLabel = function (?int $typeId) use (&$typeLabelCache): ?string {
  if (empty($typeId)) {
    return null;
  }

  if (isset($typeLabelCache[$typeId])) {
    return $typeLabelCache[$typeId];
  }

  $Types = TableRegistry::getTableLocator()->get('Types');

  try {
    $label = (string)$Types->getTypeLabel($typeId);
  } catch (\Exception $e) {
    $label = null;
  }

  if ($label !== null) {
    $typeLabelCache[$typeId] = $label;
  }

  return $label;
};

$formatMeta = function (object $entity): array {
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
};

$formatAddressList = function (iterable $addresses) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($addresses as $a) {
    $out[] = [
      'meta' => $formatMeta($a),
      'country' => $a->country ?? null,
      'description' => $a->description ?? null,
      'language' => $a->language ?? null,
      'locality' => $a->locality ?? null,
      'postal_code' => $a->postal_code ?? null,
      'room' => $a->room ?? null,
      'state' => $a->state ?? null,
      'street' => $a->street ?? null,
      'type' => $typeLabel($a->type_id ?? null),
    ];
  }

  return $out;
};

$formatAdHocAttributeList = function (iterable $attrs) use ($formatMeta): array {
  $out = [];

  foreach ($attrs as $aha) {
    $out[] = [
      'meta' => $formatMeta($aha),
      'tag' => $aha->tag ?? null,
      'value' => $aha->value ?? null,
    ];
  }

  return $out;
};

$formatTelephoneNumberList = function (iterable $tels) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($tels as $tn) {
    $out[] = [
      'meta' => $formatMeta($tn),
      'country_code' => $tn->country_code ?? null,
      'area_code' => $tn->area_code ?? null,
      'number' => $tn->number ?? null,
      'extension' => $tn->extension ?? null,
      'description' => $tn->description ?? null,
      'type' => $typeLabel($tn->type_id ?? null),
    ];
  }

  return $out;
};

$formatEmailAddressList = function (iterable $emails) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($emails as $ea) {
    $out[] = [
      'meta' => $formatMeta($ea),
      'mail' => $ea->mail ?? null,
      'type' => $typeLabel($ea->type_id ?? null),
      'verified' => isset($ea->verified) ? (bool)$ea->verified : null,
    ];
  }

  return $out;
};

$formatIdentifierList = function (iterable $identifiers) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($identifiers as $id) {
    $out[] = [
      'meta' => $formatMeta($id),
      'identifier' => $id->identifier ?? null,
      'login' => isset($id->login) ? (bool)$id->login : null,
      'status' => $id->status ?? null,
      'type' => $typeLabel($id->type_id ?? null),
    ];
  }

  return $out;
};

$formatNameList = function (iterable $names) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($names as $n) {
    $out[] = [
      'meta' => $formatMeta($n),
      'family' => $n->family ?? null,
      'formatted' => $n->display_name ?? null,
      'given' => $n->given ?? null,
      'language' => $n->language ?? null,
      'middle' => $n->middle ?? null,
      'prefix' => $n->honorific ?? null,
      'primary_name' => isset($n->primary_name) ? (bool)$n->primary_name : null,
      'suffix' => $n->suffix ?? null,
      'type' => $typeLabel($n->type_id ?? null),
    ];
  }

  return $out;
};

$formatUrlList = function (iterable $urls) use ($formatMeta, $typeLabel): array {
  $out = [];

  foreach ($urls as $u) {
    $out[] = [
      'meta' => $formatMeta($u),
      'description' => $u->description ?? null,
      'url' => $u->url ?? null,
      'type' => $typeLabel($u->type_id ?? null),
    ];
  }

  return $out;
};

$formatPersonRoleList = function (iterable $personRoles) use (
  $formatMeta,
  $formatAddressList,
  $formatAdHocAttributeList,
  $formatTelephoneNumberList
): array {
  $out = [];

  foreach ($personRoles as $pr) {
    $role = [
      'meta' => $formatMeta($pr),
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
      $role['Address'] = !empty($pr->addresses) ? $formatAddressList($pr->addresses) : [];
    }
    if (isset($pr->ad_hoc_attributes)) {
      $role['AdHocAttribute'] = !empty($pr->ad_hoc_attributes) ? $formatAdHocAttributeList($pr->ad_hoc_attributes) : [];
    }
    if (isset($pr->telephone_numbers)) {
      $role['TelephoneNumber'] = !empty($pr->telephone_numbers) ? $formatTelephoneNumberList($pr->telephone_numbers) : [];
    }

    $out[] = $role;
  }

  return $out;
};

$formatExternalIdentityRoleList = function (iterable $externalIdentityRoles) use (
  $formatMeta,
  $formatAddressList,
  $formatAdHocAttributeList,
  $formatTelephoneNumberList
): array {
  $out = [];

  foreach ($externalIdentityRoles as $eir) {
    $role = [
      'meta' => $formatMeta($eir),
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
      $role['Address'] = !empty($eir->addresses) ? $formatAddressList($eir->addresses) : [];
    }
    if (isset($eir->ad_hoc_attributes)) {
      $role['AdHocAttribute'] = !empty($eir->ad_hoc_attributes) ? $formatAdHocAttributeList($eir->ad_hoc_attributes) : [];
    }
    if (isset($eir->telephone_numbers)) {
      $role['TelephoneNumber'] = !empty($eir->telephone_numbers) ? $formatTelephoneNumberList($eir->telephone_numbers) : [];
    }

    $out[] = $role;
  }

  return $out;
};

$formatExternalIdentityList = function (iterable $externalIdentities) use (
  $formatMeta,
  $formatAddressList,
  $formatAdHocAttributeList,
  $formatTelephoneNumberList,
  $formatEmailAddressList,
  $formatIdentifierList,
  $formatNameList,
  $formatUrlList,
  $formatExternalIdentityRoleList
): array {
  $out = [];

  foreach ($externalIdentities as $ei) {
    $ext = [
      'meta' => $formatMeta($ei),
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
        ? $formatExternalIdentityRoleList($ei->external_identity_roles)
        : [];
    }

    if (!empty($ei->addresses)) {
      $ext['Address'] = $formatAddressList($ei->addresses);
    }

    if (!empty($ei->ad_hoc_attributes)) {
      $ext['AdHocAttribute'] = $formatAdHocAttributeList($ei->ad_hoc_attributes);
    }

    if (!empty($ei->email_addresses)) {
      $ext['EmailAddress'] = $formatEmailAddressList($ei->email_addresses);
    }

    if (!empty($ei->identifiers)) {
      $ext['Identifier'] = $formatIdentifierList($ei->identifiers);
    }

    if (!empty($ei->names)) {
      $ext['Name'] = $formatNameList($ei->names);
    }

    if (!empty($ei->telephone_numbers)) {
      $ext['TelephoneNumber'] = $formatTelephoneNumberList($ei->telephone_numbers);
    }

    if (!empty($ei->urls)) {
      $ext['Url'] = $formatUrlList($ei->urls);
    }

    $out[] = $ext;
  }

  return $out;
};

$formatGroupMemberList = function (iterable $groupMembers) use ($formatMeta): array {
  $out = [];

  foreach ($groupMembers as $gm) {
    $out[] = [
      'meta' => $formatMeta($gm),
      'group_id' => (int)($gm->group_id ?? 0),
      'member' => isset($gm->member) ? (bool)$gm->member : null,
      'owner' => isset($gm->owner) ? (bool)$gm->owner : null,
      'group_nesting_id' => $gm->group_nesting_id ?? null,
    ];
  }

  return $out;
};

$formatPersonProfile = function (object $person) use (
  $formatMeta,
  $formatGroupMemberList,
  $formatEmailAddressList,
  $formatIdentifierList,
  $formatNameList,
  $formatUrlList,
  $formatPersonRoleList,
  $formatExternalIdentityList
): array {
  $out = [
    'Person' => [
      'meta' => $formatMeta($person),
      'co_id' => (int)($person->co_id ?? 0),
      'date_of_birth' => $person->date_of_birth ?? null,
      'status' => (string)($person->status ?? ''),
      'timezone' => $person->timezone ?? null,
    ],
  ];

  if (!empty($person->group_members)) {
    $out['GroupMember'] = $formatGroupMemberList($person->group_members);
  }

  if (!empty($person->email_addresses)) {
    $out['EmailAddress'] = $formatEmailAddressList($person->email_addresses);
  }

  if (!empty($person->identifiers)) {
    $out['Identifier'] = $formatIdentifierList($person->identifiers);
  }

  if (!empty($person->names)) {
    $out['Name'] = $formatNameList($person->names);
  }

  if (!empty($person->urls)) {
    $out['Url'] = $formatUrlList($person->urls);
  }

  if (!empty($person->person_roles)) {
    $out['PersonRole'] = $formatPersonRoleList($person->person_roles);
  }

  if (!empty($person->external_identities)) {
    $out['ExternalIdentity'] = $formatExternalIdentityList($person->external_identities);
  }

  return $out;
};

if (!empty($vv_people) && is_iterable($vv_people)) {
  $page = (int)($vv_page ?? 1);
  $limit = (int)($vv_limit ?? 100);
  $total = (int)($vv_total ?? 0);

  $items = [];
  foreach ($vv_people as $p) {
    if ($p !== null) {
      $items[] = $formatPersonProfile($p);
    }
  }

  $pageCount = ($limit > 0) ? (int)max(1, (int)ceil($total / $limit)) : 1;
  $startIndex = ($total === 0) ? 0 : (($page - 1) * $limit) + 1;

  $out = [];
  foreach (array_values($items) as $i => $item) {
    $out[$i] = $item;
  }

  $out['currentPage'] = (string)$page;
  $out['itemsPerPage'] = (string)$limit;
  $out['pageCount'] = (string)$pageCount;
  $out['startIndex'] = (string)$startIndex;
  $out['totalResults'] = (string)$total;

  $this->set('vv_results', $out);
  echo json_encode($out, JSON_UNESCAPED_SLASHES);
  return;
}

$person = $vv_person ?? null;
if ($person === null) {
  $this->set('vv_results', ['error' => 'vv_person not set']);
  return;
}

$out = $formatPersonProfile($person);

$this->set('vv_results', $out);
echo json_encode($out, JSON_UNESCAPED_SLASHES);
return;
