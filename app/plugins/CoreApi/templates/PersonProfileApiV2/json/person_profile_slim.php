<?php

declare(strict_types=1);

if (!empty($vv_people) && is_iterable($vv_people)) {
  $page = (int)($vv_page ?? 1);
  $limit = (int)($vv_limit ?? 100);
  $total = (int)($vv_total ?? 0);

  $items = [];
  foreach ($vv_people as $person) {
    if (!empty($person->identifiers)) {
      foreach ($person->identifiers as $id) {
        if($vv_person_profile_cfg->identifier_type_id == $id->type_id) {
          $items[$person->id] = $id->identifier ?? null;
        }
      }
    }
  }

  $pageCount = ($limit > 0) ? (int)max(1, (int)ceil($total / $limit)) : 1;
  $startIndex = ($total === 0) ? 0 : (($page - 1) * $limit) + 1;

  $out = [];
  foreach (array_values($items) as $personId => $identifier) {
    $out[$personId] = $identifier;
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

return;