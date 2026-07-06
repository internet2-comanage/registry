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

$formatPersonProfile = function (object $person) use ($formatMeta, $typeLabel): array {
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
    $out['GroupMember'] = [];
    foreach ($person->group_members as $gm) {
      $out['GroupMember'][] = [
        'meta' => $formatMeta($gm),
        'co_group_id' => (int)($gm->group_id ?? 0),
        'member' => isset($gm->member) ? (bool)$gm->member : null,
        'owner' => isset($gm->owner) ? (bool)$gm->owner : null,
        'co_group_nesting_id' => $gm->group_nesting_id ?? null,
      ];
    }
  }

  if (!empty($person->email_addresses)) {
    $out['EmailAddress'] = [];
    foreach ($person->email_addresses as $ea) {
      $out['EmailAddress'][] = [
        'meta' => $formatMeta($ea),
        'mail' => $ea->mail ?? null,
        'type' => $typeLabel($ea->type_id ?? null),
        'verified' => isset($ea->verified) ? (bool)$ea->verified : null,
      ];
    }
  }

  if (!empty($person->identifiers)) {
    $out['Identifier'] = [];
    foreach ($person->identifiers as $id) {
      $out['Identifier'][] = [
        'meta' => $formatMeta($id),
        'identifier' => $id->identifier ?? null,
        'login' => isset($id->login) ? (bool)$id->login : null,
        'status' => $id->status ?? null,
        'type' => $typeLabel($id->type_id ?? null),
      ];
    }
  }

  if (!empty($person->names)) {
    $out['Name'] = [];
    foreach ($person->names as $n) {
      $out['Name'][] = [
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
  }

  if (!empty($person->urls)) {
    $out['Url'] = [];
    foreach ($person->urls as $u) {
      $out['Url'][] = [
        'meta' => $formatMeta($u),
        'description' => $u->description ?? null,
        'url' => $u->url ?? null,
        'type' => $typeLabel($u->type_id ?? null),
      ];
    }
  }

  if (!empty($person->person_roles)) {
    $out['PersonRole'] = [];
    foreach ($person->person_roles as $pr) {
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
        'affiliation' => $pr->affiliation ?? null,
        'ordr' => $pr->ordr ?? null,
      ];

      if (!empty($pr->addresses)) {
        $role['Address'] = [];
        foreach ($pr->addresses as $a) {
          $role['Address'][] = [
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
      }

      if (!empty($pr->ad_hoc_attributes)) {
        $role['AdHocAttribute'] = [];
        foreach ($pr->ad_hoc_attributes as $aha) {
          $role['AdHocAttribute'][] = [
            'meta' => $formatMeta($aha),
            'tag' => $aha->tag ?? null,
            'value' => $aha->value ?? null,
          ];
        }
      }

      if (!empty($pr->telephone_numbers)) {
        $role['TelephoneNumber'] = [];
        foreach ($pr->telephone_numbers as $tn) {
          $role['TelephoneNumber'][] = [
            'meta' => $formatMeta($tn),
            'country_code' => $tn->country_code ?? null,
            'area_code' => $tn->area_code ?? null,
            'number' => $tn->number ?? null,
            'extension' => $tn->extension ?? null,
            'description' => $tn->description ?? null,
            'type' => $typeLabel($tn->type_id ?? null),
          ];
        }
      }

      $out['PersonRole'][] = $role;
    }
  }

  if (!empty($person->external_identities)) {
    $out['ExternalIdentity'] = [];
    foreach ($person->external_identities as $ei) {
      $ext = [
        'meta' => $formatMeta($ei),
        'co_id' => $ei->co_id ?? null,
        'title' => $ei->title ?? null,
        'o' => $ei->organization ?? null,
        'ou' => $ei->department ?? null,
        'valid_from' => $ei->valid_from ?? null,
        'valid_through' => $ei->valid_through ?? null,
        'status' => $ei->status ?? null,
        'affiliation' => $ei->affiliation ?? null,
        'date_of_birth' => $ei->date_of_birth ?? null,
      ];

      if (!empty($ei->addresses)) {
        $ext['Address'] = [];
        foreach ($ei->addresses as $a) {
          $ext['Address'][] = [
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
      }

      if (!empty($ei->ad_hoc_attributes)) {
        $ext['AdHocAttribute'] = [];
        foreach ($ei->ad_hoc_attributes as $aha) {
          $ext['AdHocAttribute'][] = [
            'meta' => $formatMeta($aha),
            'tag' => $aha->tag ?? null,
            'value' => $aha->value ?? null,
          ];
        }
      }

      if (!empty($ei->email_addresses)) {
        $ext['EmailAddress'] = [];
        foreach ($ei->email_addresses as $ea) {
          $ext['EmailAddress'][] = [
            'meta' => $formatMeta($ea),
            'mail' => $ea->mail ?? null,
            'type' => $typeLabel($ea->type_id ?? null),
            'verified' => isset($ea->verified) ? (bool)$ea->verified : null,
          ];
        }
      }

      if (!empty($ei->identifiers)) {
        $ext['Identifier'] = [];
        foreach ($ei->identifiers as $id) {
          $ext['Identifier'][] = [
            'meta' => $formatMeta($id),
            'identifier' => $id->identifier ?? null,
            'login' => isset($id->login) ? (bool)$id->login : null,
            'status' => $id->status ?? null,
            'type' => $typeLabel($id->type_id ?? null),
          ];
        }
      }

      if (!empty($ei->names)) {
        $ext['Name'] = [];
        foreach ($ei->names as $n) {
          $ext['Name'][] = [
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
      }

      if (!empty($ei->telephone_numbers)) {
        $ext['TelephoneNumber'] = [];
        foreach ($ei->telephone_numbers as $tn) {
          $ext['TelephoneNumber'][] = [
            'meta' => $formatMeta($tn),
            'country_code' => $tn->country_code ?? null,
            'area_code' => $tn->area_code ?? null,
            'number' => $tn->number ?? null,
            'extension' => $tn->extension ?? null,
            'description' => $tn->description ?? null,
            'type' => $typeLabel($tn->type_id ?? null),
          ];
        }
      }

      if (!empty($ei->urls)) {
        $ext['Url'] = [];
        foreach ($ei->urls as $u) {
          $ext['Url'][] = [
            'meta' => $formatMeta($u),
            'description' => $u->description ?? null,
            'url' => $u->url ?? null,
            'type' => $typeLabel($u->type_id ?? null),
          ];
        }
      }

      $out['ExternalIdentity'][] = $ext;
    }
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
  $this->setResponse($this->getResponse()->withType('application/json'));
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

$this->setResponse($this->getResponse()->withType('application/json'));
echo json_encode($out, JSON_UNESCAPED_SLASHES);
return;
