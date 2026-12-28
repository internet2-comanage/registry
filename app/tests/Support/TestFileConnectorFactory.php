<?php
declare(strict_types=1);

namespace App\Test\Support;

use Cake\ORM\TableRegistry;

final class TestFileConnectorFactory
{
  /** @var array<string, array{co_id:int,pipeline_id:int,eis_id:int,file_source_id:int,job_id?:int}> */
  private static array $installedCache = [];

  /**
   * Create a Pipeline + ExternalIdentitySource + FileConnector FileSource config.
   *
   * Returns IDs so tests can reference them.
   *
   * @return array{co_id:int, pipeline_id:int, eis_id:int, file_source_id:int}
   */
  public static function createPipelineAndEis(
    string $description = 'Test FileSource EIS',
    string $csvPath = 'tests/Fixture/filesource-v3.csv'
  ): array {
    $connection = TableRegistry::getTableLocator()->get('Pipelines')->getConnection();
    $connection->begin();

    try {
      $coId = TestCoFactory::ensureTestCoExists();

      /** @var \App\Model\Table\PipelinesTable $Pipelines */
      $Pipelines = TableRegistry::getTableLocator()->get('Pipelines');

      $pipeline = $Pipelines->find()
        ->where([
          'co_id' => $coId,
          'description' => 'Test Pipeline for FileSource',
        ])
        ->first();

      if ($pipeline === null) {
        /** @var \App\Model\Table\TypesTable $Types */
        $Types = TableRegistry::getTableLocator()->get('Types');

        $officialEmailTypeId = $Types->getTypeId(
          $coId,
          'EmailAddresses.type',
          'official'
        );

        $membershipTypeId = $Types->getTypeId(
          $coId,
          'PersonRoles.affiliation_type',
          'member'
        );

        $pipeline = $Pipelines->newEntity([
          'co_id' => $coId,
          'description' => 'Test Pipeline for FileSource',
          'status' => 'A',

          // Email Address match strategy
          'match_strategy' => 'EA',

          'sync_status_on_delete' => 'D',

          'sync_status_on_create' => 'A',

          // Treat sourced email addresses as verified
          'sync_verify_email_addresses' => true,

          // Match against "official" email address type
          'match_email_address_type_id' => $officialEmailTypeId,

          'sync_affiliation_type_id' => $membershipTypeId,
        ]);

        $Pipelines->saveOrFail($pipeline, ['checkRules' => false]);
      }

      /** @var \Cake\ORM\Table $ExternalIdentitySources */
      $ExternalIdentitySources = TableRegistry::getTableLocator()->get('ExternalIdentitySources');

      $eis = $ExternalIdentitySources->find()
        ->where([
          'co_id' => $coId,
          'pipeline_id' => (int)$pipeline->id,
          'description' => $description,
          'plugin' => 'FileConnector.FileSources',
        ])
        ->first();

      if ($eis === null) {
        $eis = $ExternalIdentitySources->newEntity([
          'co_id' => $coId,
          'pipeline_id' => (int)$pipeline->id,
          'description' => $description,
          'status' => 'F',
          'plugin' => 'FileConnector.FileSources',
        ]);

        $ExternalIdentitySources->saveOrFail($eis, ['checkRules' => false]);
      }

      // Ensure a FileSource config row exists for this EIS.
      $locator = TableRegistry::getTableLocator();
      $FileSources = $locator->get('FileConnector.FileSources');

      $fileSource = $FileSources->find()
        ->where(['external_identity_source_id' => (int)$eis->id])
        ->first();

      $fileSourceId = $fileSource !== null
        ? (int)$fileSource->id
        : self::createFileSourceConfig(
          externalIdentitySourceId: (int)$eis->id,
          csvPath: $csvPath
        );

      $connection->commit();

      return [
        'co_id' => $coId,
        'pipeline_id' => (int)$pipeline->id,
        'eis_id' => (int)$eis->id,
        'file_source_id' => $fileSourceId,
      ];
    } catch (\Throwable $e) {
      $connection->rollback();
      throw $e;
    }
  }

  /**
   * Create the FileConnector FileSource configuration row that points to a CSV file.
   *
   * @return int The created FileSource config ID
   */
  public static function createFileSourceConfig(int $externalIdentitySourceId, string $csvPath): int
  {
    $resolvedPath = $csvPath;

    // FileSourcesTable requires an absolute path (starts with "/"), so normalize here.
    if ($resolvedPath === '' || $resolvedPath[0] !== '/') {
      $resolvedPath = rtrim(ROOT, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($csvPath, DIRECTORY_SEPARATOR);
    }

    if (!is_readable($resolvedPath)) {
      throw new \InvalidArgumentException("CSV path is not readable: {$resolvedPath}");
    }

    // In the test environment, ExternalIdentitySourcesTable may bind plugin relations under
    // Test* aliases (eg TestFileSources). Prefer that alias if it exists.
    $locator = TableRegistry::getTableLocator();

    $FileSources = $locator->get('FileConnector.FileSources');

    $existing = $FileSources->find()
      ->where([
        'external_identity_source_id' => $externalIdentitySourceId,
        'filename' => $resolvedPath,
        'format' => 'C3',
      ])
      ->first();

    if ($existing !== null) {
      return (int)$existing->id;
    }

    $cfg = $FileSources->newEntity([
      'external_identity_source_id' => $externalIdentitySourceId,
      'filename' => $resolvedPath,
      'format' => 'C3',
    ]);

    $FileSources->saveOrFail($cfg);

    return (int)$cfg->id;
  }

  /**
   * Ensure Pipeline + EIS + FileSource config exist, and ensure the EIS has been synced
   * at least once (idempotent).
   *
   * Safe to call repeatedly (eg from setUp()).
   *
   * @return array{
   *   co_id:int,
   *   pipeline_id:int,
   *   eis_id:int,
   *   file_source_id:int,
   *   job_id?:int
   * }
   */
  public static function ensureSyncedDataInstalled(
    string $description = 'Test FileSource EIS',
    string $csvPath = 'tests/Fixture/filesource-v3.csv'
  ): array {
    $cacheKey = $description . '|' . $csvPath;

    if (isset(self::$installedCache[$cacheKey])) {
      return self::$installedCache[$cacheKey];
    }

    $created = self::createPipelineAndEis($description, $csvPath);

    // Check if anything has already been synced for this EIS.
    /** @var \Cake\ORM\Table $EisRecords */
    $EisRecords = TableRegistry::getTableLocator()->get('ExtIdentitySourceRecords');

    $alreadySynced = $EisRecords->find()
        ->where(['external_identity_source_id' => $created['eis_id']])
        ->limit(1)
        ->count() > 0;

    if ($alreadySynced) {
      self::$installedCache[$cacheKey] = $created;
      return $created;
    }

    self::runSyncJob(
      coId: $created['co_id'],
      externalIdentitySourceId: $created['eis_id']
    );

    $nowSynced = $EisRecords->find()
        ->where(['external_identity_source_id' => $created['eis_id']])
        ->limit(1)
        ->count() > 0;

    if (!$nowSynced) {
      throw new \RuntimeException(
        "Sync job completed but no ExtIdentitySourceRecords were created for EIS {$created['eis_id']} (csvPath={$csvPath})"
      );
    }

    $result = [
      ...$created
    ];

    self::$installedCache[$cacheKey] = $result;

    return $result;
  }

  /**
   * Run the equivalent of:
   *   ./bin/cake job -c <co_id> -s -j CoreJob.SyncJob external_identity_source_id=<id>
   *
   * but without shelling out: we register the job and process it synchronously.
   */
  public static function runSyncJob(int $coId, int $externalIdentitySourceId): void
  {
    $exitCode = CommandInvoker::run([
      'bin/cake',
      'job',
      '-c', (string)$coId,
      '-s',
      '-j', 'CoreJob.SyncJob',
      'external_identity_source_id=' . $externalIdentitySourceId,
    ]);

    if ($exitCode !== 0) {
      throw new \RuntimeException("job command failed with exit code {$exitCode}");
    }

    /** @var \App\Model\Table\JobsTable $Jobs */
    $Jobs = TableRegistry::getTableLocator()->get('Jobs');

    $expectedParamsJson = json_encode([
      'external_identity_source_id' => (string)$externalIdentitySourceId,
    ]);

    $job = $Jobs->find()
      ->where([
        'co_id' => $coId,
        'plugin' => 'CoreJob.SyncJob',
        'parameters' => $expectedParamsJson,
      ])
      ->orderByDesc('id')
      ->first();

    if ($job === null) {
      throw new \RuntimeException(
        'JobCommand returned success but no Jobs row was found for plugin=CoreJob.SyncJob ' .
        'and parameters=' . $expectedParamsJson
      );
    }

    $job = $Jobs->get((int)$job->id);

    if (!$job->isFinished()) {
      throw new \RuntimeException(
        "Sync Job {$job->id} did not reach a finished state (status={$job->status})"
      );
    }

    if ((string)$job->status !== \App\Lib\Enum\JobStatusEnum::Complete) {
      $summary = (string)($job->finish_summary ?? '');
      throw new \RuntimeException(
        "Sync Job {$job->id} finished with status={$job->status}. finish_summary={$summary}"
      );
    }
  }
}
