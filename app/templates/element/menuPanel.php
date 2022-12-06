<?php
/*
 * COmanage Registry Main Menu Panels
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
 * @since         COmanage Registry v5.0.0
 * @license       Apache License, Version 2.0 (http://www.apache.org/licenses/LICENSE-2.0)
 */
?>
<div class="menu-panel">
  <?php if($panel == 'people'): ?>
    <h2><?= __d('menu','co.people.panel.title') ?></h2>
    <p><?= __d('menu','co.people.panel.desc') ?></p>
    <div class="menu-panel-content">
      <ul class="menu-panel-links">
        <li>
          <?php
          $menuUrl = $this->Url->build(
            ['plugin'       => null,
             'controller'   => 'people',
             'action'       => 'index',
             '?'            => [
               'co_id' => $vv_cur_co->id
             ]]
          );
          ?>
          <a href="<?= $menuUrl ?>" class="menu-panel-primary-link">
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('menu','co.people.population') ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.people.population.desc') ?></div>
            </div>
          </a>
        </li>
        <?php /* XXX Enable menu items as needed; plugins should fall below these */
        /*
        <li>
          <?php
          $menuUrl = $this->Url->build(
            ['plugin'       => null,
             'controller'   => 'people',
             'action'       => 'index',
             '?'            => [
               'co_id' => $vv_cur_co->id
             ]]
          );
          ?>
          <a href="<?= $menuUrl ?>" class="menu-panel-primary-link">
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('menu','co.people.enrollments.pending') ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.people.enrollments.pending.desc') ?></div>
            </div>
          </a>
        </li>
        <li>
          <?php
          $menuUrl = $this->Url->build(
            ['plugin'       => null,
             'controller'   => 'people',
             'action'       => 'index',
             '?'            => [
               'co_id' => $vv_cur_co->id
             ]]
          );
          ?>
          <a href="<?= $menuUrl ?>" class="menu-panel-primary-link">
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('menu','co.people.external.source.records') ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.people.external.source.records.desc') ?></div>
            </div>
          </a>
        </li>
        */ ?>
      </ul>
    </div>
  <?php endif; ?>
  <?php if($panel == 'structure'): ?>
    <h2><?= __d('menu','co.structure.panel.title') ?></h2>
    <p><?= __d('menu','co.structure.panel.desc') ?></p>
    <div class="menu-panel-content">
      <ul class="menu-panel-links">
        <li>
          <h3><?= __d('menu','co.structure.groups') ?></h3>
          <ul>
            <?php
            $menuUrl = $this->Url->build(
              ['plugin'       => null,
               'controller'   => 'groups',
               'action'       => 'index',
               '?'            => [
                 'co_id' => $vv_cur_co->id
               ]]
            );
            ?>
            <li>
              <a href="<?= $menuUrl ?>">
                <?= __d('menu','co.structure.groups.all') ?>
              </a>  
            </li>
          </ul>
        </li>
      </ul>
    </div>
  <?php endif; ?>
  <?php if($panel == 'config'): ?>
    <h2>Configuration</h2>
    <div class="AZ-switch form-check">
      <input class="form-check-input" type="checkbox" value="" id="flexCheckDefault">
      <label class="form-check-label" for="flexCheckDefault">
        A-Z
      </label>
    </div>
    <div class="menu-panel-content">
      <ul class="menu-panel-links">
        <li>
          <h3>CO Setup</h3>
          <p class="menu-panel-links-desc">These configurations control how your CO is managed.</p>
          <ul>
            <!-- The following is temporary; replace with real links -->
            <li><a><em class="material-icons-outlined" aria-hidden="true">settings</em> CO Settings</a></li>
            <li><a><em class="material-icons" aria-hidden="true">vpn_key</em> API Users</a></li>
            <!--<li><a><em class="material-icons" aria-hidden="true">people_outline</em> COUs</a></li>-->
            <li><a><em class="material-icons" aria-hidden="true">filter_list</em> Data Filters</a></li>
            <li><a><em class="material-icons" aria-hidden="true">widgets</em> Extended Types</a></li>
            <li><a><em class="material-icons" aria-hidden="true">sync</em> External Identity Sources</a></li>
            <li><a><em class="material-icons" aria-hidden="true">extension</em> Plugins</a></li>
            <li><a><em class="material-icons" aria-hidden="true">apps</em> Services</a></li>
            <li><a><em class="material-icons" aria-hidden="true">assignment_late</em> Terms and Conditions</a></li>
          </ul>
        </li>
      </ul>
      <ul class="menu-panel-links">
        <li>
          <h3>Managing People</h3>
          <p class="menu-panel-links-desc">How people are connected to, identified within, and authenticated to your CO.</p>
          <ul>
            <!-- The following is temporary; replace with real links -->
            <li><a><em class="material-icons" aria-hidden="true">lock</em> Authenticators</a></li>
            <li><a><em class="material-icons" aria-hidden="true">forward</em> Enrollment Flows</a></li>
            <li><a><em class="material-icons" aria-hidden="true">access_alarm</em> Expiration Policies</a></li>
            <li><a><em class="material-icons" aria-hidden="true">developer_board</em> Extended Attributes</a></li>
            <li><a><em class="material-icons" aria-hidden="true">person_pin</em> Identifier Assignments</a></li>
            <li><a><em class="material-icons" aria-hidden="true">check_circle</em> Identifier Validators</a></li>
            <li><a><em class="material-icons" aria-hidden="true">cloud_upload</em> Provisioning Targets</a></li>
          </ul>
        </li>
      </ul>
      <ul class="menu-panel-links">
        <li>
          <h3>Personalization</h3>
          <p class="menu-panel-links-desc">How individuals interact with the information in your CO.</p>
          <ul>
            <!-- The following is temporary; replace with real links -->
            <li><a><em class="material-icons" aria-hidden="true">format_list_numbered</em> Attribute Enumerations</a></li>
            <li><a><em class="material-icons" aria-hidden="true">navigation</em> CO Navigation Links</a></li>
            <li><a><em class="material-icons" aria-hidden="true">dashboard</em> Dashboards</a></li>
            <li><a><em class="material-icons" aria-hidden="true">book</em> Dictionaries</a></li>
            <li><a><em class="material-icons" aria-hidden="true">translate</em> Localizations</a></li>
            <li><a><em class="material-icons" aria-hidden="true">email</em> Message Templates</a></li>
            <li><a><em class="material-icons" aria-hidden="true">room_service</em> Self Service Permissions</a></li>
            <li><a><em class="material-icons" aria-hidden="true">wallpaper</em> Themes</a></li>
          </ul>
        </li>
      </ul>
    </div>
  <?php endif; ?>
  <button type="button" class="menu-panel-close btn"><span class="material-icons-outlined">close</span></button>
</div>

