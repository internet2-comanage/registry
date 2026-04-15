<?php
declare(strict_types=1);

namespace App\Test\Support;

use App\Lib\Enum\SuspendableStatusEnum;
use Cake\ORM\TableRegistry;

final class TestSmtpServerFactory
{
  public static function ensureSmtpServerExists(int $coId, string $host, int $port = 1025): int
  {
    $locator = TableRegistry::getTableLocator();
    $Servers = $locator->get('Servers');
    $SmtpServers = $locator->get('CoreServer.SmtpServers');
    $CoSettings = $locator->get('CoSettings');

    $server = $Servers->find()->where([
      'co_id' => $coId,
      'description' => 'E2E Mail Catcher',
      'plugin' => 'CoreServer.SmtpServers',
    ])->first();

    if ($server === null) {
      $server = $Servers->newEntity([
        'co_id' => $coId,
        'description' => 'E2E Mail Catcher',
        'plugin' => 'CoreServer.SmtpServers',
        'status' => SuspendableStatusEnum::Active,
      ]);
      $Servers->saveOrFail($server);
    }

    $smtp = $SmtpServers->find()->where(['server_id' => $server->id])->first();
    $smtp = $SmtpServers->patchEntity($smtp ?? $SmtpServers->newEmptyEntity(), [
      'server_id' => $server->id,
      'hostname' => $host,
      'port' => $port,
      'use_tls' => false,
      'default_from' => 'registry@example.com',
      'default_reply_to' => 'registry@example.com',
    ]);
    $SmtpServers->saveOrFail($smtp);

    $settings = $CoSettings->find()->where(['co_id' => $coId])->firstOrFail();
    $settings->email_smtp_server_id = $server->id;
    $CoSettings->saveOrFail($settings);

    return (int)$server->id;
  }
}