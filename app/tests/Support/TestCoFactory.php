<?php
declare(strict_types=1);

namespace App\Test\Support;

use Cake\ORM\TableRegistry;

final class TestCoFactory
{
  public static function ensureTestCoExists(string $name = 'TestCO'): int
  {
    /** @var \App\Model\Table\CosTable $Cos */
    $Cos = TableRegistry::getTableLocator()->get('Cos');

    // List all COs before we decide to create a new one (or return an existing one).
    self::dumpCosToScreen($Cos, 'Before ensureTestCoExists("' . $name . '")');

    $existing = $Cos->find()->where(['name' => $name])->first();
    if ($existing !== null) {
      return (int)$existing->id;
    }

    $co = $Cos->newEmptyEntity();
    $co->name = $name;
    $co->description = 'Created by integration tests';
    $co->status = 'A';

    $Cos->saveOrFail($co);

    // Show COs again after insert so you can see what changed.
//    self::dumpCosToScreen($Cos, 'After creating CO "' . $name . '" (id=' . (string)$co->id . ')');

    TableRegistry::getTableLocator()->clear();
    return (int)$co->id;
  }

  /**
   * @param \App\Model\Table\CosTable $Cos
   */
  private static function dumpCosToScreen($Cos, string $label): void
  {
    $rows = $Cos->find()
      ->select(['id', 'name', 'status', 'created', 'modified'])
      ->orderByAsc('id')
      ->enableHydration(false)
      ->all()
      ->toList();

    $lines = [];
    $lines[] = '';
    $lines[] = '[TestCoFactory] ' . $label;
    $lines[] = '[TestCoFactory] CO count: ' . (string)count($rows);

    foreach ($rows as $r) {
      $lines[] = sprintf(
        '[TestCoFactory] - id=%s name=%s status=%s created=%s modified=%s',
        (string)($r['id'] ?? ''),
        (string)($r['name'] ?? ''),
        (string)($r['status'] ?? ''),
        isset($r['created']) ? (string)$r['created'] : '',
        isset($r['modified']) ? (string)$r['modified'] : '',
      );
    }

    // STDERR is usually visible even when PHPUnit captures normal output.
    fwrite(STDERR, implode(PHP_EOL, $lines) . PHP_EOL);
  }
}