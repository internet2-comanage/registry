<?php
/**
 * COmanage Registry ApiV2 Test Helpers Trait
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

namespace App\Test\TestCase\Controller\Api\V2\Trait;

trait ApiV2TestHelpersTrait
{
  private ?string $apiUsername = null;
  private ?string $apiKey = null;

  protected function setApiAuthCredentials(string $username, string $apiKey): void
  {
    $this->apiUsername = $username;
    $this->apiKey = $apiKey;
  }

  protected function applyApiAuth(string $username, string $apiKey): void
  {
    $_SERVER['PHP_AUTH_USER'] = $username;
    $_SERVER['PHP_AUTH_PW'] = $apiKey;
    $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

    $this->configRequest([
      'environment' => [
        'PHP_AUTH_USER' => $username,
        'PHP_AUTH_PW' => $apiKey,
        'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'],
      ],
      'headers' => [
        'Accept' => 'application/json',
        'Content-Type' => 'application/json',
      ],
    ]);
  }

  protected function jsonRequestConfig(bool $withAuth = true): void
  {
    if (!$withAuth) {
      // Still ensure JSON headers if caller wants a JSON request without auth.
      $this->configRequest([
        'headers' => [
          'Accept' => 'application/json',
          'Content-Type' => 'application/json',
        ],
      ]);
      return;
    }

    if ($this->apiUsername === null || $this->apiKey === null) {
      throw new \LogicException('API credentials not set. Call setApiAuthCredentials() in setUp().');
    }

    $this->applyApiAuth($this->apiUsername, $this->apiKey);
  }

  /**
   * @param array<string, scalar|null> $query
   */
  protected function getJson(
    string $url,
    array $query = [],
    bool $useJsonExtension = true,
    bool $withAuth = true
  ): void {
    $this->jsonRequestConfig($withAuth);
    $this->get($this->buildUrl($url, $query, $useJsonExtension));
  }

  /**
   * @param array<string, mixed> $payload
   */
  protected function postJson(
    string $url,
    array $payload,
    bool $useJsonExtension = true,
    bool $withAuth = true
  ): void {
    $this->jsonRequestConfig($withAuth);
    $this->post(
      $this->buildUrl($url, [], $useJsonExtension),
      json_encode($payload, JSON_THROW_ON_ERROR)
    );
  }

  /**
   * @param array<string, mixed> $payload
   */
  protected function putJson(
    string $url,
    array $payload,
    bool $useJsonExtension = true,
    bool $withAuth = true
  ): void {
    $this->jsonRequestConfig($withAuth);
    $this->put(
      $this->buildUrl($url, [], $useJsonExtension),
      json_encode($payload, JSON_THROW_ON_ERROR)
    );
  }

  protected function deleteJson(
    string $url,
    bool $useJsonExtension = true,
    bool $withAuth = true
  ): void {
    $this->jsonRequestConfig($withAuth);
    $this->delete($this->buildUrl($url, [], $useJsonExtension));
  }

  /**
   * @param array<string, scalar|null> $query
   */
  protected function buildUrl(string $url, array $query, bool $useJsonExtension): string
  {
    if ($useJsonExtension && !str_ends_with($url, '.json')) {
      $url .= '.json';
    }

    if ($query !== []) {
      $sep = str_contains($url, '?') ? '&' : '?';
      $url .= $sep . http_build_query($query);
    }

    return $url;
  }
}