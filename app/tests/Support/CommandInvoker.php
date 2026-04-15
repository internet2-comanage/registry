<?php
/**
 * COmanage Registry Command Invoker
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
 * @package       registry
 * @since         COmanage Registry v5.3.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types=1);

namespace App\Test\Support;

use App\Application;
use Cake\Console\CommandRunner;
use Cake\Console\ConsoleIo;

final class CommandInvoker
{
  /**
   * Run a Cake command in-process (no shell).
   *
   * @param list<string> $argv e.g. ['bin/cake', 'job', '-c', '2', ...]
   */
  public static function run(array $argv): int
  {
    $app = new Application(dirname(__DIR__, 2) . '/config');

    $runner = new CommandRunner($app, 'cake');
    $io = new ConsoleIo();

    return $runner->run($argv, $io);
  }
}
