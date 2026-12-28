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
use Cake\Event\EventManager;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\TableRegistry;

final class CommandInvoker
{
  /**
   * Run a Cake command in-process (no shell).
   *
   * A real `bin/cake` invocation starts in a fresh PHP process with an empty
   * global EventManager, so only the listeners the core registers for the CLI
   * path (Application/plugin bootstrap, the Command itself, etc.) are active.
   * Listeners attached by earlier HTTP requests in the same test (eg
   * AppController's ActorEventListener and RuleBuilderEventListener) must not
   * leak into the command, or the test would exercise behavior that never
   * happens in production. We therefore swap in an empty global EventManager
   * for the duration of the command (without registering any listeners
   * ourselves) and restore the caller's EventManager afterwards.
   *
   * For the same reason we also swap in a fresh TableLocator (as created by
   * the ORM bootstrap in a new process), so the command builds its own Table
   * instances instead of reusing ones cached by earlier HTTP requests (along
   * with their behaviors, per-table event managers and runtime state). The
   * caller's TableLocator is restored afterwards, so Tables (and locator
   * settings such as allowFallbackClass) created by the command don't leak
   * back into the test either.
   *
   * @param list<string> $argv e.g. ['bin/cake', 'job', '-c', '2', ...]
   */
  public static function run(array $argv): int
  {
    $callerEventManager = EventManager::instance();
    $callerTableLocator = TableRegistry::getTableLocator();

    EventManager::instance(new EventManager());
    TableRegistry::setTableLocator(new TableLocator());

    try {
      $app = new Application(dirname(__DIR__, 2) . '/config');

      $runner = new CommandRunner($app, 'cake');
      $io = new ConsoleIo();

      return $runner->run($argv, $io);
    } finally {
      TableRegistry::setTableLocator($callerTableLocator);
      EventManager::instance($callerEventManager);
    }
  }
}
