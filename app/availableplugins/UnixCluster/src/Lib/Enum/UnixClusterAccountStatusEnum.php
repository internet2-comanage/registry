<?php
/**
 * COmanage Registry Unix Cluster Account Status Enum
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace UnixCluster\Lib\Enum;

use App\Lib\Enum\StandardEnum;

// The limited set of statuses supported by Unix Cluster Accounts. The values
// match the corresponding StatusEnum values. Only Active and GracePeriod
// Accounts are made available to provisioners.
class UnixClusterAccountStatusEnum extends StandardEnum {
  const Active      = 'A';
  const Deleted     = 'D';
  const GracePeriod = 'GP';
  const Suspended   = 'S';

  /**
   * Obtain the statuses of Accounts that are made available to provisioners.
   * This is a method rather than a constant, since StandardEnum treats every
   * constant as an enumeration value.
   *
   * @since  COmanage Registry v5.4.0
   * @return array Array of status values
   */

  public static function provisionableStatuses(): array {
    return [self::Active, self::GracePeriod];
  }
}
