<?php
/*
 * COmanage Registry Group Clusters Element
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
 * Render the Clusters that map a Group, one per line, as returned by
 * ClustersTable::groupClusters():
 * $groupClusters = [
 *   ['cluster' => Cluster, 'link' => URL array or null, 'comment' => string or null],
 * ];
 *
 * @link          https://www.internet2.edu/comanage COmanage Project
 * @package       registry
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

$lines = [];

foreach($groupClusters ?? [] as $gc) {
  $label = (string)$gc['cluster']->description;

  $line = !empty($gc['link']) ? $this->Html->link($label, $gc['link']) : h($label);

  if(!empty($gc['comment'])) {
    $line = __d('field', 'typepair', [$line, h($gc['comment'])]);
  }

  $lines[] = $line;
}

print implode('<br />', $lines);
