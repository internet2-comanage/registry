<?php

declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\Enum\PageContextEnum;
use App\Lib\Enum\SuspendableStatusEnum;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass('MostlyStaticPagesController')]
final class MostlyStaticPagesControllerTest extends TestCase
{
  use IntegrationTestTrait;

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

  private function getComanageCoId(): int
  {
    $Cos = TableRegistry::getTableLocator()->get('Cos');
    $co = $Cos->find('COmanageCO')->firstOrFail();

    return (int)$co->id;
  }

  public function testDefaultPagesRenderOverHttp(string $slug): void
  {
    $coId = $this->getComanageCoId();

    // Optional: fetch expected title from DB so the assertion is stable
    $MostlyStaticPages = TableRegistry::getTableLocator()->get('MostlyStaticPages');
    $page = $MostlyStaticPages->find()
      ->where(['co_id' => $coId, 'name' => $slug])
      ->firstOrFail();

    // Use the *actual URL* your app routes to the “show static page” endpoint.
    // Common patterns are one of these — pick the correct one for your routes:
    // $this->get("/{$coId}/pages/show/{$slug}");
    // $this->get("/{$coId}/{$slug}");

    $this->get("/{$coId}/pages/show/{$slug}");

    $this->assertResponseOk();
    $this->assertResponseContains((string)$page->title);
  }

  /**
   * @dataProvider defaultPageSlugsProvider
   */
  public function testDefaultPagesRenderOverHttp_withProvider(string $slug): void
  {
    $this->testDefaultPagesRenderOverHttp($slug);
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

  public function testDuplicateLandingExists(): void
  {
    $this->assertDefaultPageExists('duplicate-landing', PageContextEnum::EnrollmentHandoff);
  }

  public function testDefaultHandoffExists(): void
  {
    $this->assertDefaultPageExists('default-handoff', PageContextEnum::EnrollmentHandoff);
  }

  public function testErrorLandingExists(): void
  {
    $this->assertDefaultPageExists('error-landing', PageContextEnum::ErrorLanding);
  }

  public function testMfaRequiredExists(): void
  {
    $this->assertDefaultPageExists('mfa-required', PageContextEnum::ErrorLanding);
  }

  public function testPetitionCompleteExists(): void
  {
    $this->assertDefaultPageExists('petition-complete', PageContextEnum::EnrollmentHandoff);
  }
}
