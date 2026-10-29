<?php
/**
 * COmanage Registry Event Utilities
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
 * @since         COmanage Registry v5.4.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */

declare(strict_types = 1);

namespace App\Lib\Util;

use App\Controller\Component\RegistryAuthComponent;
use App\Lib\Events\ActorEventListener;
use App\Lib\Events\RuleBuilderEventListener;
use Cake\Event\EventManager;

class EventUtilities {
  // The currently registered core listeners, so they can be replaced rather
  // than registered more than once (eg: multiple requests in the same process)
  protected static ?ActorEventListener $actorListener = null;
  protected static ?RuleBuilderEventListener $ruleBuilderListener = null;

  /**
   * Determine the actor identifier to use for command line operations, based
   * on the operating system user running the command.
   *
   * @since  COmanage Registry v5.4.0
   * @return string Actor identifier
   */

  public static function cliActor(): string {
    $username = null;

    if(function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
      $pwent = posix_getpwuid(posix_geteuid());

      $username = $pwent['name'] ?? null;
    }

    return 'CLI:' . ($username ?? get_current_user());
  }

  /**
   * Register the core event listeners (ActorEventListener and
   * RuleBuilderEventListener) with the global EventManager. Any listeners
   * previously registered via this function are replaced.
   *
   * Web and API requests register via AppController, using RegistryAuth to
   * determine the actor. Command line tools (which do not instantiate
   * AppController) provide an actor identifier instead.
   *
   * @since  COmanage Registry v5.4.0
   * @param  RegistryAuthComponent|null $auth  RegistryAuth Component, for web and API requests
   * @param  string|null                $actor Actor identifier, for command line tools
   */

  public static function registerCoreListeners(
    ?RegistryAuthComponent $auth = null,
    ?string $actor = null
  ): void {
    $EventManager = EventManager::instance();

    if(self::$actorListener !== null) {
      $EventManager->off(self::$actorListener);
    }

    if(self::$ruleBuilderListener !== null) {
      $EventManager->off(self::$ruleBuilderListener);
    }

    self::$actorListener = new ActorEventListener($auth, $actor);
    $EventManager->on(self::$actorListener);

    self::$ruleBuilderListener = new RuleBuilderEventListener();
    $EventManager->on(self::$ruleBuilderListener);
  }
}
