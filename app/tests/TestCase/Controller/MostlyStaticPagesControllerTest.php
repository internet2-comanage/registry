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

    // Correct route is /{coid}/{name}
    $this->get("/{$coId}/{$slug}");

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
}
