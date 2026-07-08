<?php
/**
 * COmanage Registry Core API Person Profiles API v2 Full Template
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

if (!empty($vv_people) && is_iterable($vv_people)) {
  $page = (int)($vv_page ?? 1);
  $limit = (int)($vv_limit ?? 100);
  $total = (int)($vv_total ?? 0);

  $items = [];
  foreach ($vv_people as $p) {
    if ($p !== null) {
      // Dynamic schema-driven formatting happens inside the helper now
      $items[] = $this->PersonProfile->formatPersonProfile($p);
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

$out = $this->PersonProfile->formatPersonProfile($person);

$this->set('vv_results', $out);
echo json_encode($out, JSON_UNESCAPED_SLASHES);
return;
