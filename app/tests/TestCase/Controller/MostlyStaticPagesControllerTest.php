<?php

declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\Enum\PageContextEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass('MostlyStaticPagesController')]
final class MostlyStaticPagesControllerTest extends TestCase
{
  use IntegrationTestTrait;

  public static function defaultPagesProvider(): array
  {
    return [
      ['duplicate-landing', PageContextEnum::EnrollmentHandoff],
      ['default-handoff', PageContextEnum::EnrollmentHandoff],
      ['error-landing', PageContextEnum::ErrorLanding],
      ['mfa-required', PageContextEnum::ErrorLanding],
      ['petition-complete', PageContextEnum::EnrollmentHandoff],
    ];
  }

  public static function defaultPageSlugsProvider(): array
  {
    return [
      ['duplicate-landing'],
      ['default-handoff'],
      ['error-landing'],
      ['mfa-required'],
      ['petition-complete'],
    ];
  }

  public static function mediaResourcesProvider(): array
  {
    return [
      ['test-resource-plain', 'text/plain', "hello from msr\n"],
      ['test-resource-json', 'application/json', "{\"ok\":true}\n"],
    ];
  }

  private function getComanageCoId(): int
  {
    $Cos = TableRegistry::getTableLocator()->get('Cos');
    $co = $Cos->find('COmanageCO')->firstOrFail();

    return (int)$co->id;
  }

  private function assertDefaultPageRendersOverHttp(string $slug): void
  {
    $coId = $this->getComanageCoId();

    $MostlyStaticPages = TableRegistry::getTableLocator()->get('MostlyStaticPages');
    $page = $MostlyStaticPages->find()
      ->where(['co_id' => $coId, 'name' => $slug])
      ->firstOrFail();

    // Correct route is /{coid}/pages/{name}
    $this->get("/{$coId}/pages/{$slug}");

    $this->assertResponseOk();
    $this->assertResponseContains((string)$page->title);
  }

  #[DataProvider('defaultPageSlugsProvider')]
  public function testDefaultPagesRenderOverHttp(string $slug): void
  {
    $this->assertDefaultPageRendersOverHttp($slug);
  }

  private function assertDefaultPageExists(string $name, string $expectedContext): void
  {
    $coId = $this->getComanageCoId();

    $MostlyStaticPages = TableRegistry::getTableLocator()->get('MostlyStaticPages');

    $page = $MostlyStaticPages->find()
      ->where([
        'co_id' => $coId,
        'name' => $name,
        'status' => SuspendableStatusEnum::Active,
        'context' => $expectedContext,
      ])
      ->first();

    $this->assertNotEmpty(
      $page,
      sprintf('Expected Mostly Static Page "%s" to exist for CO %d after setup', $name, $coId)
    );
  }

  #[DataProvider('defaultPagesProvider')]
  public function testDefaultPagesExist(string $name, string $expectedContext): void
  {
    $this->assertDefaultPageExists($name, $expectedContext);
  }

  private function setUploadsEnabledForComanageCo(bool $enabled): bool
  {
    $coId = $this->getComanageCoId();

    $CoSettings = TableRegistry::getTableLocator()->get('CoSettings');
    $settings = $CoSettings->find()
      ->where(['co_id' => $coId])
      ->firstOrFail();

    $previous = (bool)$settings->platform_upload_enable;

    $settings->platform_upload_enable = $enabled;
    $CoSettings->saveOrFail($settings);

    return $previous;
  }

  private function createOrReplaceMostlyStaticResource(
    int $coId,
    string $name,
    string $mimeType,
    string $content
  ): void {
    $MSRTable = TableRegistry::getTableLocator()->get('MostlyStaticResources');

    $existing = $MSRTable->find()
      ->where(['co_id' => $coId, 'name' => $name])
      ->first();

    if (!empty($existing)) {
      $MSRTable->deleteOrFail($existing);
    }

    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $content);
    rewind($stream);

    $entity = $MSRTable->newEntity([
      'co_id' => $coId,
      'name' => $name,
      'title' => $name,
      'status' => SuspendableStatusEnum::Active,
      'mime_type' => $mimeType,
      'file_content' => $stream,
    ]);

    $MSRTable->saveOrFail($entity);
  }

  #[DataProvider('mediaResourcesProvider')]
  public function testMediaEndpointUploadsDisabledThenEnabled(string $name, string $mimeType, string $content): void
  {
    $coId = $this->getComanageCoId();

    $original = $this->setUploadsEnabledForComanageCo(false);

    try {
      // When uploads are disabled, /{coid}/media/{name} should redirect to error-landing
      // (before it even looks for the resource).
      $this->get("/{$coId}/media/{$name}");
      $this->assertResponseCode(302);
      $this->assertRedirectContains("/{$coId}/pages/error-landing");

      // Enable uploads and verify the resource is delivered
      $this->setUploadsEnabledForComanageCo(true);

      $missingName = $name . '-definitely-missing';

      // With uploads enabled, missing MSR should redirect to error-landing
      $this->get("/{$coId}/media/{$missingName}");
      $this->assertResponseCode(302);
      $this->assertRedirectContains("/{$coId}/pages/error-landing");

      $this->createOrReplaceMostlyStaticResource($coId, $name, $mimeType, $content);

      $this->get("/{$coId}/media/{$name}");
      $this->assertResponseOk();
      $this->assertHeaderContains('Content-Type', $mimeType);
      $this->assertResponseContains($content);
    } finally {
      $this->setUploadsEnabledForComanageCo($original);
    }
  }
}
