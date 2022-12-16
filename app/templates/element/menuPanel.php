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
<div class="menu-panel" id="menu-panel-<?= $panel ?>">
  <?php if($panel == 'people'): ?>
    <h2><?= __d('menu','co.people.panel.title') ?></h2>
    <p><?= __d('menu','co.people.panel.desc') ?></p>
    <div class="menu-panel-content d-flex-md">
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
            <div class="material-icons-outlined">person</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('menu','co.people.population') ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.people.population.desc') ?></div>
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
            <div class="material-icons-outlined">pending_actions</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('menu','co.people.enrollments.pending') ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.people.enrollments.pending.desc') ?></div>
            </div>
          </a>
        </li>
        <!--<li>
          <ul class="menu-panel-common-items">
            <li>
              <?php
/*                $menuUrl = $this->Url->build(
                  ['plugin'       => null,
                   'controller'   => 'people',
                   'action'       => 'index',
                   '?'            => [
                     'co_id' => $vv_cur_co->id
                   ]]
                );
              */?>
              <a href="<?/*= $menuUrl */?>">
                Vetting requests
              </a>
            </li>-->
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
            */ ?>
         <!-- </ul>
        </li>-->
      </ul>
      
      <div class="menu-panel-sidepanel">
        <h3>
          <?= __d('menu','related.configurations') ?>
        </h3>
        <div class="menu-panel-sidepanel-content">
          <ul class="menu-panel-links menu-panel-links-inner">
            <li><a href="#"><em class="material-icons" aria-hidden="true">lock</em> Authenticators</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">forward</em> Enrollment Flows</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">access_alarm</em> Expiration Policies</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">developer_board</em> Extended Attributes</a></li>
            <!--<li><a href="#"><em class="material-icons" aria-hidden="true">sync</em> External Identity Sources</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">person_pin</em> Identifier Assignments</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">check_circle</em> Identifier Validators</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">input</em> Pipelines</a></li>-->
            <li><a href="#"><em class="material-icons" aria-hidden="true">cloud_upload</em> Provisioning Targets</a></li>
          </ul>
        </div>
      </div>
    </div>
  <?php endif; ?>
  <?php if($panel == 'structure'): ?>
    <h2><?= __d('menu','co.structure.panel.title') ?></h2>
    <p><?= __d('menu','co.structure.panel.desc') ?></p>
    <div class="menu-panel-content">
      <ul class="menu-panel-links">
        <li>
          <?php
            $menuUrl = $this->Url->build(
              ['plugin'       => null,
               'controller'   => 'cous',
               'action'       => 'index',
               '?'            => [
                 'co_id' => $vv_cur_co->id
               ]]
            );
          ?>
          <a href="<?= $menuUrl ?>" class="menu-panel-primary-link">
            <div class="material-icons-outlined">groups</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('controller', 'Cous', [99]) ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.structure.cous.desc') ?></div>
            </div>
          </a>
        </li>
        <li>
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
          <a href="<?= $menuUrl ?>" class="menu-panel-primary-link">
            <div class="material-icons-outlined">people_outline</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('controller', 'Groups', [99]) ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.structure.groups.desc') ?></div>
            </div>
          </a>
        </li>
        <li>
          <a href="#" class="menu-panel-primary-link">
            <div class="material-icons" aria-hidden="true">business</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('controller', 'Departments', [99]) ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.structure.depts.desc') ?></div>
            </div>
          </a>
        </li>
        <li>
          <a href="#" class="menu-panel-primary-link">
            <div class="material-icons" aria-hidden="true">account_balance</div>
            <div class="menu-panel-primary-link-text">
              <h3><?= __d('controller', 'Organizations', [99]) ?></h3>
              <div class="menu-panel-link-desc"><?= __d('menu','co.structure.orgs.desc') ?></div>
            </div>
          </a>
        </li>
      </ul>
      <div class="menu-panel-sidepanel">
        <h3>
          <?= __d('menu','related.links') ?>
        </h3>
        <div class="menu-panel-sidepanel-content">
          <ul class="menu-panel-links menu-panel-links-inner">
            <li><a href="https://spaces.at.internet2.edu/display/COmanage/Representing+Organizational+Hierarchy+Through+COUs+and+Departments">Representing your organization with COUs, Departments, Organizations, and Groups</a></li>
          </ul>
        </div>
      </div>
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
          <ul class="menu-panel-links-inner">
            <!-- The following is temporary; replace all with real links.  -->
            <li>
              <?php
                $menuUrl = $this->Url->build(
                  ['plugin'       => null,
                   'controller'   => 'co_settings',
                   'action'       => 'manage',
                   '?'            => [
                     'co_id' => $vv_cur_co->id
                   ]]
                );
              ?>
              <a href="<?= $menuUrl ?>">
                <em class="material-icons-outlined" aria-hidden="true">settings</em> 
                <?= __d('controller', 'CoSettings', [99]) ?>
              </a>
            </li>
            <li>
              <?php
                $menuUrl = $this->Url->build(
                  ['plugin'       => null,
                   'controller'   => 'api_users',
                   'action'       => 'index',
                   '?'            => [
                     'co_id' => $vv_cur_co->id
                   ]]
                );
              ?>
              <a href="<?= $menuUrl ?>">
                <em class="material-icons" aria-hidden="true">vpn_key</em>
                <?= __d('controller', 'ApiUsers', [99]) ?>
              </a>
            </li>
            <!--<li><a href="#"><em class="material-icons" aria-hidden="true">people_outline</em> COUs</a></li>-->
            <li><a href="#"><em class="material-icons" aria-hidden="true">filter_list</em> Data Filters</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">sync</em> External Identity Sources</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">input</em> Pipelines</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">extension</em> Plugins</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">apps</em> Services</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">assignment_late</em> Terms and Conditions</a></li>
            <li>
              <?php
                $menuUrl = $this->Url->build(
                  ['plugin'       => null,
                   'controller'   => 'types',
                   'action'       => 'index',
                   '?'            => [
                     'co_id' => $vv_cur_co->id
                   ]]
                );
              ?>
              <a href="<?= $menuUrl ?>">
                <em class="material-icons" aria-hidden="true">widgets</em>
                Types
              </a>
            </li>
          </ul>
        </li>
      </ul>
      <ul class="menu-panel-links">
        <li>
          <h3>Managing People</h3>
          <p class="menu-panel-links-desc">How people are connected to, identified within, and authenticated to your CO.</p>
          <ul class="menu-panel-links-inner">
            <!-- The following is temporary; replace with real links -->
            <li><a href="#"><em class="material-icons" aria-hidden="true">lock</em> Authenticators</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">forward</em> Enrollment Flows</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">access_alarm</em> Expiration Policies</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">developer_board</em> Extended Attributes</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">person_pin</em> Identifier Assignments</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">check_circle</em> Identifier Validators</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">cloud_upload</em> Provisioning Targets</a></li>
          </ul>
        </li>
      </ul>
      <ul class="menu-panel-links">
        <li>
          <h3>Personalization</h3>
          <p class="menu-panel-links-desc">How individuals interact with the information in your CO.</p>
          <ul class="menu-panel-links-inner">
            <!-- The following is temporary; replace with real links -->
            <li><a href="#"><em class="material-icons" aria-hidden="true">format_list_numbered</em> Attribute Enumerations</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">navigation</em> CO Navigation Links</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">dashboard</em> Dashboards</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">book</em> Dictionaries</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">translate</em> Localizations</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">email</em> Message Templates</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">room_service</em> Self Service Permissions</a></li>
            <li><a href="#"><em class="material-icons" aria-hidden="true">wallpaper</em> Themes</a></li>
          </ul>
        </li>
      </ul>
    </div>
  <?php endif; ?>
  <button type="button" class="menu-panel-close btn"><span class="material-icons-outlined">close</span></button>
</div>

