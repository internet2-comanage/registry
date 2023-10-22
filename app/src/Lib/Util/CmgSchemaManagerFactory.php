<?php

namespace App\Lib\Util;

use App\Lib\Util\CmgPostgreSQLSchemaManager;
use App\Lib\Util\CmgMySQLSchemaManager;
use Doctrine\DBAL\Driver\AbstractPostgreSQLDriver;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQL100Platform;

final class CmgSchemaManagerFactory implements SchemaManagerFactory
{
  private readonly SchemaManagerFactory $defaultFactory;

  public function __construct()
  {
    $this->defaultFactory = new DefaultSchemaManagerFactory();
  }

  public function createSchemaManager(Connection $connection): AbstractSchemaManager
  {
    $platform = $connection->getDatabasePlatform();
    if ($platform instanceof PostgreSQL1000Platform
        || $platform instanceof PostgreSQLPlatform) {
      return new CmgPostgreSQLSchemaManager($connection, $platform);
    }

    if ($platform instanceof MySQLPlatform) {
      return new CmgMySQLSchemaManager($connection, $platform);
    }

    return $this->defaultFactory->createSchemaManager($connection);
  }
}
